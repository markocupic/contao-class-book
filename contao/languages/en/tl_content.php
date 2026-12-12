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

$GLOBALS['TL_LANG']['tl_content']['class_book_legend'] = 'ClassBook';
$GLOBALS['TL_LANG']['tl_content']['cbStandalone'] = ['Standalone', 'ClassBook fills the whole page: no margin of the body, background in the colour of the app (light and dark). Meant for a page with an empty page layout without header and footer.'];
$GLOBALS['TL_LANG']['tl_content']['class_book_registration_legend'] = 'Registration';
$GLOBALS['TL_LANG']['tl_content']['cbRegistration'] = ['Allow registration', 'Shows a link to the registration below the login form. New teachers get an e-mail with a link that activates their account.'];
$GLOBALS['TL_LANG']['tl_content']['cbRegistrationDomains'] = ['Allowed e-mail domains', 'Only e-mail addresses of these domains may register, separated by commas, e.g. schule-ettiswil.ch, schule-grosswangen.ch. Empty: everybody may register. Also applies when somebody changes the e-mail address of the account.'];
$GLOBALS['TL_LANG']['tl_content']['class_book_legal_legend'] = 'Operator (imprint, terms of use, privacy)';
$GLOBALS['TL_LANG']['tl_content']['cbOperator'] = ['Operator', 'Name and postal address of the operator as shown in the imprint (one item per line).'];
$GLOBALS['TL_LANG']['tl_content']['cbOperatorEmail'] = ['Contact e-mail', 'E-mail address for the imprint and for privacy requests.'];
$GLOBALS['TL_LANG']['tl_content']['cbHosting'] = ['Hosting', 'Hosting provider and location, e.g. "cyon GmbH, Basel, Switzerland". Shown in the imprint and the privacy policy.'];
$GLOBALS['TL_LANG']['tl_content']['cbAvatarFolder'] = ['Folder for profile pictures', 'Members can upload a profile picture in Settings → Profile settings. It is stored in this folder as user_<ID>.<extension>. The folder does not have to be public, and should not be: the app delivers the picture itself. Without a folder there are no profile pictures.'];
