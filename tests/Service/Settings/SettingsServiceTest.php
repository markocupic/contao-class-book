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

namespace Markocupic\ContaoClassBook\Tests\Service\Settings;

use Doctrine\DBAL\Connection;
use Markocupic\ContaoClassBook\Exception\ValidationException;
use Markocupic\ContaoClassBook\Service\Settings\SettingsService;
use Markocupic\ContaoClassBook\Tests\DatabaseFactory;
use PHPUnit\Framework\TestCase;

final class SettingsServiceTest extends TestCase
{
    private Connection $connection;

    private SettingsService $settings;

    protected function setUp(): void
    {
        $this->connection = DatabaseFactory::create();

        $this->connection->executeStatement('CREATE TABLE tl_member (id INTEGER PRIMARY KEY, cbSettings CLOB DEFAULT NULL)');
        $this->connection->insert('tl_member', ['id' => 1]);
        $this->connection->insert('tl_member', ['id' => 2]);

        $this->settings = new SettingsService($this->connection);
    }

    public function testReturnsTheDefaultsWithoutStoredSettings(): void
    {
        $this->assertSame(['entryLines' => 2], $this->settings->get(1));

        // A member that does not exist
        $this->assertSame(['entryLines' => 2], $this->settings->get(99));
    }

    public function testSavesTheSettingsOfOneMember(): void
    {
        $this->assertSame(['entryLines' => 5], $this->settings->save(1, ['entryLines' => 5]));
        $this->assertSame(['entryLines' => 0], $this->settings->save(1, ['entryLines' => '0']));

        $this->assertSame('{"cbEntryLines":0}', $this->connection->fetchOne('SELECT cbSettings FROM tl_member WHERE id = 1'));
        $this->assertSame(['entryLines' => 2], $this->settings->get(2));
    }

    public function testKeepsWhatElseIsInTheColumn(): void
    {
        $this->connection->update('tl_member', ['cbSettings' => '{"cbOther":"x","cbEntryLines":"3"}'], ['id' => 1]);

        // The back end of Contao saves numbers as strings
        $this->assertSame(['entryLines' => 3], $this->settings->get(1));

        $this->settings->save(1, ['entryLines' => 4, 'unknown' => 1]);

        $this->assertSame('{"cbOther":"x","cbEntryLines":4}', $this->connection->fetchOne('SELECT cbSettings FROM tl_member WHERE id = 1'));

        // Nothing to save
        $this->assertSame(['entryLines' => 4], $this->settings->save(1, []));
    }

    public function testIgnoresStoredValuesThatAreInvalid(): void
    {
        foreach (['not json', '[1,2]', '{"cbEntryLines":99}', '{"cbEntryLines":-1}', '{"cbEntryLines":"two"}', '{"cbEntryLines":null}', ''] as $json) {
            $this->connection->update('tl_member', ['cbSettings' => $json], ['id' => 1]);

            $this->assertSame(['entryLines' => 2], $this->settings->get(1), $json);
        }
    }

    public function testRejectsInvalidValues(): void
    {
        foreach ([21, -1, '1.5', 'x', null, true, [1]] as $value) {
            try {
                $this->settings->save(1, ['entryLines' => $value]);

                $this->fail('No exception for '.var_export($value, true));
            } catch (ValidationException $exception) {
                $this->assertSame(['entryLines' => 'invalid'], $exception->getErrors());
            }
        }

        $this->assertNull($this->connection->fetchOne('SELECT cbSettings FROM tl_member WHERE id = 1'));
    }
}
