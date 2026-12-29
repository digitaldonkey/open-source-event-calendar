<?php

namespace Osec\Tests\Unit\App\Model;

use DateTime;
use DateTimeZone;
use Osec\App\Model\Date\DT;
use Osec\App\Model\IcsImportExportParser;
use Osec\App\Model\PostTypeEvent\Event;
use Osec\Tests\Utilities\TestBase;

/**
 * The ICS export writes every event in its own timezone, so subscribers see the real moment.
 *
 * Before, every timed event got the site's TZID with the wall time of its own timezone: a New York event on a
 * Berlin site was 6 hours early. EXDATE and RDATE follow the event's timezone too, also when the site displays
 * events in the calendar timezone, and each timezone used gets its own VTIMEZONE.
 *
 * @group ics
 */
class IcsExportTimezoneTest extends TestBase
{
    /**
     * Saves an event and loads it again, as the feed export does.
     *
     * @param  string  $timezone  Event timezone.
     * @param  string  $start  Local start, Y-m-d H:i:s.
     * @param  array  $extra  More event fields.
     *
     * @return Event
     */
    private function create(string $timezone, string $start, array $extra = []): Event
    {
        global $osec_app;

        $post_id = self::factory()->post->create(['post_type' => OSEC_POST_TYPE, 'post_status' => 'publish']);
        $allday  = ! empty($extra['allday']);
        $end     = (new DateTime($start, new DateTimeZone($timezone)))->modify($allday ? '+1 day' : '+1 hour');
        (new Event($osec_app, array_merge([
            'post_id'       => $post_id,
            'post'          => get_post($post_id),
            'start'         => new DT($start, $timezone),
            'end'           => new DT($end->format('Y-m-d H:i:s'), $timezone),
            'allday'        => $allday ? 1 : 0,
            'timezone_name' => $timezone,
        ], $extra)))->save(false);

        return new Event($osec_app, $post_id);
    }

    /**
     * Exports events and unfolds the lines.
     *
     * @param  Event[]  $events  Events to export.
     *
     * @return string ICS text.
     */
    private function export(array $events): string
    {
        global $osec_app;

        $ics = IcsImportExportParser::factory($osec_app)->export([
            'events'                    => $events,
            'do_not_export_as_calendar' => false,
        ]);

        return str_replace("\r\n ", '', $ics);
    }

    /**
     * All lines of a property in the events (VTIMEZONE has DTSTART lines of its own).
     *
     * @param  string  $ics  ICS text.
     * @param  string  $property  Property name.
     *
     * @return string[]
     */
    private function lines(string $ics, string $property): array
    {
        preg_match_all('/BEGIN:VEVENT.*?END:VEVENT/s', $ics, $events);
        preg_match_all('/^' . $property . '[;:][^\r\n]*/m', implode("\r\n", $events[0]), $matches);

        return $matches[0];
    }

    /**
     * The moment a DTSTART line means: "Z" is UTC, a TZID is wall time there.
     *
     * @param  string  $line  Property line.
     *
     * @return int Unix timestamp.
     */
    private function moment(string $line): int
    {
        preg_match('/^[A-Z]+(;[^:]*)?:(\d{8}T\d{6})(Z?)$/', $line, $m);
        $timezone = 'Z' === $m[3] ? 'UTC' : (preg_match('/TZID=([^;:]+)/', $m[1], $t) ? $t[1] : '');
        $this->assertNotSame('', $timezone, "Floating time in $line");

        return (new DateTime($m[2], new DateTimeZone($timezone)))->getTimestamp();
    }

    /**
     * @return array[] Event timezone and the DTSTART line expected for 18:00 local on 2026-11-20.
     */
    public static function timed_events(): array
    {
        return [
            'site timezone' => ['Europe/Berlin', 'DTSTART;TZID=Europe/Berlin:20261120T180000'],
            'New York'      => ['America/New_York', 'DTSTART;TZID=America/New_York:20261120T180000'],
            'Tokyo'         => ['Asia/Tokyo', 'DTSTART;TZID=Asia/Tokyo:20261120T180000'],
            'UTC as Z'      => ['UTC', 'DTSTART:20261120T180000Z'],
            // UTC+0 in winter: iCalcreator 2.41 wrote "…Z" (composer-patches/kigkonsult-icalcreator-utc-by-name.patch).
            'London'        => ['Europe/London', 'DTSTART;TZID=Europe/London:20261120T180000'],
            'Lisbon'        => ['Europe/Lisbon', 'DTSTART;TZID=Europe/Lisbon:20261120T180000'],
        ];
    }

    /**
     * @dataProvider timed_events
     */
    public function test_timed_event_is_written_in_its_own_timezone(string $timezone, string $expected)
    {
        $event = $this->create($timezone, '2026-11-20 18:00:00');
        $ics   = $this->export([$event]);

        $this->assertSame([$expected], $this->lines($ics, 'DTSTART'));
        $this->assertSame((int)$event->get('start')->format('U'), $this->moment($expected));
        $this->assertSame(1, count($this->lines($ics, 'DTEND')));
        $this->assertSame((int)$event->get('end')->format('U'), $this->moment($this->lines($ics, 'DTEND')[0]));
    }

    public function test_display_timezone_does_not_change_the_export()
    {
        // "Display events in calendar time zone" sets the dates' display timezone; the export ignores it.
        $event = $this->create('America/New_York', '2026-10-15 20:00:00', [
            'recurrence_rules' => 'FREQ=WEEKLY;COUNT=6',
            'exception_dates'  => '20261029T000000Z',
            'recurrence_dates' => '20261103T000000Z',
        ]);
        $expected = $this->export([$event]);
        $event->get('start')->set_preferred_timezone('Asia/Tokyo');
        $event->get('end')->set_preferred_timezone('Asia/Tokyo');

        $actual = $this->export([$event]);
        foreach (['DTSTART', 'DTEND', 'EXDATE', 'RDATE'] as $property) {
            $this->assertSame($this->lines($expected, $property), $this->lines($actual, $property), $property);
        }
        $this->assertSame(['EXDATE;TZID=America/New_York:20261029T200000'], $this->lines($actual, 'EXDATE'));
    }

    public function test_recurring_event_dates_follow_its_timezone_across_dst()
    {
        // Weekly from Thursday 2026-10-15 20:00 New York; US DST ends 2026-11-01, EU 2026-10-25.
        // Stored exception and recurrence dates carry the date in the series' timezone.
        $event = $this->create('America/New_York', '2026-10-15 20:00:00', [
            'recurrence_rules' => 'FREQ=WEEKLY;COUNT=6',
            'exception_dates'  => '20261029T000000Z',
            'recurrence_dates' => '20261103T000000Z',
        ]);
        $ics = $this->export([$event]);

        $this->assertSame(['DTSTART;TZID=America/New_York:20261015T200000'], $this->lines($ics, 'DTSTART'));
        $this->assertSame(['EXDATE;TZID=America/New_York:20261029T200000'], $this->lines($ics, 'EXDATE'));
        $this->assertSame(['RDATE;TZID=America/New_York:20261103T200000'], $this->lines($ics, 'RDATE'));
    }

    public function test_all_day_event_keeps_its_date()
    {
        $ics = $this->export([$this->create('Asia/Tokyo', '2026-11-20 00:00:00', ['allday' => 1])]);

        $this->assertSame(['DTSTART;VALUE=DATE:20261120'], $this->lines($ics, 'DTSTART'));
        $this->assertSame(['DTEND;VALUE=DATE:20261121'], $this->lines($ics, 'DTEND'));
    }

    public function test_one_vtimezone_per_timezone_around_the_events_dates()
    {
        $ics = $this->export([
            $this->create('America/New_York', '2023-07-20 18:00:00'),
            $this->create('Asia/Tokyo', '2023-07-21 18:00:00'),
            $this->create('America/New_York', '2023-07-22 18:00:00'),
            $this->create('UTC', '2023-07-23 18:00:00'),
        ]);

        preg_match_all('/BEGIN:VTIMEZONE\r\nTZID:([^\r\n]+).*?END:VTIMEZONE/s', $ics, $zones);
        $this->assertSame(['America/New_York', 'Asia/Tokyo'], $zones[1]);
        // The daylight saving transitions written for New York are those of the events' year.
        // US daylight saving time began on 2023-03-12 at 02:00.
        $this->assertStringContainsString("TZNAME:EDT\r\nDTSTART:20230312T020000", $zones[0][0]);
        preg_match_all('/^X-WR-TIMEZONE:[^\r\n]*/m', $ics, $calendar_timezone);
        $this->assertCount(1, $calendar_timezone[0]);
    }

    /**
     * Zones at UTC+0 for part of the year keep their TZID and VTIMEZONE in winter and summer.
     *
     * iCalcreator 2.41 counts a zone as UTC when its offset is 0 (since OSEC 1.1.4): a winter London time became
     * "…Z", a summer one floating, and the VTIMEZONE came out empty. Fixed by
     * composer-patches/kigkonsult-icalcreator-utc-by-name.patch.
     */
    public function test_zone_at_utc_offset_zero_keeps_its_tzid()
    {
        $ics = $this->export([
            $this->create('Europe/London', '2026-01-15 10:00:00'),
            $this->create('Europe/London', '2026-07-15 10:00:00'),
        ]);

        $this->assertSame(
            ['DTSTART;TZID=Europe/London:20260115T100000', 'DTSTART;TZID=Europe/London:20260715T100000'],
            $this->lines($ics, 'DTSTART')
        );
        preg_match('/BEGIN:VTIMEZONE\r\nTZID:Europe\/London.*?END:VTIMEZONE/s', $ics, $zone);
        $this->assertNotEmpty($zone);
        $this->assertStringContainsString('BEGIN:STANDARD', $zone[0]);
        $this->assertStringContainsString('BEGIN:DAYLIGHT', $zone[0]);
    }

    public function test_imported_event_round_trips_to_the_same_moment()
    {
        global $osec_app, $wpdb;

        $url = 'https://example.org/round-trip.ics';
        IcsImportExportParser::factory($osec_app)->import([
            'events_in_db'   => [],
            'feed'           => (object)[
                'feed_id'              => '1',
                'feed_url'             => $url,
                'feed_name'            => 'round trip',
                'feed_category'        => '',
                'feed_tags'            => '',
                'hide_cost'            => '0',
                'comments_enabled'     => '0',
                'map_display_enabled'  => '0',
                'keep_tags_categories' => '0',
                'keep_old_events'      => '0',
                'import_timezone'      => '0',
                'import_post_status'   => 'publish',
            ],
            'comment_status' => 'closed',
            'do_show_map'    => 0,
            'source'         => "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\n"
                . "BEGIN:VEVENT\r\nUID:ny@example.org\r\nDTSTAMP:20260101T000000Z\r\n"
                . "DTSTART;TZID=America/New_York:20261120T180000\r\nDTEND;TZID=America/New_York:20261120T190000\r\n"
                . "SUMMARY:New York\r\nEND:VEVENT\r\n"
                . "BEGIN:VEVENT\r\nUID:utc@example.org\r\nDTSTAMP:20260101T000000Z\r\n"
                . "DTSTART:20260715T160000Z\r\nDTEND:20260715T170000Z\r\nSUMMARY:UTC\r\nEND:VEVENT\r\n"
                . "END:VCALENDAR\r\n",
        ]);
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->prefix}osec_events WHERE ical_feed_url = %s ORDER BY start",
            $url
        ));
        $this->assertCount(2, $ids);

        $moments = [];
        foreach ($ids as $id) {
            $lines     = $this->lines($this->export([new Event($osec_app, (int)$id)]), 'DTSTART');
            $moments[] = gmdate('Y-m-d H:i', $this->moment($lines[0]));
        }
        $this->assertSame(['2026-07-15 16:00', '2026-11-20 23:00'], $moments);
    }
}
