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

namespace Markocupic\ContaoClassBook\Service;

use Markocupic\ContaoClassBook\Exception\RecordNotFoundException;
use Markocupic\ContaoClassBook\Exception\ValidationException;
use Markocupic\ContaoClassBook\Service\MasterData\MasterDataService;

/**
 * The entries of the class book: notes, tasks, appointments and lesson remarks.
 *
 * An entry belongs to a date and either to a period of that day or to the
 * whole day (then with an optional time). Tasks can be marked as done.
 */
final class EntryService
{
    public const TYPE_TASK = 'task';

    public const TYPE_APPOINTMENT = 'appointment';

    public const TYPE_MEETING = 'meeting';

    // The types that take place somewhere
    public const TYPES_WITH_LOCATION = [self::TYPE_APPOINTMENT, self::TYPE_MEETING];

    /**
     * The longest time an important entry may be shown in advance.
     */
    public const MAX_VISIBLE_DAYS = 365;

    /**
     * The choices of the app for "so many days in advance": up to six days and one to
     * four weeks. Another distance is a date the member has chosen.
     */
    public const VISIBLE_DAYS = [0, 1, 2, 3, 4, 5, 6, 7, 14, 21, 28];

    private const RESOURCE = 'entry';

    public function __construct(private readonly MasterDataService $masterData)
    {
    }

    /**
     * Returns the entries from the start date to the end date (YYYY-MM-DD, inclusive).
     *
     * @return list<array<string, bool|int|string|list<int>>>
     */
    public function getByDateRange(int $memberId, string $start, string $end): array
    {
        return $this->masterData->findBy($memberId, self::RESOURCE, [['entryDate', '>=', $start], ['entryDate', '<=', $end]]);
    }

    /**
     * Returns the tasks before the given date that are not done.
     *
     * @return list<array<string, bool|int|string|list<int>>>
     */
    public function getOpen(int $memberId, string $before): array
    {
        return $this->masterData->findBy($memberId, self::RESOURCE, [['type', '=', self::TYPE_TASK], ['entryDate', '<', $before], ['done', '=', 0]]);
    }

    /**
     * Returns the important entries that are visible on the given date: the entry
     * is today or in the future, its "visible from" date has been reached and,
     * if it is a task, it is not done.
     *
     * @return list<array<string, bool|int|string|list<int>>>
     */
    public function getImportant(int $memberId, string $today): array
    {
        $entries = $this->masterData->findBy($memberId, self::RESOURCE, [['important', '=', 1], ['entryDate', '>=', $today]]);

        return array_values(array_filter(
            $entries,
            static fn (array $entry): bool => $entry['visibleFrom'] <= $today && !(self::TYPE_TASK === $entry['type'] && $entry['done']),
        ));
    }

    /**
     * Creates or updates an entry. Changing the date moves the entry to another day.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, bool|int|string|list<int>>
     *
     * @throws ValidationException
     * @throws RecordNotFoundException
     */
    public function save(int $memberId, int|null $id, array $input): array
    {
        // The time belongs to entries of the whole day only
        if (!\in_array($input['period'] ?? '', ['', 0, '0', null], true)) {
            $input['entryTime'] = '';
        }

        // Only tasks can be done
        if (self::TYPE_TASK !== ($input['type'] ?? null)) {
            $input['done'] = false;
        }

        // Only appointments and meetings have a location
        if (!\in_array($input['type'] ?? null, self::TYPES_WITH_LOCATION, true)) {
            $input['location'] = '';
        }

        // An entry is shown as important from a date on, only if it is important. The app
        // sends the number of days in advance ("visibleDays", empty = at once), the date
        // follows from the day of the entry
        if (!\in_array($input['important'] ?? false, [true, 1, '1'], true)) {
            $input['visibleFrom'] = '';
        } elseif (\array_key_exists('visibleDays', $input)) {
            $input['visibleFrom'] = $this->getVisibleFrom($input['entryDate'] ?? null, $input['visibleDays']);
        }

        unset($input['visibleDays']);

        // New entries and entries that change their day or period go to the end of their slot
        // for now, see below
        $current = null === $id ? null : $this->masterData->get($memberId, self::RESOURCE, $id);
        $date = \is_string($input['entryDate'] ?? null) ? $input['entryDate'] : '';
        $period = is_numeric($input['period'] ?? null) ? (int) $input['period'] : 0;

        if (null !== $current && $current['entryDate'] === $date && $current['period'] === $period) {
            $input['sorting'] = $current['sorting'];
        } else {
            $input['sorting'] = $this->getNextSorting($memberId, $date, $period);
        }

        // A reminder is sent once. It is sent again if the entry gets another time or another reminder
        $unchanged = null !== $current
            && $current['entryDate'] === $date
            && $current['period'] === $period
            && $current['entryTime'] === trim((string) ($input['entryTime'] ?? ''))
            && $current['reminder'] === trim((string) ($input['reminder'] ?? ''));

        $input['reminderSent'] = $unchanged && $current['reminderSent'];

        $entry = $this->masterData->save($memberId, self::RESOURCE, $id, $input);

        // An entry that stays in its slot keeps its place, unless it is a task that is
        // done or opened again in the dialog. New entries and entries from another slot
        // go to the end, but in front of the done tasks
        $stays = null !== $current && $current['entryDate'] === $entry['entryDate'] && $current['period'] === $entry['period'];

        if ($stays && $current['done'] === $entry['done']) {
            return $entry;
        }

        return $this->placeByDone($memberId, $entry);
    }

    /**
     * Moves an entry to a position (0 = first) within a period or the whole day
     * (period 0) of a date. This changes the order within a slot as well as the
     * slot or the day of the entry.
     *
     * @return array<string, bool|int|string|list<int>>
     *
     * @throws ValidationException
     * @throws RecordNotFoundException
     */
    public function move(int $memberId, int $id, string $date, int $period, int $position): array
    {
        $entry = $this->masterData->get($memberId, self::RESOURCE, $id);

        // An important entry keeps the number of days it is shown in advance. A date the
        // member has chosen stays as it is
        $days = $this->getVisibleDays($entry);

        if (null !== $days) {
            $entry['visibleDays'] = $days;
        }

        // Validates the date and the period, the entry goes to the end of the slot
        $entry = $this->save($memberId, $id, [...$entry, 'entryDate' => $date, 'period' => $period]);

        return $this->place($memberId, $entry, $position);
    }

    /**
     * Marks a task as done or not done.
     *
     * @return array<string, bool|int|string|list<int>>
     *
     * @throws RecordNotFoundException if the entry does not exist or is not a task
     */
    public function setDone(int $memberId, int $id, bool $done): array
    {
        $entry = $this->masterData->get($memberId, self::RESOURCE, $id);

        if (self::TYPE_TASK !== $entry['type']) {
            throw new RecordNotFoundException();
        }

        $saved = $this->masterData->save($memberId, self::RESOURCE, $id, [...$entry, 'done' => $done]);

        return $entry['done'] === $saved['done'] ? $saved : $this->placeByDone($memberId, $saved);
    }

    /**
     * @throws RecordNotFoundException
     */
    public function delete(int $memberId, int $id): void
    {
        $this->masterData->delete($memberId, self::RESOURCE, $id);
    }

    /**
     * Copies an entry. The copy is placed directly below the original.
     * The copy of a task is not done.
     *
     * @return array<string, bool|int|string|list<int>>
     *
     * @throws RecordNotFoundException
     */
    public function copy(int $memberId, int $id): array
    {
        $entry = $this->masterData->get($memberId, self::RESOURCE, $id);
        $date = (string) $entry['entryDate'];
        $period = (int) $entry['period'];

        $copy = $this->save($memberId, null, [...$entry, 'done' => false]);
        $position = array_search($id, array_column($this->getSlot($memberId, $date, $period), 'id'), true);

        return $this->move($memberId, (int) $copy['id'], $date, $period, (int) $position + 1);
    }

    /**
     * Returns the entries of a period or the whole day (period 0) in their order.
     *
     * @return list<array<string, bool|int|string|list<int>>>
     */
    private function getSlot(int $memberId, string $date, int $period): array
    {
        return $this->masterData->findBy($memberId, self::RESOURCE, [['entryDate', '=', $date], ['period', '=', $period]]);
    }

    /**
     * Puts an entry at a position (0 = first) of its slot and numbers the slot anew.
     *
     * @param array<string, bool|int|string|list<int>> $entry
     *
     * @return array<string, bool|int|string|list<int>>
     */
    private function place(int $memberId, array $entry, int $position): array
    {
        $id = (int) $entry['id'];

        $others = array_values(array_filter(
            $this->getSlot($memberId, (string) $entry['entryDate'], (int) $entry['period']),
            static fn (array $other): bool => $other['id'] !== $id,
        ));

        array_splice($others, max(0, min($position, \count($others))), 0, [$entry]);

        foreach ($others as $index => $other) {
            if ($other['sorting'] !== $index + 1) {
                $this->masterData->save($memberId, self::RESOURCE, $other['id'], [...$other, 'sorting' => $index + 1]);
            }
        }

        return $this->masterData->get($memberId, self::RESOURCE, $id);
    }

    /**
     * Done tasks sink to the bottom of their slot: a done task goes to the end, any other
     * entry (new, from another slot or a task that is open again) goes in front of the
     * done ones at the end.
     *
     * @param array<string, bool|int|string|list<int>> $entry
     *
     * @return array<string, bool|int|string|list<int>>
     */
    private function placeByDone(int $memberId, array $entry): array
    {
        $others = array_values(array_filter(
            $this->getSlot($memberId, (string) $entry['entryDate'], (int) $entry['period']),
            static fn (array $other): bool => $other['id'] !== $entry['id'],
        ));

        $position = \count($others);

        if (!$entry['done']) {
            // In front of the done tasks at the end of the slot
            while ($position > 0 && $others[$position - 1]['done']) {
                --$position;
            }
        }

        return $this->place($memberId, $entry, $position);
    }

    /**
     * The date an important entry is shown from: so many days before its day. Empty
     * for "at once" and for values that are no number of days.
     */
    private function getVisibleFrom(mixed $date, mixed $days): string
    {
        if (!\is_string($date) || !is_numeric($days) || (int) $days < 0) {
            return '';
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        // An invalid date is reported by the validator
        if (false === $day || $day->format('Y-m-d') !== $date) {
            return '';
        }

        return $day->modify('-'.min((int) $days, self::MAX_VISIBLE_DAYS).' days')->format('Y-m-d');
    }

    /**
     * The number of days an entry is shown in advance, if it is one of the choices of the
     * app. Null if it is shown at once or from a date the member has chosen.
     *
     * @param array<string, mixed> $entry
     */
    private function getVisibleDays(array $entry): int|null
    {
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($entry['visibleFrom'] ?? ''));
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($entry['entryDate'] ?? ''));

        if (false === $from || false === $day || $from > $day) {
            return null;
        }

        $days = (int) $from->diff($day)->days;

        return \in_array($days, self::VISIBLE_DAYS, true) ? $days : null;
    }

    private function getNextSorting(int $memberId, string $date, int $period): int
    {
        $sorting = array_column($this->getSlot($memberId, $date, $period), 'sorting');

        return [] === $sorting ? 1 : max($sorting) + 1;
    }
}
