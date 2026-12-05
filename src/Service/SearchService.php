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

use Markocupic\ContaoClassBook\Service\MasterData\MasterDataService;

/**
 * Searches the entries of a member. Every word of the query has to occur in the
 * text or the location of the entry or in the lesson of the timetable it belongs
 * to (subject, short title, class or learning group), so that "9.2 Winkel" finds
 * what was done with the class 9.2.
 */
final class SearchService
{
    public const MAX_RESULTS = 100;

    private const MAX_WORDS = 8;

    public function __construct(private readonly MasterDataService $masterData)
    {
    }

    /**
     * Returns the newest matching entries and the number of all matches.
     *
     * @param string $type Only entries of this type, an empty string for all types
     *
     * @return array{total: int, entries: list<array<string, mixed>>}
     */
    public function search(int $memberId, string $query, string $type = '', int $limit = self::MAX_RESULTS): array
    {
        $words = $this->getWords($query);

        if ([] === $words && '' === $type) {
            return ['total' => 0, 'entries' => []];
        }

        $entries = $this->masterData->findBy($memberId, 'entry', '' === $type ? [] : [['type', '=', $type]]);
        $lessons = $this->getLessons($memberId);
        $schoolYears = $this->masterData->getList($memberId, 'schoolYear');
        $periods = array_column($this->masterData->getList($memberId, 'period'), 'number', 'id');
        $matches = [];

        foreach ($entries as $entry) {
            $lesson = $this->findLesson($entry, $schoolYears, $lessons);
            $text = $entry['content'].' '.$entry['location'];

            if (null !== $lesson) {
                $text .= ' '.$lesson['subject'].' '.$lesson['shortTitle'].' '.$lesson['group'];
            }

            $text = mb_strtolower($text);

            foreach ($words as $word) {
                if (!str_contains($text, $word)) {
                    continue 2;
                }
            }

            $entry['lesson'] = $lesson;
            $entry['periodNumber'] = $periods[$entry['period']] ?? 0;

            $matches[] = $entry;
        }

        // The newest first, within a day in the order of the day
        usort(
            $matches,
            static fn (array $a, array $b): int => [$b['entryDate'], $a['periodNumber'], $a['sorting'], $a['id']] <=> [$a['entryDate'], $b['periodNumber'], $b['sorting'], $b['id']],
        );

        return ['total' => \count($matches), 'entries' => \array_slice($matches, 0, max(1, $limit))];
    }

    /**
     * @return list<string>
     */
    private function getWords(string $query): array
    {
        $words = preg_split('/\s+/u', mb_strtolower(trim($query)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return \array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /**
     * The lessons of all timetables by school year, weekday and period.
     *
     * @return array<string, array{subject: string, shortTitle: string, color: string, group: string}>
     */
    private function getLessons(int $memberId): array
    {
        $subjects = array_column($this->masterData->getList($memberId, 'subject'), null, 'id');
        $groups = array_column($this->masterData->getList($memberId, 'group'), 'title', 'id');
        $lessons = [];

        foreach ($this->masterData->getList($memberId, 'lesson') as $lesson) {
            $subject = $subjects[$lesson['subject']] ?? null;

            $lessons[$lesson['schoolYear'].'-'.$lesson['weekday'].'-'.$lesson['period']] = [
                'subject' => (string) ($subject['title'] ?? ''),
                'shortTitle' => (string) ($subject['shortTitle'] ?? ''),
                'color' => (string) ($subject['color'] ?? ''),
                'group' => (string) ($groups[$lesson['learningGroup']] ?? ''),
            ];
        }

        return $lessons;
    }

    /**
     * The lesson of the timetable at the date and the period of the entry.
     *
     * @param array<string, mixed>                                                                    $entry
     * @param list<array<string, mixed>>                                                              $schoolYears
     * @param array<string, array{subject: string, shortTitle: string, color: string, group: string}> $lessons
     *
     * @return array{subject: string, shortTitle: string, color: string, group: string}|null
     */
    private function findLesson(array $entry, array $schoolYears, array $lessons): array|null
    {
        if (0 === $entry['period']) {
            return null;
        }

        foreach ($schoolYears as $schoolYear) {
            if ($schoolYear['startDate'] <= $entry['entryDate'] && $entry['entryDate'] <= $schoolYear['endDate']) {
                $weekday = (new \DateTimeImmutable($entry['entryDate']))->format('N');

                return $lessons[$schoolYear['id'].'-'.$weekday.'-'.$entry['period']] ?? null;
            }
        }

        return null;
    }
}
