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

use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Keeps the avatars in the file manager of Contao ("files"). The virtual filesystem
 * of Contao keeps the database of the file manager (tl_files) in sync.
 */
final class FilesAvatarStorage implements AvatarStorageInterface
{
    public function __construct(private readonly VirtualFilesystemInterface $filesStorage)
    {
    }

    public function write(string $path, string $content): void
    {
        $this->filesStorage->write($path, $content);
    }

    public function read(string $path): string|null
    {
        try {
            return $this->filesStorage->fileExists($path) ? $this->filesStorage->read($path) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function delete(string $path): void
    {
        try {
            if ($this->filesStorage->fileExists($path)) {
                $this->filesStorage->delete($path);
            }
        } catch (\Throwable) {
            // A file that cannot be deleted must not keep the account from being deleted
        }
    }

    public function getUuid(string $path): string|null
    {
        try {
            // Writing a file syncs the database of the file manager, the second try is
            // for a file that got there in another way
            $uuid = $this->filesStorage->get($path)?->getUuid()
                ?? $this->filesStorage->get($path, VirtualFilesystemInterface::FORCE_SYNC)?->getUuid();

            return $uuid?->toBinary();
        } catch (\Throwable) {
            return null;
        }
    }

    public function getPath(string $uuid): string|null
    {
        try {
            $item = $this->filesStorage->get(Uuid::fromBinary($uuid));

            return null !== $item && $item->isFile() ? $item->getPath() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function getLastModified(string $path): int
    {
        try {
            return $this->filesStorage->getLastModified($path);
        } catch (\Throwable) {
            return 0;
        }
    }
}
