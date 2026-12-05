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

namespace Markocupic\ContaoClassBook\Tests\Service;

use Doctrine\DBAL\Connection;
use Markocupic\ContaoClassBook\Exception\RecordInUseException;
use Markocupic\ContaoClassBook\Exception\RecordNotFoundException;
use Markocupic\ContaoClassBook\Service\EntryService;
use Markocupic\ContaoClassBook\Service\MasterData\MasterDataService;
use Markocupic\ContaoClassBook\Service\MasterData\MasterDataValidator;
use Markocupic\ContaoClassBook\Service\SchoolYearService;
use Markocupic\ContaoClassBook\Tests\DatabaseFactory;
use Markocupic\ContaoClassBook\Tests\FixedClock;
use Markocupic\ContaoClassBook\Util\InputEncoding;
use PHPUnit\Framework\TestCase;

class SchoolYearServiceTest extends TestCase
{
    private const MEMBER = 1;

    private const OTHER_MEMBER = 2;

    private Connection $connection;

    private MasterDataService $masterData;

    private EntryService $entries;

    private SchoolYearService $service;

    /**
     * @var array<string, int>
     */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->connection = DatabaseFactory::create();
        $this->masterData = new MasterDataService($this->connection, new MasterDataValidator(), new FixedClock(new \DateTimeImmutable('2026-12-05 15:00:00')), new InputEncoding(true));
        $this->entries = new EntryService($this->masterData);

        // Today is in the school year 2026/27
        $this->service = new SchoolYearService($this->connection, new FixedClock(new \DateTimeImmutable('2026-12-05 15:00:00')));

        foreach ([self::MEMBER, self::OTHER_MEMBER] as $memberId) {
            $suffix = self::MEMBER === $memberId ? '' : 'Other';

            $this->ids['old'.$suffix] = $this->save($memberId, 'schoolYear', ['title' => '2025/26', 'startDate' => '2025-08-01', 'endDate' => '2026-07-31']);
            $this->ids['now'.$suffix] = $this->save($memberId, 'schoolYear', ['title' => '2026/27', 'startDate' => '2026-08-01', 'endDate' => '2027-07-31']);
            $this->ids['period'.$suffix] = $this->save($memberId, 'period', ['number' => 1, 'startTime' => '07:20', 'endTime' => '08:05']);
            $this->ids['subject'.$suffix] = $this->save($memberId, 'subject', ['title' => 'Math', 'shortTitle' => 'MT', 'color' => '#2563eb']);

            foreach (['old', 'now'] as $year) {
                $this->ids[$year.'Class'.$suffix] = $this->save($memberId, 'group', ['title' => $year.' class', 'kind' => 'class', 'schoolYear' => $this->ids[$year.$suffix]]);
                $this->ids[$year.'Group'.$suffix] = $this->save($memberId, 'group', ['title' => $year.' group', 'kind' => 'group', 'schoolYear' => $this->ids[$year.$suffix]]);

                $this->save($memberId, 'lesson', ['schoolYear' => $this->ids[$year.$suffix], 'weekday' => 1, 'period' => $this->ids['period'.$suffix], 'subject' => $this->ids['subject'.$suffix], 'learningGroup' => $this->ids[$year.'Class'.$suffix]]);
            }

            // The student is in a class of the running year and in a learning group of the old one
            $this->ids['student'.$suffix] = $this->save($memberId, 'student', ['lastname' => 'Muster', 'firstname' => 'Lena', 'homeClass' => $this->ids['nowClass'.$suffix], 'learningGroups' => [$this->ids['oldGroup'.$suffix]]]);

            // The first and the last day of the old year, the day before and the day after
            foreach (['2025-07-31', '2025-08-01', '2026-07-31', '2026-08-01'] as $date) {
                $this->entries->save($memberId, null, ['type' => 'note', 'entryDate' => $date, 'period' => 0, 'content' => $date]);
            }
        }
    }

    public function testSaysWhatWouldBeDeleted(): void
    {
        $summary = $this->service->getSummary(self::MEMBER, $this->ids['old']);

        $this->assertSame('2025/26', $summary['title']);
        $this->assertSame(2, $summary['entries']);
        $this->assertSame(1, $summary['lessons']);
        $this->assertSame(2, $summary['groups']);
        $this->assertSame(0, $summary['students']);
        $this->assertNull($summary['blocked']);
    }

    public function testDeletesTheSchoolYearWithItsEntriesTimetableAndGroups(): void
    {
        $deleted = $this->service->delete(self::MEMBER, $this->ids['old']);

        $this->assertSame(2, $deleted['entries']);

        $this->assertSame(['2026/27'], array_column($this->masterData->getList(self::MEMBER, 'schoolYear'), 'title'));
        $this->assertSame(['now class', 'now group'], $this->getTitles(self::MEMBER, 'group'));
        $this->assertCount(1, $this->masterData->getList(self::MEMBER, 'lesson'));

        // The entries of the days before and after are still there
        $this->assertSame(['2025-07-31', '2026-08-01'], $this->connection->fetchFirstColumn('SELECT entryDate FROM tl_cb_entry WHERE member = ? ORDER BY entryDate', [self::MEMBER]));

        // The student stays, without the learning group that is gone
        $students = $this->masterData->getList(self::MEMBER, 'student');

        $this->assertCount(1, $students);
        $this->assertSame([], $students[0]['learningGroups']);

        // What is not tied to a school year stays
        $this->assertCount(1, $this->masterData->getList(self::MEMBER, 'period'));
        $this->assertCount(1, $this->masterData->getList(self::MEMBER, 'subject'));
    }

    public function testDoesNotTouchTheDataOfOtherMembers(): void
    {
        $this->service->delete(self::MEMBER, $this->ids['old']);

        $this->assertCount(2, $this->masterData->getList(self::OTHER_MEMBER, 'schoolYear'));
        $this->assertCount(4, $this->masterData->getList(self::OTHER_MEMBER, 'group'));
        $this->assertCount(2, $this->masterData->getList(self::OTHER_MEMBER, 'lesson'));
        $this->assertSame(4, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_cb_entry WHERE member = ?', [self::OTHER_MEMBER]));
        $this->assertSame([$this->ids['oldGroupOther']], $this->masterData->getList(self::OTHER_MEMBER, 'student')[0]['learningGroups']);

        // And a member cannot delete the school year of somebody else
        $this->expectException(RecordNotFoundException::class);

        $this->service->delete(self::MEMBER, $this->ids['oldOther']);
    }

    public function testTheRunningSchoolYearCannotBeDeleted(): void
    {
        $this->assertSame(SchoolYearService::BLOCKED_CURRENT, $this->service->getSummary(self::MEMBER, $this->ids['now'])['blocked']);

        $this->assertNothingIsDeleted($this->ids['now']);
    }

    public function testASchoolYearWithStudentsInItsClassesCannotBeDeleted(): void
    {
        $this->save(self::MEMBER, 'student', ['lastname' => 'Meier', 'firstname' => 'Noah', 'homeClass' => $this->ids['oldClass']]);

        $summary = $this->service->getSummary(self::MEMBER, $this->ids['old']);

        $this->assertSame(SchoolYearService::BLOCKED_STUDENTS, $summary['blocked']);
        $this->assertSame(1, $summary['students']);

        $this->assertNothingIsDeleted($this->ids['old']);
    }

    public function testASchoolYearWhoseGroupsAreUsedInAnotherTimetableCannotBeDeleted(): void
    {
        $this->save(self::MEMBER, 'lesson', ['schoolYear' => $this->ids['now'], 'weekday' => 2, 'period' => $this->ids['period'], 'subject' => $this->ids['subject'], 'learningGroup' => $this->ids['oldGroup']]);

        $this->assertSame(SchoolYearService::BLOCKED_LESSONS, $this->service->getSummary(self::MEMBER, $this->ids['old'])['blocked']);

        $this->assertNothingIsDeleted($this->ids['old']);
    }

    public function testASchoolYearWithoutAnythingCanBeDeleted(): void
    {
        $id = $this->save(self::MEMBER, 'schoolYear', ['title' => '2030/31', 'startDate' => '2030-08-01', 'endDate' => '2031-07-31']);

        $deleted = $this->service->delete(self::MEMBER, $id);

        $this->assertSame(0, $deleted['entries'] + $deleted['lessons'] + $deleted['groups']);
        $this->assertCount(2, $this->masterData->getList(self::MEMBER, 'schoolYear'));
    }

    private function assertNothingIsDeleted(int $id): void
    {
        $entries = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_cb_entry');

        try {
            $this->service->delete(self::MEMBER, $id);

            $this->fail('The school year was deleted.');
        } catch (RecordInUseException) {
            $this->assertCount(2, $this->masterData->getList(self::MEMBER, 'schoolYear'));
            $this->assertCount(4, $this->masterData->getList(self::MEMBER, 'group'));
            $this->assertSame($entries, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_cb_entry'));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function save(int $memberId, string $resource, array $data): int
    {
        return $this->masterData->save($memberId, $resource, null, $data)['id'];
    }

    /**
     * @return list<string>
     */
    private function getTitles(int $memberId, string $resource): array
    {
        $titles = array_column($this->masterData->getList($memberId, $resource), 'title');

        sort($titles);

        return $titles;
    }
}
