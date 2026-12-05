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

use Markocupic\ContaoClassBook\Service\EntryService;
use Markocupic\ContaoClassBook\Service\MasterData\MasterDataService;
use Markocupic\ContaoClassBook\Service\MasterData\MasterDataValidator;
use Markocupic\ContaoClassBook\Service\SearchService;
use Markocupic\ContaoClassBook\Tests\DatabaseFactory;
use Markocupic\ContaoClassBook\Tests\FixedClock;
use Markocupic\ContaoClassBook\Util\InputEncoding;
use PHPUnit\Framework\TestCase;

class SearchServiceTest extends TestCase
{
    private const MEMBER = 1;

    private const OTHER_MEMBER = 2;

    private MasterDataService $masterData;

    private EntryService $entries;

    private SearchService $search;

    protected function setUp(): void
    {
        $this->masterData = new MasterDataService(DatabaseFactory::create(), new MasterDataValidator(), new FixedClock(new \DateTimeImmutable('2026-12-05 08:00:00')), new InputEncoding(true));
        $this->entries = new EntryService($this->masterData);
        $this->search = new SearchService($this->masterData);

        // Two periods, a school year and a timetable: Monday, first period, mathematics with the class 9.2
        $this->masterData->save(self::MEMBER, 'period', null, ['number' => 1, 'startTime' => '07:30', 'endTime' => '08:15']);
        $this->masterData->save(self::MEMBER, 'period', null, ['number' => 2, 'startTime' => '08:20', 'endTime' => '09:05']);

        $year = $this->masterData->save(self::MEMBER, 'schoolYear', null, ['title' => '2026/27', 'startDate' => '2026-08-01', 'endDate' => '2027-07-31'])['id'];
        $subject = $this->masterData->save(self::MEMBER, 'subject', null, ['title' => 'Mathematik', 'shortTitle' => 'MT', 'color' => '#2563eb'])['id'];
        $group = $this->masterData->save(self::MEMBER, 'group', null, ['title' => '9.2', 'kind' => 'class', 'schoolYear' => $year])['id'];

        $this->masterData->save(self::MEMBER, 'lesson', null, ['schoolYear' => $year, 'weekday' => 1, 'period' => 1, 'subject' => $subject, 'learningGroup' => $group]);
    }

    public function testFindsEntriesByEveryWordOfTheQuery(): void
    {
        $this->add('2026-11-30', 1, 'Symmetrien und Winkel eingeführt');
        $this->add('2026-11-30', 2, 'Winkel messen');
        $this->add('2026-12-01', 1, 'Lesetagebuch');

        $result = $this->search->search(self::MEMBER, '  WINKEL  symmetrien ');

        $this->assertSame(1, $result['total']);
        $this->assertSame('Symmetrien und Winkel eingeführt', $result['entries'][0]['content']);
        $this->assertSame(2, $this->search->search(self::MEMBER, 'winkel')['total']);
        $this->assertSame(0, $this->search->search(self::MEMBER, 'winkel bruchrechnen')['total']);
    }

    public function testFindsEntriesByTheLessonOfTheTimetable(): void
    {
        // Monday, first period: the lesson with the class 9.2
        $this->add('2026-11-30', 1, 'Winkel eingeführt');

        // Monday, second period and Tuesday: no lesson
        $this->add('2026-11-30', 2, 'Winkel messen');
        $this->add('2026-12-01', 1, 'Winkel üben');

        $result = $this->search->search(self::MEMBER, '9.2 winkel');

        $this->assertSame(1, $result['total']);
        $this->assertSame('Winkel eingeführt', $result['entries'][0]['content']);
        $this->assertSame(['subject' => 'Mathematik', 'shortTitle' => 'MT', 'color' => '#2563eb', 'group' => '9.2'], $result['entries'][0]['lesson']);
        $this->assertSame(1, $result['entries'][0]['periodNumber']);
        $this->assertSame(1, $this->search->search(self::MEMBER, 'mathematik')['total']);
    }

    public function testAnEntryOfTheWholeDayHasNoLesson(): void
    {
        $this->entries->save(self::MEMBER, null, ['type' => 'appointment', 'entryDate' => '2026-11-30', 'content' => 'Elterngespräch', 'location' => 'Zimmer 12']);

        $result = $this->search->search(self::MEMBER, 'zimmer');

        $this->assertSame(1, $result['total']);
        $this->assertNull($result['entries'][0]['lesson']);
        $this->assertSame(0, $result['entries'][0]['periodNumber']);
        $this->assertSame(0, $this->search->search(self::MEMBER, '9.2')['total']);
    }

    public function testFiltersByType(): void
    {
        $this->add('2026-11-30', 1, 'Test Winkel', 'exam');
        $this->add('2026-11-30', 2, 'Winkel messen');

        $this->assertSame(1, $this->search->search(self::MEMBER, 'winkel', 'exam')['total']);

        // The type alone is enough
        $this->assertSame(1, $this->search->search(self::MEMBER, '', 'exam')['total']);

        // Nothing to search for
        $this->assertSame(['total' => 0, 'entries' => []], $this->search->search(self::MEMBER, '   '));
    }

    public function testReturnsTheNewestFirstAndLimitsTheResult(): void
    {
        $this->add('2026-11-23', 1, 'Winkel A');
        $this->add('2026-11-30', 2, 'Winkel C');
        $this->add('2026-11-30', 1, 'Winkel B');

        $result = $this->search->search(self::MEMBER, 'winkel', '', 2);

        $this->assertSame(3, $result['total']);
        $this->assertSame(['Winkel B', 'Winkel C'], array_column($result['entries'], 'content'));
    }

    public function testFindsTextWithSpecialCharactersAndOnlyTheOwnEntries(): void
    {
        $this->add('2026-11-30', 2, 'Natur & Technik: <Versuch>');

        $this->masterData->save(self::OTHER_MEMBER, 'period', null, ['number' => 1, 'startTime' => '07:30', 'endTime' => '08:15']);
        $this->entries->save(self::OTHER_MEMBER, null, ['type' => 'remark', 'entryDate' => '2026-11-30', 'content' => 'Natur & Technik']);

        $result = $this->search->search(self::MEMBER, '& <versuch>');

        $this->assertSame(1, $result['total']);
        $this->assertSame('Natur & Technik: <Versuch>', $result['entries'][0]['content']);
        $this->assertSame(1, $this->search->search(self::OTHER_MEMBER, 'natur')['total']);
    }

    private function add(string $date, int $periodNumber, string $content, string $type = 'remark'): void
    {
        // The ids of the periods are their numbers here
        $this->entries->save(self::MEMBER, null, ['type' => $type, 'entryDate' => $date, 'period' => $periodNumber, 'content' => $content]);
    }
}
