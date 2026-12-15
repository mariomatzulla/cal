<?php

declare(strict_types=1);

namespace MarioMatzulla\Cal\Tests\Unit\Service;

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
use MarioMatzulla\Cal\Service\CalendarFeedBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CalendarFeedBuilder::class)]
final class CalendarFeedBuilderTest extends UnitTestCase
{
    private const TIMEZONE = "BEGIN:VTIMEZONE\r\nTZID:Europe/Berlin\r\nBEGIN:STANDARD\r\nDTSTART:19701025T030000\r\nTZOFFSETFROM:+0200\r\nTZOFFSETTO:+0100\r\nEND:STANDARD\r\nEND:VTIMEZONE\r\n";

    private static function event(string $lines): string
    {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n" . self::TIMEZONE . "BEGIN:VEVENT\r\nDTSTAMP:20261201T000000Z\r\n" . $lines . "END:VEVENT\r\nEND:VCALENDAR\r\n";
    }

    private static function build(array $calendar, iterable $icsData): VCalendar
    {
        $parsed = Reader::read((new CalendarFeedBuilder())->build($calendar, $icsData, '4.0.0', 'Busy'));
        self::assertInstanceOf(VCalendar::class, $parsed);
        return $parsed;
    }

    #[Test]
    public function buildCombinesTheEventsOfTheCalendar(): void
    {
        $feed = self::build(['title' => 'Club', 'timezone' => 'Europe/Berlin'], [
            self::event("UID:a\r\nDTSTART;TZID=Europe/Berlin:20261220T200000\r\nSUMMARY:Concert\r\nLOCATION:Town hall\r\n"),
            self::event("UID:b\r\nDTSTART;TZID=Europe/Berlin:20261221T100000\r\nRRULE:FREQ=WEEKLY;COUNT=3\r\nSUMMARY:Meeting\r\n"),
        ]);
        self::assertSame('-//TYPO3/NONSGML Calendar Base (cal) V4.0.0//EN', (string)$feed->PRODID);
        self::assertSame('PUBLISH', (string)$feed->METHOD);
        self::assertSame('Club', (string)$feed->{'X-WR-CALNAME'});
        self::assertSame('Europe/Berlin', (string)$feed->{'X-WR-TIMEZONE'});
        self::assertSame(CalendarFeedBuilder::REFRESH_INTERVAL, (string)$feed->{'REFRESH-INTERVAL'});
        self::assertSame('DURATION', (string)$feed->{'REFRESH-INTERVAL'}['VALUE']);
        self::assertSame(CalendarFeedBuilder::REFRESH_INTERVAL, (string)$feed->{'X-PUBLISHED-TTL'});
        // the time zone only once
        self::assertCount(1, $feed->select('VTIMEZONE'));
        $events = $feed->select('VEVENT');
        self::assertSame(['Concert', 'Meeting'], array_map(static fn($event): string => (string)$event->SUMMARY, $events));
        self::assertSame('Town hall', (string)$events[0]->LOCATION);
        self::assertSame('FREQ=WEEKLY;COUNT=3', (string)$events[1]->RRULE);
    }

    #[Test]
    public function buildShowsOnlyTheTimeOfPrivateEvents(): void
    {
        $feed = self::build([], [
            self::event("UID:a\r\nDTSTART;TZID=Europe/Berlin:20261220T200000\r\nDTEND;TZID=Europe/Berlin:20261220T220000\r\nSUMMARY:Doctor\r\nDESCRIPTION:Secret\r\nLOCATION:Practice\r\nCLASS:PRIVATE\r\nBEGIN:VALARM\r\nACTION:DISPLAY\r\nTRIGGER:-PT15M\r\nEND:VALARM\r\n"),
            self::event("UID:b\r\nDTSTART;TZID=Europe/Berlin:20261221T200000\r\nSUMMARY:Board\r\nCLASS:confidential\r\n"),
            self::event("UID:c\r\nDTSTART;TZID=Europe/Berlin:20261222T200000\r\nSUMMARY:Public\r\nCLASS:PUBLIC\r\n"),
        ]);
        self::assertNull($feed->{'X-WR-CALNAME'});
        self::assertNull($feed->{'X-WR-TIMEZONE'});
        $events = $feed->select('VEVENT');
        self::assertSame(['Busy', 'Busy', 'Public'], array_map(static fn($event): string => (string)$event->SUMMARY, $events));
        self::assertSame('20261220T220000', (string)$events[0]->DTEND);
        self::assertSame('PRIVATE', (string)$events[0]->CLASS);
        self::assertNull($events[0]->DESCRIPTION);
        self::assertNull($events[0]->LOCATION);
        self::assertSame([], $events[0]->getComponents());
    }

    #[Test]
    public function buildShowsOnlyTheTimeOfAllEventsWithAllBusy(): void
    {
        $data = [self::event("UID:a\r\nDTSTART;TZID=Europe/Berlin:20261220T200000\r\nSUMMARY:Daniel\r\nLOCATION:Hut\r\n")];
        $feed = Reader::read((new CalendarFeedBuilder())->build([], $data, '4.0.0', 'belegt', true));
        self::assertInstanceOf(VCalendar::class, $feed);
        $events = $feed->select('VEVENT');
        self::assertSame('belegt', (string)$events[0]->SUMMARY);
        self::assertNull($events[0]->LOCATION);
        self::assertSame('20261220T200000', (string)$events[0]->DTSTART);
    }

    #[Test]
    public function buildSkipsInvalidData(): void
    {
        $feed = self::build(['title' => ' '], ['', 'no iCalendar data', "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Club\r\nEND:VCARD\r\n", "BEGIN:VCALENDAR\r\nBEGIN:VTODO\r\nUID:t\r\nEND:VTODO\r\nEND:VCALENDAR\r\n"]);
        self::assertNull($feed->{'X-WR-CALNAME'});
        self::assertSame([], $feed->select('VEVENT'));
        self::assertSame([], $feed->select('VTODO'));
    }
}
