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

namespace Markocupic\ContaoClassBook\Tests\Service\Avatar;

use Doctrine\DBAL\Connection;
use Markocupic\ContaoClassBook\Exception\ValidationException;
use Markocupic\ContaoClassBook\Service\AccountService;
use Markocupic\ContaoClassBook\Service\Avatar\AvatarService;
use Markocupic\ContaoClassBook\Service\Avatar\AvatarStorageInterface;
use Markocupic\ContaoClassBook\Tests\DatabaseFactory;
use PHPUnit\Framework\TestCase;

class AvatarServiceTest extends TestCase
{
    private const FOLDER = 'classbook/avatars';

    public function testStoresThePictureUnderTheIdOfTheMember(): void
    {
        [$service, $storage, $connection] = $this->createService();

        $service->save(22, self::FOLDER, $this->png(256, 256));

        $this->assertSame(['classbook/avatars/user_22.png'], array_keys($storage->files));
        $this->assertSame('classbook/avatars/user_22.png', $connection->fetchOne('SELECT cbAvatar FROM tl_member WHERE id = 22'));
        $this->assertSame('', $connection->fetchOne('SELECT cbAvatar FROM tl_member WHERE id = 23'));

        $avatar = $service->get(22);

        $this->assertSame('image/png', $avatar['mimeType']);
        $this->assertSame($this->png(256, 256), $avatar['content']);
        $this->assertNull($service->get(23));
    }

    public function testANewPictureReplacesTheOldOne(): void
    {
        [$service, $storage] = $this->createService();

        $service->save(22, self::FOLDER, $this->png(256, 256));

        $first = $service->getVersion(22);

        $storage->time = 2000;

        $service->save(22, 'other', $this->jpeg(200, 200));

        $this->assertSame(['other/user_22.jpg'], array_keys($storage->files));
        $this->assertSame('image/jpeg', $service->get(22)['mimeType']);
        $this->assertTrue($first !== $service->getVersion(22));
    }

    public function testDeletesThePicture(): void
    {
        [$service, $storage, $connection] = $this->createService();

        $service->save(22, self::FOLDER, $this->png(256, 256));
        $service->save(23, self::FOLDER, $this->png(256, 256));

        $service->delete(22);

        $this->assertSame(['classbook/avatars/user_23.png'], array_keys($storage->files));
        $this->assertSame('', $connection->fetchOne('SELECT cbAvatar FROM tl_member WHERE id = 22'));
        $this->assertNull($service->get(22));
        $this->assertNull($service->getVersion(22));

        // A member without a picture
        $service->delete(22);

        $this->assertCount(1, $storage->files);
    }

    public function testRejectsWhatIsNotASmallPicture(): void
    {
        [$service, $storage] = $this->createService();

        $invalid = [
            'required' => '',
            'avatarType' => '<?php echo 1;',
            'avatarTooLarge' => $this->png(AvatarService::MAX_SIZE + 1, 100),
        ];

        foreach ($invalid as $code => $data) {
            try {
                $service->save(22, self::FOLDER, $data);

                $this->fail('The data was accepted: '.$code);
            } catch (ValidationException $exception) {
                $this->assertSame(['avatar' => $code], $exception->getErrors());
            }
        }

        try {
            $service->save(22, self::FOLDER, $this->png(100, 100).str_repeat('x', AvatarService::MAX_BYTES));

            $this->fail('A file that is too large was accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame(['avatar' => 'avatarTooLarge'], $exception->getErrors());
        }

        // An SVG can contain scripts
        try {
            $service->save(22, self::FOLDER, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>');

            $this->fail('An SVG was accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame(['avatar' => 'avatarType'], $exception->getErrors());
        }

        $this->assertSame([], $storage->files);
    }

    public function testOnlyTouchesFilesWithTheNameOfTheMember(): void
    {
        [$service, $storage, $connection] = $this->createService();

        $storage->files['secret/config.yaml'] = 'secret';
        $storage->files['classbook/avatars/user_23.png'] = $this->png(10, 10);
        $storage->files['classbook/avatars/user_22.gif'] = 'gif';

        foreach (['secret/config.yaml', 'classbook/avatars/user_23.png', 'classbook/avatars/user_22.gif', '../user_22.png'] as $path) {
            $connection->update('tl_member', ['cbAvatar' => $path], ['id' => 22]);

            $this->assertNull($service->get(22));
            $this->assertNull($service->getVersion(22));

            $service->delete(22);
        }

        $this->assertCount(3, $storage->files);
    }

    public function testKnowsTheFolderOfTheContentElement(): void
    {
        [$service, , $connection] = $this->createService();

        $connection->executeStatement('CREATE TABLE tl_files (id INTEGER PRIMARY KEY, uuid BLOB, type TEXT, path TEXT)');

        $connection->insert('tl_files', ['uuid' => 'uuid-of-the-folder', 'type' => 'folder', 'path' => 'files/classbook/avatars']);
        $connection->insert('tl_files', ['uuid' => 'uuid-of-a-file', 'type' => 'file', 'path' => 'files/classbook/logo.png']);
        $connection->insert('tl_files', ['uuid' => 'uuid-outside', 'type' => 'folder', 'path' => 'var/logs']);

        $connection->insert('tl_content', ['id' => 1, 'cbAvatarFolder' => 'uuid-of-the-folder']);
        $connection->insert('tl_content', ['id' => 2, 'cbAvatarFolder' => 'uuid-of-a-file']);
        $connection->insert('tl_content', ['id' => 3]);
        $connection->insert('tl_content', ['id' => 5, 'cbAvatarFolder' => 'uuid-outside']);
        $connection->insert('tl_content', ['id' => 6, 'cbAvatarFolder' => 'uuid-that-is-gone']);

        $this->assertSame(self::FOLDER, $service->getFolder(1));
        $this->assertNull($service->getFolder(2));
        $this->assertNull($service->getFolder(3));
        $this->assertNull($service->getFolder(5));
        $this->assertNull($service->getFolder(6));
        $this->assertNull($service->getFolder(4));
    }

    public function testThePictureIsDeletedWithTheData(): void
    {
        [$service, $storage, $connection] = $this->createService();

        $service->save(22, self::FOLDER, $this->png(256, 256));
        $service->save(23, self::FOLDER, $this->png(256, 256));

        $connection->executeStatement('CREATE TABLE tl_opt_in (id INTEGER PRIMARY KEY, token TEXT)');
        $connection->executeStatement('CREATE TABLE tl_opt_in_related (pid INTEGER, relTable TEXT, relId INTEGER)');

        (new AccountService($connection, $service))->delete(22);

        $this->assertSame(['classbook/avatars/user_23.png'], array_keys($storage->files));
    }

    /**
     * @return array{AvatarService, object, Connection}
     */
    private function createService(): array
    {
        $connection = DatabaseFactory::create();
        $connection->executeStatement("CREATE TABLE tl_member (id INTEGER PRIMARY KEY, cbAvatar TEXT NOT NULL DEFAULT '')");
        $connection->executeStatement('CREATE TABLE tl_content (id INTEGER PRIMARY KEY, cbAvatarFolder BLOB DEFAULT NULL)');

        $connection->insert('tl_member', ['id' => 22]);
        $connection->insert('tl_member', ['id' => 23]);

        $storage = new class implements AvatarStorageInterface {
            /**
             * @var array<string, string>
             */
            public array $files = [];

            public int $time = 1000;

            public function write(string $path, string $content): void
            {
                $this->files[$path] = $content;
            }

            public function read(string $path): string|null
            {
                return $this->files[$path] ?? null;
            }

            public function delete(string $path): void
            {
                unset($this->files[$path]);
            }

            public function getLastModified(string $path): int
            {
                return $this->time;
            }
        };

        return [new AvatarService($connection, $storage), $storage, $connection];
    }

    /**
     * The start of a PNG file: enough to read its type and size.
     */
    private function png(int $width, int $height): string
    {
        $header = 'IHDR'.pack('N', $width).pack('N', $height)."\x08\x02\x00\x00\x00";

        return "\x89PNG\r\n\x1a\n".pack('N', 13).$header.pack('N', crc32($header)).pack('N', 0).'IEND'.pack('N', crc32('IEND'));
    }

    /**
     * The start of a JPEG file: enough to read its type and size.
     */
    private function jpeg(int $width, int $height): string
    {
        return "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xC0\x00\x11\x08".pack('n', $height).pack('n', $width)."\x03\x01\x11\x00\x02\x11\x01\x03\x11\x01\xFF\xD9";
    }
}
