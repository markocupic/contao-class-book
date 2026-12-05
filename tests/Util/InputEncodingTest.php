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

namespace Markocupic\ContaoClassBook\Tests\Util;

use Contao\CoreBundle\Migration\Version600\OutputEncodingMigration;
use Markocupic\ContaoClassBook\Util\InputEncoding;
use PHPUnit\Framework\TestCase;

class InputEncodingTest extends TestCase
{
    public function testEncodesAndDecodesWithInputEncoding(): void
    {
        $encoding = new InputEncoding(true);

        $this->assertTrue($encoding->isEnabled());
        $this->assertSame('Natur &amp; Technik', $encoding->encode('Natur & Technik'));
        $this->assertSame('Natur & Technik', $encoding->decode('Natur &amp; Technik'));
    }

    public function testLeavesTextsUntouchedWithoutInputEncoding(): void
    {
        $encoding = new InputEncoding(false);

        $this->assertFalse($encoding->isEnabled());
        $this->assertSame('Natur & Technik', $encoding->encode('Natur & Technik'));
        $this->assertSame('1 &lt; 2', $encoding->decode('1 &lt; 2'));
    }

    public function testDetectsTheContaoVersion(): void
    {
        // Contao 6 ships the migration that decodes the stored values
        $contao6 = class_exists(OutputEncodingMigration::class);

        $this->assertSame(!$contao6, (new InputEncoding())->isEnabled());
    }
}
