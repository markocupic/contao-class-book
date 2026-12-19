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

namespace Markocupic\ContaoClassBook\Service\Avatar;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Markocupic\ContaoClassBook\Exception\ValidationException;

/**
 * The picture of a member (avatar). It is shown instead of the user icon.
 *
 * The file is kept as "user_<id>.<extension>" in the folder of the configuration
 * (markocupic_contao_class_book.avatar_folder, relative to the upload path of Contao). The
 * member refers to it by the UUID of the file manager (tl_member.cbAvatar), like any
 * file field of Contao. The browser scales the picture down before the upload; here it
 * is only checked, not changed.
 */
final class AvatarService
{
    // The browser sends at most 500 pixels per side, which is far below these limits
    public const MAX_BYTES = 524288;

    public const MAX_SIZE = 1024;

    private const MEMBER_TABLE = 'tl_member';

    private const TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    private const MIME_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /**
     * @param string $folder the folder for the avatars, relative to the file manager of Contao
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly AvatarStorageInterface $storage,
        private readonly string $folder = '',
    ) {
    }

    /**
     * The folder for the avatars, relative to the file manager, or null if none is
     * configured: then members cannot upload a picture.
     */
    public function getFolder(): string|null
    {
        $folder = trim($this->folder, '/');

        if ('' === $folder || str_contains($folder, '\\') || \in_array('..', explode('/', $folder), true)) {
            return null;
        }

        return $folder;
    }

    /**
     * Stores the picture of the member and replaces an older one.
     *
     * @param string $data the content of the image file
     *
     * @throws ValidationException if the data is not an allowed picture
     */
    public function save(int $memberId, string $data): void
    {
        $folder = $this->getFolder();

        if (null === $folder) {
            throw new \LogicException('There is no folder for the avatars.');
        }

        $extension = $this->validate($data);
        $path = $folder.'/'.$this->getFileName($memberId, $extension);

        // The older picture can have another extension or lie in another folder
        $this->deleteFile($memberId);

        $this->storage->write($path, $data);

        $uuid = $this->storage->getUuid($path);

        if (null === $uuid) {
            $this->storage->delete($path);

            throw new \RuntimeException('The file manager does not know the avatar.');
        }

        $this->connection->update(self::MEMBER_TABLE, ['cbAvatar' => $uuid], ['id' => $memberId], ['cbAvatar' => ParameterType::BINARY]);
    }

    /**
     * Deletes the picture of the member.
     */
    public function delete(int $memberId): void
    {
        $this->deleteFile($memberId);

        $this->connection->update(self::MEMBER_TABLE, ['cbAvatar' => null], ['id' => $memberId]);
    }

    /**
     * The picture of the member, or null if there is none.
     *
     * @return array{content: string, mimeType: string}|null
     */
    public function get(int $memberId): array|null
    {
        $path = $this->getPath($memberId);

        if (null === $path) {
            return null;
        }

        $content = $this->storage->read($path);

        if (null === $content) {
            return null;
        }

        return ['content' => $content, 'mimeType' => self::MIME_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))]];
    }

    /**
     * Changes with every new picture, so that the browser may keep a picture for a long
     * time. Null if the member has no picture.
     */
    public function getVersion(int $memberId): string|null
    {
        $path = $this->getPath($memberId);

        if (null === $path || null === $this->storage->read($path)) {
            return null;
        }

        return substr(hash('sha256', $path.'|'.$this->storage->getLastModified($path)), 0, 12);
    }

    /**
     * Checks the data and returns the extension of the file.
     *
     * @throws ValidationException
     */
    public function validate(string $data): string
    {
        if ('' === $data) {
            throw new ValidationException(['avatar' => 'required']);
        }

        if (\strlen($data) > self::MAX_BYTES) {
            throw new ValidationException(['avatar' => 'avatarTooLarge']);
        }

        // Reads the header of the file only and needs no image library
        $info = @getimagesizefromstring($data);

        if (false === $info || !isset(self::TYPES[$info[2]])) {
            throw new ValidationException(['avatar' => 'avatarType']);
        }

        if ($info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_SIZE || $info[1] > self::MAX_SIZE) {
            throw new ValidationException(['avatar' => 'avatarTooLarge']);
        }

        return self::TYPES[$info[2]];
    }

    private function getFileName(int $memberId, string $extension): string
    {
        return \sprintf('user_%d.%s', $memberId, $extension);
    }

    /**
     * The path of the picture the member refers to, if it is a picture.
     *
     * Usually the file the member has uploaded. An administrator can choose another
     * picture of the file manager in the back end.
     */
    private function getPath(int $memberId): string|null
    {
        $uuid = $this->connection->fetchOne(\sprintf('SELECT cbAvatar FROM %s WHERE id = ?', self::MEMBER_TABLE), [$memberId]);

        if (!\is_string($uuid) || '' === $uuid) {
            return null;
        }

        $path = $this->storage->getPath($uuid);

        if (null === $path || str_contains($path, '..') || !isset(self::MIME_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))])) {
            return null;
        }

        return $path;
    }

    /**
     * Deletes the file of the member, but only one with the name of exactly this member:
     * a picture an administrator has chosen can belong to somebody else.
     */
    private function deleteFile(int $memberId): void
    {
        $path = $this->getPath($memberId);

        if (null === $path) {
            return;
        }

        foreach (array_keys(self::MIME_TYPES) as $extension) {
            if (basename($path) === $this->getFileName($memberId, $extension)) {
                $this->storage->delete($path);

                return;
            }
        }
    }
}
