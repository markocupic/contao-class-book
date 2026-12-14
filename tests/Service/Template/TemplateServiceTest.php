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

namespace Markocupic\ContaoClassBook\Tests\Service\Template;

use Doctrine\DBAL\Connection;
use Markocupic\ContaoClassBook\Exception\TemplateException;
use Markocupic\ContaoClassBook\Service\MasterData\MasterDataService;
use Markocupic\ContaoClassBook\Service\MasterData\MasterDataValidator;
use Markocupic\ContaoClassBook\Service\Template\TemplateRepository;
use Markocupic\ContaoClassBook\Service\Template\TemplateService;
use Markocupic\ContaoClassBook\Tests\DatabaseFactory;
use Markocupic\ContaoClassBook\Tests\FixedClock;
use Markocupic\ContaoClassBook\Util\InputEncoding;
use PHPUnit\Framework\TestCase;

class TemplateServiceTest extends TestCase
{
    private const MEMBER = 1;

    private const OTHER_MEMBER = 2;

    private const BUNDLED = 'period-13-lessons-45-minutes';

    private Connection $connection;

    private MasterDataService $masterData;

    private string $folder;

    protected function setUp(): void
    {
        $this->connection = DatabaseFactory::create();
        $this->masterData = new MasterDataService($this->connection, new MasterDataValidator(), new FixedClock(new \DateTimeImmutable('2026-12-14 12:00:00')), new InputEncoding(true));
        $this->folder = sys_get_temp_dir().'/class-book-templates-'.bin2hex(random_bytes(6));

        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->folder.'/*') ?: []);
        rmdir($this->folder);
    }

    public function testOffersTheTemplateOfTheBundle(): void
    {
        $templates = $this->createService()->getAll();

        $this->assertSame(['period', 'holiday', 'subject'], array_keys($templates));
        $this->assertSame([], $templates['subject']);

        // Sorted by title
        $this->assertSame(['holiday-2026-27-luzern', 'holiday-2027-28-luzern'], array_column($templates['holiday'], 'id'));
        $this->assertCount(11, $templates['holiday'][0]['records']);
        $this->assertCount(12, $templates['holiday'][1]['records']);
        $this->assertSame(['title' => 'Sommerferien', 'startDate' => '2028-07-08', 'endDate' => '2028-08-20'], $templates['holiday'][1]['records'][11]);
        $this->assertCount(1, $templates['period']);
        $this->assertSame(self::BUNDLED, $templates['period'][0]['id']);
        $this->assertCount(13, $templates['period'][0]['records']);
        $this->assertSame(['number' => 6, 'startTime' => '11:45', 'endTime' => '12:30', 'details' => 'Mittag'], $templates['period'][0]['records'][5]);
    }

    public function testImportsTheTemplateOfTheBundle(): void
    {
        $result = $this->createService()->import(self::MEMBER, 'period', self::BUNDLED);

        $this->assertSame(['created' => 13, 'skipped' => 0], $result);

        $periods = $this->masterData->getList(self::MEMBER, 'period');

        $this->assertCount(13, $periods);
        $this->assertSame([1, '07:20', '08:05', ''], [$periods[0]['number'], $periods[0]['startTime'], $periods[0]['endTime'], $periods[0]['details']]);
        $this->assertSame([13, '17:50', '18:35'], [$periods[12]['number'], $periods[12]['startTime'], $periods[12]['endTime']]);
        $this->assertSame('Mittag', $periods[6]['details']);

        // The other member has nothing
        $this->assertSame([], $this->masterData->getList(self::OTHER_MEMBER, 'period'));
    }

    public function testImportsTheHolidaysOfTheBundle(): void
    {
        $service = $this->createService();

        $this->assertSame(['created' => 11, 'skipped' => 0], $service->import(self::MEMBER, 'holiday', 'holiday-2026-27-luzern'));

        // The latest first
        $holidays = $this->masterData->getList(self::MEMBER, 'holiday');

        $this->assertSame(['Sommerferien', '2027-07-03', '2027-08-15'], [$holidays[0]['title'], $holidays[0]['startDate'], $holidays[0]['endDate']]);
        $this->assertSame(['Herbstferien', '2026-09-26', '2026-10-11'], [$holidays[10]['title'], $holidays[10]['startDate'], $holidays[10]['endDate']]);
        $this->assertSame(['created' => 0, 'skipped' => 11], $service->import(self::MEMBER, 'holiday', 'holiday-2026-27-luzern'));

        // The next school year has the same titles, but other dates: nothing is skipped
        $this->assertSame(['created' => 12, 'skipped' => 0], $service->import(self::MEMBER, 'holiday', 'holiday-2027-28-luzern'));
        $this->assertCount(23, $this->masterData->getList(self::MEMBER, 'holiday'));
    }

    public function testSkipsWhatTheMemberAlreadyHas(): void
    {
        $own = $this->masterData->save(self::MEMBER, 'period', null, ['number' => 1, 'startTime' => '07:30', 'endTime' => '08:15']);
        $service = $this->createService();

        $this->assertSame(['created' => 12, 'skipped' => 1], $service->import(self::MEMBER, 'period', self::BUNDLED));

        // The own period is unchanged
        $this->assertSame('07:30', $this->masterData->get(self::MEMBER, 'period', $own['id'])['startTime']);

        // A second import adds nothing
        $this->assertSame(['created' => 0, 'skipped' => 13], $service->import(self::MEMBER, 'period', self::BUNDLED));
        $this->assertCount(13, $this->masterData->getList(self::MEMBER, 'period'));
    }

    public function testReadsCustomTemplatesAndReplacesBundledOnes(): void
    {
        $this->write('subjects.yaml', "resource: subject\ntitle: 'Fächer Sek'\nrecords:\n    - { title: Mathematik, shortTitle: MT, color: '#2563eb', member: 99, id: 7 }\n    - { title: Deutsch, shortTitle: DE, color: '#16a34a' }\n");
        $this->write(self::BUNDLED.'.yaml', "resource: period\ntitle: Kurz\nrecords:\n    - { number: 1, startTime: '08:00', endTime: '08:45' }\n");

        $service = $this->createService([$this->folder]);
        $templates = $service->getAll();

        $this->assertSame('Kurz', $templates['period'][0]['title']);
        $this->assertCount(1, $templates['period']);
        $this->assertSame('Fächer Sek', $templates['subject'][0]['title']);

        // Only the fields of the list reach the app and the database
        $this->assertSame(['title' => 'Mathematik', 'shortTitle' => 'MT', 'color' => '#2563eb'], $templates['subject'][0]['records'][0]);
        $this->assertSame(['created' => 2, 'skipped' => 0], $service->import(self::MEMBER, 'subject', 'subjects'));
        $this->assertCount(2, $this->masterData->getList(self::MEMBER, 'subject'));
        $this->assertSame([], $this->masterData->getList(self::OTHER_MEMBER, 'subject'));
    }

    public function testIgnoresFilesThatAreNoTemplates(): void
    {
        $this->write('broken.yaml', "resource: period\ntitle: [unclosed\n");
        $this->write('students.yaml', "resource: student\ntitle: Klasse\nrecords:\n    - { lastname: Muster, firstname: Mia }\n");
        $this->write('empty.yaml', "resource: period\ntitle: Leer\nrecords: []\n");
        $this->write('No Slug.yaml', "resource: period\ntitle: Name\nrecords:\n    - { number: 1, startTime: '08:00', endTime: '08:45' }\n");
        $this->write('notes.txt', 'resource: period');

        $templates = $this->createService([$this->folder, $this->folder.'/missing'])->getAll();

        $this->assertCount(1, $templates['period']);
        $this->assertSame(self::BUNDLED, $templates['period'][0]['id']);
    }

    public function testImportsNothingIfARecordIsInvalid(): void
    {
        $this->write('wrong.yaml', "resource: period\ntitle: Falsch\nrecords:\n    - { number: 1, startTime: '08:00', endTime: '08:45' }\n    - { number: 2, startTime: '09:00', endTime: '08:00' }\n");

        $service = $this->createService([$this->folder]);

        try {
            $service->import(self::MEMBER, 'period', 'wrong');

            $this->fail('An invalid template must not be imported.');
        } catch (TemplateException) {
            $this->assertSame([], $this->masterData->getList(self::MEMBER, 'period'));
        }
    }

    public function testRejectsAnUnknownTemplate(): void
    {
        $this->expectException(TemplateException::class);

        // The template exists, but for another list
        $this->createService()->import(self::MEMBER, 'subject', self::BUNDLED);
    }

    /**
     * @param list<string> $custom
     */
    private function createService(array $custom = []): TemplateService
    {
        $repository = new TemplateRepository([\dirname(__DIR__, 3).'/config/templates', ...$custom]);

        return new TemplateService($this->connection, $repository, $this->masterData);
    }

    private function write(string $name, string $content): void
    {
        file_put_contents($this->folder.'/'.$name, $content);
    }
}
