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
    /**
     * The path of the folder with this UUID (binary, as stored by the file picker),
     * or null if there is no such folder.
     */
    public function resolveFolder(string $uuid): string|null;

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
     * When the file was changed the last time (0: unknown).
     */
    public function getLastModified(string $path): int;
}
