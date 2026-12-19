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

/**
 * Where the avatars are kept. Paths are relative to the file manager of Contao.
 *
 * Behind an interface, so that the service can be tested without Contao.
 */
interface AvatarStorageInterface
{
    public function write(string $path, string $content): void;

    /**
     * The content of the file, or null if it does not exist.
     */
    public function read(string $path): string|null;

    /**
     * Deletes the file. A file that does not exist is not an error.
     */
    public function delete(string $path): void;

    /**
     * The UUID of the file in the file manager (16 bytes), or null if it has none.
     */
    public function getUuid(string $path): string|null;

    /**
     * The path of the file with this UUID (16 bytes), or null if there is none.
     */
    public function getPath(string $uuid): string|null;

    /**
     * When the file was changed the last time (0: unknown).
     */
    public function getLastModified(string $path): int;
}
