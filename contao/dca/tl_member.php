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

// The settings of the member for the app are virtual fields (Contao 5.7+): they have no
// column of their own, Contao keeps them as one JSON object in tl_member.cbSettings and
// creates that column itself. A new setting is a new field with this target column, see
// SettingsService::FIELDS
$GLOBALS['TL_DCA']['tl_member']['fields']['cbEntryLines'] = [
    'inputType' => 'text',
    'targetColumn' => 'cbSettings',
    'eval' => ['rgxp' => 'natural', 'maxval' => 20, 'maxlength' => 2, 'tl_class' => 'w50'],
];

PaletteManipulator::create()
    ->addLegend('class_book_legend', 'login_legend', PaletteManipulator::POSITION_AFTER, true)
    ->addField(['cbTermsAccepted', 'cbTermsVersion', 'cbAvatar'], 'class_book_legend', PaletteManipulator::POSITION_APPEND)
    ->addLegend('class_book_settings_legend', 'class_book_legend', PaletteManipulator::POSITION_AFTER, true)
    ->addField(['cbEntryLines'], 'class_book_settings_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('default', 'tl_member')
;
