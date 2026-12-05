<?php

declare(strict_types=1);

/*
 * This file is part of Contao Class Book.
 *
 * (c) Marko Cupic <m.cupic@gmx.ch>
 * @license MIT
 * For the full copyright and license information,
 * please view the LICENSE file that was distributed with this source code.
 * @link https://github.com/markocupic/contao-class-book
 */

namespace Markocupic\ContaoClassBook\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Markocupic\ContaoClassBook\Exception\RecordInUseException;
use Markocupic\ContaoClassBook\Exception\RecordNotFoundException;
use Psr\Clock\ClockInterface;

/**
 * Deletes a school year together with everything that belongs to it: the entries
 * of its period, its timetable and its classes and learning groups.
 *
 * Students are never deleted with a school year, and neither is the running one:
 * see getSummary() for what stands in the way.
 */
final class SchoolYearService
{
    // Why a school year cannot be deleted
    public const BLOCKED_CURRENT = 'current';

    public const BLOCKED_STUDENTS = 'students';

    public const BLOCKED_LESSONS = 'lessons';

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * What deleting the school year would delete, and what stands in the way.
     *
     * - entries: the entries with a date in the period of the school year
     * - lessons: the lessons of its timetable
     * - groups: its classes and learning groups (with their seating plans)
     * - blocked: BLOCKED_CURRENT if today is in the school year, BLOCKED_STUDENTS if
     *   students still have one of its classes as home class (students: how many),
     *   BLOCKED_LESSONS if the timetable of another school year uses one of its groups
     *
     * @return array{id: int, title: string, startDate: string, endDate: string, entries: int, lessons: int, groups: int, students: int, blocked: string|null}
     *
     * @throws RecordNotFoundException
     */
    public function getSummary(int $memberId, int $id): array
    {
        $year = $this->connection->fetchAssociative('SELECT id, title, startDate, endDate FROM tl_cb_school_year WHERE id = ? AND member = ?', [$id, $memberId]);

        if (false === $year) {
            throw new RecordNotFoundException();
        }

        $groupIds = $this->getGroupIds($memberId, $id);
        $today = $this->clock->now()->format('Y-m-d');

        $students = $this->count('SELECT COUNT(*) FROM tl_cb_student WHERE member = ? AND homeClass IN (?)', $memberId, $groupIds);
        $foreignLessons = $this->count('SELECT COUNT(*) FROM tl_cb_lesson WHERE member = ? AND learningGroup IN (?) AND schoolYear != '.$id, $memberId, $groupIds);

        $blocked = null;

        if ($year['startDate'] <= $today && $today <= $year['endDate']) {
            $blocked = self::BLOCKED_CURRENT;
        } elseif ($students > 0) {
            $blocked = self::BLOCKED_STUDENTS;
        } elseif ($foreignLessons > 0) {
            $blocked = self::BLOCKED_LESSONS;
        }

        return [
            'id' => (int) $year['id'],
            'title' => (string) $year['title'],
            'startDate' => (string) $year['startDate'],
            'endDate' => (string) $year['endDate'],
            'entries' => (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM tl_cb_entry WHERE member = ? AND entryDate >= ? AND entryDate <= ?',
                [$memberId, $year['startDate'], $year['endDate']],
            ),
            'lessons' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_cb_lesson WHERE member = ? AND schoolYear = ?', [$memberId, $id]),
            'groups' => \count($groupIds),
            'students' => $students,
            'blocked' => $blocked,
        ];
    }

    /**
     * Deletes the school year with its entries, its timetable and its groups.
     * Nothing is deleted if something stands in the way.
     *
     * @return array<string, mixed> what was deleted, see getSummary()
     *
     * @throws RecordNotFoundException
     * @throws RecordInUseException    the summary says why (blocked)
     */
    public function delete(int $memberId, int $id): array
    {
        $summary = $this->getSummary($memberId, $id);

        if (null !== $summary['blocked']) {
            throw new RecordInUseException();
        }

        $groupIds = $this->getGroupIds($memberId, $id);

        $this->connection->transactional(
            function () use ($memberId, $id, $summary, $groupIds): void {
                $this->connection->executeStatement(
                    'DELETE FROM tl_cb_entry WHERE member = ? AND entryDate >= ? AND entryDate <= ?',
                    [$memberId, $summary['startDate'], $summary['endDate']],
                );

                $this->connection->delete('tl_cb_lesson', ['member' => $memberId, 'schoolYear' => $id]);

                if ([] !== $groupIds) {
                    // Who was in the learning groups, then the groups themselves
                    foreach (['DELETE FROM tl_cb_student_group WHERE member = ? AND learningGroup IN (?)', 'DELETE FROM tl_cb_group WHERE member = ? AND id IN (?)'] as $sql) {
                        $this->connection->executeStatement($sql, [$memberId, $groupIds], [1 => ArrayParameterType::INTEGER]);
                    }
                }

                $this->connection->delete('tl_cb_school_year', ['member' => $memberId, 'id' => $id]);
            },
        );

        return $summary;
    }

    /**
     * @return list<int>
     */
    private function getGroupIds(int $memberId, int $id): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM tl_cb_group WHERE member = ? AND schoolYear = ?', [$memberId, $id]));
    }

    /**
     * @param list<int> $ids
     */
    private function count(string $sql, int $memberId, array $ids): int
    {
        if ([] === $ids) {
            return 0;
        }

        return (int) $this->connection->fetchOne($sql, [$memberId, $ids], [1 => ArrayParameterType::INTEGER]);
    }
}
