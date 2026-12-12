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

use Contao\CoreBundle\DataContainer\PaletteManipulator;

// When the member has accepted the terms of use of the class book (0: never) and which version
$GLOBALS['TL_DCA']['tl_member']['fields']['cbTermsAccepted'] = [
    'inputType' => 'text',
    'eval' => ['rgxp' => 'datim', 'readonly' => true, 'tl_class' => 'w50'],
    'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
];

$GLOBALS['TL_DCA']['tl_member']['fields']['cbTermsVersion'] = [
    'inputType' => 'text',
    'eval' => ['maxlength' => 16, 'readonly' => true, 'tl_class' => 'w50'],
    'sql' => ['type' => 'string', 'length' => 16, 'default' => ''],
];

// The picture of the member in the class book: the path of the file in the file manager
$GLOBALS['TL_DCA']['tl_member']['fields']['cbAvatar'] = [
    'inputType' => 'text',
    'eval' => ['maxlength' => 255, 'readonly' => true, 'tl_class' => 'clr long'],
    'sql' => ['type' => 'string', 'length' => 255, 'default' => ''],
];

PaletteManipulator::create()
    ->addLegend('class_book_legend', 'login_legend', PaletteManipulator::POSITION_AFTER, true)
    ->addField(['cbTermsAccepted', 'cbTermsVersion', 'cbAvatar'], 'class_book_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('default', 'tl_member')
;
