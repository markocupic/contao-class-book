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
use Markocupic\ContaoClassBook\Exception\ValidationException;

/**
 * The picture of a member (avatar). It is shown instead of the user icon.
 *
 * The file is kept as "user_<id>.<extension>" in the folder that is chosen at the content
 * element, its path is stored at the member (tl_member.cbAvatar). The browser scales the
 * picture down before the upload; here it is only checked, not changed.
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
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /**
     * @param string $uploadPath the folder of the file manager of Contao ("files")
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly AvatarStorageInterface $storage,
        private readonly string $uploadPath = 'files',
    ) {
    }

    /**
     * The folder for the avatars of a content element, relative to the file manager, or
     * null if none is chosen: then members cannot upload a picture.
     *
     * The file picker stores the UUID of the folder, the file manager (tl_files) knows its path.
     */
    public function getFolder(int $elementId): string|null
    {
        $path = $this->connection->fetchOne(
            "SELECT f.path FROM tl_content c INNER JOIN tl_files f ON f.uuid = c.cbAvatarFolder WHERE c.id = ? AND f.type = 'folder'",
            [$elementId],
        );

        $prefix = trim($this->uploadPath, '/').'/';

        if (!\is_string($path) || !str_starts_with($path, $prefix) || str_contains($path, '..')) {
            return null;
        }

        return substr($path, \strlen($prefix));
    }

    /**
     * Stores the picture of the member and replaces an older one.
     *
     * @param string $data the content of the image file
     *
     * @throws ValidationException if the data is not an allowed picture
     */
    public function save(int $memberId, string $folder, string $data): void
    {
        $extension = $this->validate($data);
        $path = trim($folder, '/').'/'.$this->getFileName($memberId, $extension);

        // The older picture can have another extension or lie in another folder
        $this->deleteFile($memberId);

        $this->storage->write($path, $data);

        $this->connection->update(self::MEMBER_TABLE, ['cbAvatar' => $path], ['id' => $memberId]);
    }

    /**
     * Deletes the picture of the member.
     */
    public function delete(int $memberId): void
    {
        $this->deleteFile($memberId);

        $this->connection->update(self::MEMBER_TABLE, ['cbAvatar' => ''], ['id' => $memberId]);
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

        return ['content' => $content, 'mimeType' => self::MIME_TYPES[pathinfo($path, PATHINFO_EXTENSION)]];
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
     * The stored path, but only if it is a picture of exactly this member: a changed
     * value in the database must not make any other file readable or deletable.
     */
    private function getPath(int $memberId): string|null
    {
        $path = $this->connection->fetchOne(\sprintf('SELECT cbAvatar FROM %s WHERE id = ?', self::MEMBER_TABLE), [$memberId]);

        if (!\is_string($path) || '' === $path || str_contains($path, '..')) {
            return null;
        }

        foreach (array_keys(self::MIME_TYPES) as $extension) {
            if (basename($path) === $this->getFileName($memberId, $extension)) {
                return $path;
            }
        }

        return null;
    }

    private function deleteFile(int $memberId): void
    {
        $path = $this->getPath($memberId);

        if (null !== $path) {
            $this->storage->delete($path);
        }
    }
}
