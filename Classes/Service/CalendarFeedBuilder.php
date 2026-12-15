<?php

declare(strict_types=1);

namespace MarioMatzulla\Cal\Service;

/**
 * This file is part of the TYPO3 extension Calendar Base (cal).
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */
use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\ParseException;
use Sabre\VObject\Reader;

/**
 * iCalendar subscription of a calendar: one VCALENDAR with all events of the calendar.
 * The events are taken from their stored iCalendar data (field caldav_data, see IcsGenerator),
 * so the feed contains the same data as the ICS download and CalDAV, recurrences and their exceptions included.
 * Private and confidential events (CLASS) only keep their time, their title is the "busy" text;
 * with $allBusy all events.
 */
class CalendarFeedBuilder
{
    /**
     * How often calendar clients should reload the subscription
     */
    public const REFRESH_INTERVAL = 'PT12H';

    /**
     * Properties of private events that are kept: the time, the recurrence and the status
     */
    private const BUSY_PROPERTIES = ['UID', 'DTSTAMP', 'DTSTART', 'DTEND', 'DURATION', 'RRULE', 'RDATE', 'EXDATE', 'RECURRENCE-ID', 'SEQUENCE', 'STATUS', 'TRANSP', 'CLASS'];

    /**
     * @param array<string, mixed> $calendar record of the calendar (title, timezone)
     * @param iterable<string> $icsData stored iCalendar data of the events
     * @param string $busyTitle title of private and confidential events
     * @param bool $allBusy all events only with their time (view.privateEvents.allBusy)
     */
    public function build(array $calendar, iterable $icsData, string $version, string $busyTitle, bool $allBusy = false): string
    {
        $vcalendar = new VCalendar(['PRODID' => sprintf(IcsBuilder::PRODID, $version)]);
        $vcalendar->add('METHOD', 'PUBLISH');
        $title = trim((string)($calendar['title'] ?? ''));
        if ($title !== '') {
            $vcalendar->add('X-WR-CALNAME', $title);
        }
        $timezone = trim((string)($calendar['timezone'] ?? ''));
        if ($timezone !== '') {
            $vcalendar->add('X-WR-TIMEZONE', $timezone);
        }
        $vcalendar->add('REFRESH-INTERVAL', self::REFRESH_INTERVAL, ['VALUE' => 'DURATION']);
        $vcalendar->add('X-PUBLISHED-TTL', self::REFRESH_INTERVAL);

        $timezones = [];
        $events = [];
        foreach ($icsData as $data) {
            foreach ($this->parse((string)$data) as $component) {
                if ($component->name === 'VTIMEZONE') {
                    $timezones[(string)$component->TZID] ??= $component;
                } elseif ($component->name === 'VEVENT') {
                    $events[] = $allBusy || self::isPrivate($component) ? self::busy($component, $busyTitle) : $component;
                }
            }
        }
        foreach ([...array_values($timezones), ...$events] as $component) {
            $vcalendar->add($component);
        }
        return $vcalendar->serialize();
    }

    /**
     * VTIMEZONE and VEVENT components of the iCalendar data of an event, nothing if the data is invalid
     *
     * @return list<Component>
     */
    private function parse(string $data): array
    {
        if (trim($data) === '') {
            return [];
        }
        try {
            $parsed = Reader::read($data, Reader::OPTION_FORGIVING);
        } catch (ParseException) {
            return [];
        }
        if (!$parsed instanceof VCalendar) {
            return [];
        }
        $components = [];
        foreach ($parsed->getComponents() as $component) {
            if (in_array($component->name, ['VTIMEZONE', 'VEVENT'], true)) {
                $components[] = clone $component;
            }
        }
        return $components;
    }

    private static function isPrivate(Component $event): bool
    {
        return in_array(strtoupper((string)$event->CLASS), ['PRIVATE', 'CONFIDENTIAL'], true);
    }

    /**
     * Only the time of a private event, with the "busy" text as title
     */
    private static function busy(Component $event, string $busyTitle): Component
    {
        foreach ($event->children() as $child) {
            if (!$child instanceof Component && !in_array($child->name, self::BUSY_PROPERTIES, true)) {
                $event->remove($child);
            }
        }
        // alarms etc. of the owner
        foreach ($event->getComponents() as $component) {
            $event->remove($component);
        }
        $event->add('SUMMARY', $busyTitle);
        return $event;
    }
}
