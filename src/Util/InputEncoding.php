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

namespace Markocupic\ContaoClassBook\Util;

use Contao\CoreBundle\Migration\Version600\OutputEncodingMigration;
use Contao\StringUtil;

/**
 * Contao 5 stores texts HTML-encoded (input encoding), Contao 6 stores them raw
 * and encodes on output. This class is the only place that knows the difference.
 */
final class InputEncoding
{
    private bool|null $enabled;

    /**
     * @param bool|null $enabled null detects the Contao version
     */
    public function __construct(bool|null $enabled = null)
    {
        $this->enabled = $enabled;
    }

    public function isEnabled(): bool
    {
        // The migration that decodes the stored values came with Contao 6.0. The
        // version string is not reliable for development branches.
        return $this->enabled ??= !class_exists(OutputEncodingMigration::class);
    }

    /**
     * Prepares a text for the database.
     */
    public function encode(string $value): string
    {
        return $this->isEnabled() ? StringUtil::specialchars($value) : $value;
    }

    /**
     * Returns the text as it was typed.
     */
    public function decode(string $value): string
    {
        return $this->isEnabled() ? StringUtil::decodeEntities($value) : $value;
    }
}
