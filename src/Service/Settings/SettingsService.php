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

namespace Markocupic\ContaoClassBook\Service\Settings;

use Doctrine\DBAL\Connection;
use Markocupic\ContaoClassBook\Exception\ValidationException;

/**
 * The settings of a member for the app, e.g. how many lines an entry shows.
 *
 * They are virtual fields of tl_member (Contao 5.7+): all of them are kept as one JSON
 * object in the column tl_member.cbSettings, with the name of the DCA field as key. A new
 * setting needs an entry in FIELDS and a virtual field with the target column
 * "cbSettings" in contao/dca/tl_member.php, but no new column.
 *
 * The service reads and writes the column itself, so it does not depend on how the
 * model or the front end user of Contao expand virtual fields.
 */
final class SettingsService
{
    public const COLUMN = 'cbSettings';

    /**
     * Setting => [DCA field, default, min, max]. All settings are integers so far.
     */
    public const FIELDS = [
        // The number of lines an entry shows in the week and day view, 0 = all lines
        'entryLines' => ['cbEntryLines', 2, 0, 20],
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * All settings of a member. Missing and invalid values are the defaults.
     *
     * @return array<string, int>
     */
    public function get(int $memberId): array
    {
        $stored = $this->read($memberId);
        $settings = [];

        foreach (self::FIELDS as $name => [$field, $default, $min, $max]) {
            $value = $stored[$field] ?? null;
            $valid = \is_int($value) || (\is_string($value) && ctype_digit($value));

            $settings[$name] = $valid && (int) $value >= $min && (int) $value <= $max ? (int) $value : $default;
        }

        return $settings;
    }

    /**
     * Saves the given settings, the others stay as they are.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, int>
     *
     * @throws ValidationException
     */
    public function save(int $memberId, array $input): array
    {
        $values = [];
        $errors = [];

        foreach (self::FIELDS as $name => [$field, , $min, $max]) {
            if (!\array_key_exists($name, $input)) {
                continue;
            }

            $value = $input[$name];
            $valid = \is_int($value) || (\is_string($value) && ctype_digit($value));

            if (!$valid || (int) $value < $min || (int) $value > $max) {
                $errors[$name] = 'invalid';

                continue;
            }

            $values[$field] = (int) $value;
        }

        if ([] !== $errors) {
            throw new ValidationException($errors);
        }

        if ([] !== $values) {
            $this->connection->update(
                'tl_member',
                [self::COLUMN => json_encode([...$this->read($memberId), ...$values], JSON_THROW_ON_ERROR)],
                ['id' => $memberId],
            );
        }

        return $this->get($memberId);
    }

    /**
     * The content of the column, an empty array if there is none or it is no JSON object.
     *
     * @return array<string, mixed>
     */
    private function read(int $memberId): array
    {
        $json = $this->connection->fetchOne('SELECT '.self::COLUMN.' FROM tl_member WHERE id = ?', [$memberId]);

        if (!\is_string($json) || '' === $json) {
            return [];
        }

        $data = json_decode($json, true);

        return \is_array($data) ? $data : [];
    }
}
