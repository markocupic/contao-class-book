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

namespace Markocupic\ContaoClassBook\Service\Template;

/**
 * Records a member may import into a list of the master data, read from a YAML file.
 */
final class Template
{
    /**
     * @param list<array<string, mixed>> $records
     */
    public function __construct(
        public readonly string $id,
        public readonly string $resource,
        public readonly string $title,
        public readonly string $description,
        public readonly array $records,
    ) {
    }
}
