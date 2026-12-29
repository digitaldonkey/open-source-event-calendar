<?php

namespace Osec\Tests\Unit\App\Model;

use Osec\App\Model\Date\Timezones;
use Osec\App\Model\IcsImportExportParser;
use Osec\App\Model\PostTypeEvent\Event;
use Osec\App\Model\PostTypeEvent\EventSearch;
use Osec\Tests\Utilities\TestBase;

/**
 * Feed import of what real calendar producers write, found with the test calendars of python-icalendar.
 *
 * - Microsoft Exchange/Outlook name time zones the Windows way ("Pacific Standard Time"): the feed imports, the
 *   event gets the matching IANA zone.
 * - A VEVENT without DTSTART is left out and reported; the rest of the feed still imports.
 * - Europe/London keeps its zone in winter (iCalcreator 2.41 made it UTC, patched).
 * - Zone names that are not current IANA names (old ones Google still writes, "Asia/Calcutta"; libical's
 *   "/Europe/Stockholm", stored without the slash on every PHP build) keep their zone, so a series keeps its wall clock across DST. Since 1.0.7 they were
 *   stored as UTC (`Timezones::get_name()`).
 *
 * @group ics
 */
class IcsImportProviderQuirksTest extends TestBase
{
    /**
     * Imports a calendar text as a feed.
     *
     * @param  string  $url  Feed URL, identifies the imported events.
     * @param  string  $events  VTIMEZONE and VEVENT blocks.
     *
     * @return array{0: Event[], 1: array} Imported events and the import result.
     */
    private function import(string $url, string $events): array
    {
        global $osec_app;

        $result = IcsImportExportParser::factory($osec_app)->import([
            'events_in_db'   => [],
            'feed'           => (object)[
                'feed_id'              => '1',
                'feed_url'             => $url,
                'feed_name'            => 'quirks',
                'feed_category'        => '',
                'feed_tags'            => '',
                'hide_cost'            => '0',
                'comments_enabled'     => '0',
                'map_display_enabled'  => '0',
                'keep_tags_categories' => '0',
                'keep_old_events'      => '0',
                'import_timezone'      => '1',
                'import_post_status'   => 'publish',
            ],
            'comment_status' => 'closed',
            'do_show_map'    => 0,
            'source'         => "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:Microsoft Exchange Server 2010\r\n"
                . $events . "END:VCALENDAR\r\n",
        ]);
        $events = array_map(
            fn($id) => new Event($osec_app, (int)$id),
            EventSearch::factory($osec_app)->get_event_ids_for_feed($url)
        );

        return [$events, $result];
    }

    public function test_windows_time_zone_name_imports_as_iana_zone()
    {
        [$events] = $this->import(
            'https://example.org/exchange.ics',
            "BEGIN:VTIMEZONE\r\nTZID:Pacific Standard Time\r\n"
            . "BEGIN:STANDARD\r\nDTSTART:16010101T020000\r\nTZOFFSETFROM:-0700\r\nTZOFFSETTO:-0800\r\n"
            . "RRULE:FREQ=YEARLY;INTERVAL=1;BYDAY=1SU;BYMONTH=11\r\nEND:STANDARD\r\n"
            . "BEGIN:DAYLIGHT\r\nDTSTART:16010101T020000\r\nTZOFFSETFROM:-0800\r\nTZOFFSETTO:-0700\r\n"
            . "RRULE:FREQ=YEARLY;INTERVAL=1;BYDAY=2SU;BYMONTH=3\r\nEND:DAYLIGHT\r\nEND:VTIMEZONE\r\n"
            . "BEGIN:VEVENT\r\nUID:exchange@example.org\r\nDTSTAMP:20170101T000000Z\r\n"
            . "DTSTART;TZID=\"Pacific Standard Time\":20170224T120000\r\n"
            . "DTEND;TZID=\"Pacific Standard Time\":20170224T123000\r\nSUMMARY:Exchange meeting\r\nEND:VEVENT\r\n"
        );

        $this->assertCount(1, $events);
        $this->assertSame('America/Los_Angeles', $events[0]->get('timezone_name'));
        $this->assertSame('2017-02-24 20:00', $events[0]->get('start')->format_to_gmt('Y-m-d H:i'));
    }

    public function test_event_without_start_is_left_out_and_reported()
    {
        [$events, $result] = $this->import(
            'https://example.org/no-start.ics',
            "BEGIN:VEVENT\r\nUID:no-start@example.org\r\nDTSTAMP:20170101T000000Z\r\nSUMMARY:No start\r\nEND:VEVENT\r\n"
            . "BEGIN:VEVENT\r\nUID:with-start@example.org\r\nDTSTAMP:20170101T000000Z\r\n"
            . "DTSTART:20170224T120000Z\r\nSUMMARY:With start\r\nEND:VEVENT\r\n"
        );

        $this->assertSame(['With start'], array_map(fn(Event $e) => $e->get('post')->post_title, $events));
        $this->assertContains('1 event was not imported: it has no start date (DTSTART).', $result['messages']);
    }
    /**
     * A weekly series in Stockholm from before to after the switch to summer time, one date excluded.
     *
     * @param  string  $tzid  How the feed names Europe/Stockholm.
     * @param  string  $uid  Event UID.
     *
     * @return string VTIMEZONE and VEVENT, the DTSTART line folded inside the TZID as RFC 5545 allows.
     */
    private function stockholm_series(string $tzid, string $uid): string
    {
        $dtstart = "DTSTART;TZID={$tzid}:20250320T100000";

        return "BEGIN:VTIMEZONE\r\nTZID:{$tzid}\r\nX-LIC-LOCATION:Europe/Stockholm\r\n"
            . "BEGIN:STANDARD\r\nDTSTART:19701025T030000\r\nTZOFFSETFROM:+0200\r\nTZOFFSETTO:+0100\r\n"
            . "RRULE:FREQ=YEARLY;BYDAY=-1SU;BYMONTH=10\r\nEND:STANDARD\r\n"
            . "BEGIN:DAYLIGHT\r\nDTSTART:19700329T020000\r\nTZOFFSETFROM:+0100\r\nTZOFFSETTO:+0200\r\n"
            . "RRULE:FREQ=YEARLY;BYDAY=-1SU;BYMONTH=3\r\nEND:DAYLIGHT\r\nEND:VTIMEZONE\r\n"
            . "BEGIN:VEVENT\r\nUID:{$uid}\r\nDTSTAMP:20250101T000000Z\r\n"
            . substr($dtstart, 0, 20) . "\r\n " . substr($dtstart, 20) . "\r\n"
            . "DTEND;TZID={$tzid}:20250320T110000\r\nRRULE:FREQ=WEEKLY;COUNT=3\r\n"
            . "EXDATE;TZID={$tzid}:20250327T100000\r\nSUMMARY:Evolution meeting\r\nEND:VEVENT\r\n";
    }

    /**
     * Instance starts of an event, in UTC.
     *
     * @param  Event  $event  Imported event.
     *
     * @return string[] Instance starts as Y-m-d H:i.
     */
    private function instance_starts(Event $event): array
    {
        global $wpdb;

        $starts = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT start FROM {$wpdb->prefix}osec_event_instances WHERE post_id = %d ORDER BY start",
                $event->get('post_id')
            )
        );

        return array_map(fn($start) => gmdate('Y-m-d H:i', (int)$start), $starts);
    }

    /**
     * @dataProvider prefixed_tzids
     */
    public function test_non_canonical_time_zone_name_keeps_its_zone(string $tzid, string $stored)
    {
        [$events, $result] = $this->import(
            'https://example.org/evolution-' . md5($tzid) . '.ics',
            $this->stockholm_series($tzid, md5($tzid) . '@example.org')
        );

        $this->assertCount(1, $events, implode(' ', $result['messages'] ?? []));
        $this->assertSame($stored, $events[0]->get('timezone_name'));
        // 10:00 CET, then 10:00 CEST after 2025-03-30; 2025-03-27 is excluded.
        $this->assertSame(['2025-03-20 09:00', '2025-04-03 08:00'], $this->instance_starts($events[0]));
    }

    public static function prefixed_tzids(): array
    {
        return [
            'IANA'                 => ['Europe/Stockholm', 'Europe/Stockholm'],
            'libical, one segment' => ['/Europe/Stockholm', 'Europe/Stockholm'],
        ];
    }

    /**
     * Google still writes old zone names. Since 1.0.7 the event was stored as UTC.
     */
    public function test_old_zone_name_is_kept()
    {
        [$events] = $this->import(
            'https://example.org/calcutta.ics',
            "BEGIN:VEVENT\r\nUID:calcutta@example.org\r\nDTSTAMP:20250101T000000Z\r\n"
            . "DTSTART;TZID=Asia/Calcutta:20250710T100000\r\nDTEND;TZID=Asia/Calcutta:20250710T110000\r\n"
            . "SUMMARY:Calcutta\r\nEND:VEVENT\r\n"
        );

        $this->assertSame('Asia/Calcutta', $events[0]->get('timezone_name'));
        $this->assertSame('2025-07-10 04:30', $events[0]->get('start')->format_to_gmt('Y-m-d H:i'));
        $this->assertSame('2025-07-10 10:00', $events[0]->get('start')->format('Y-m-d H:i', 'Asia/Calcutta'));
    }

    /**
     * A winter London time keeps its zone. iCalcreator 2.41 counted London as UTC whenever its offset was 0
     * (since OSEC 1.1.4); composer-patches/kigkonsult-icalcreator-utc-by-name.patch restores the name check.
     */
    public function test_london_in_winter_keeps_its_zone()
    {
        [$events] = $this->import(
            'https://example.org/london.ics',
            "BEGIN:VEVENT\r\nUID:london@example.org\r\nDTSTAMP:20250101T000000Z\r\n"
            . "DTSTART;TZID=Europe/London:20250115T100000\r\nDTEND;TZID=Europe/London:20250115T110000\r\n"
            . "RRULE:FREQ=MONTHLY;COUNT=7\r\nSUMMARY:London\r\nEND:VEVENT\r\n"
        );

        $this->assertSame('Europe/London', $events[0]->get('timezone_name'));
        // 10:00 GMT in January, 10:00 BST (09:00 UTC) in July.
        $this->assertSame(['2025-01-15 10:00', '2025-07-15 09:00'], [
            $this->instance_starts($events[0])[0],
            $this->instance_starts($events[0])[6],
        ]);
    }

    public function test_zone_guesser_names()
    {
        global $osec_app;
        $timezones = Timezones::factory($osec_app);

        $this->assertSame('Europe/Berlin', $timezones->get_name('Europe/Berlin'));
        $this->assertSame('America/Los_Angeles', $timezones->get_name('Pacific Standard Time'));
        $this->assertSame('Europe/London', $timezones->get_name('GMT Standard Time'));
        $this->assertSame('Asia/Calcutta', $timezones->get_name('Asia/Calcutta'));
        $this->assertSame('Europe/Kiev', $timezones->get_name('Europe/Kiev'));
        $this->assertSame('America/New_York', $timezones->get_name('US/Eastern'));
        $this->assertSame('Europe/Stockholm', $timezones->get_name('/Europe/Stockholm'));
        $this->assertFalse($timezones->get_name('My Custom Zone'));
        $this->assertSame('UTC', $timezones->get_name(null));
        // No name: the guesser finds none, so Timezones::get() falls back to the site zone (as before 1.0.7).
        $this->assertFalse($timezones->get_name(''));
        $this->assertSame('UTC', $timezones->get_name('0'));
    }

    /**
     * The slash goes before parsing: PHP with its bundled tzdata (php.net builds, CI) rejects "/Europe/Stockholm"
     * in iCalcreator's parse(), PHP with the system tzdata (Debian) accepts it, so the import test alone passes
     * on Debian either way.
     */
    public function test_tzid_leading_slash_is_removed_before_parsing()
    {
        global $osec_app;
        $parser = IcsImportExportParser::factory($osec_app);
        $strip  = new \ReflectionMethod($parser, 'strip_tzid_leading_slash');

        $source = "BEGIN:VTIMEZONE\r\nTZID:/Europe/Stockholm\r\nEND:VTIMEZONE\r\n"
            . "DTSTART;TZID=/Europe\r\n /Stockholm:20250320T100000\r\n"
            . "DTEND;VALUE=DATE-TIME;TZID=\"/Europe/Berlin\":20250320T110000\r\n"
            . "EXDATE;TZID=/freeassociation.sourceforge.net/Europe/Berlin:20250327T100000\r\n"
            . "DESCRIPTION:Use DTSTART;TZID=/Europe/Paris\r\n";

        $this->assertSame(
            "BEGIN:VTIMEZONE\r\nTZID:Europe/Stockholm\r\nEND:VTIMEZONE\r\n"
            . "DTSTART;TZID=Europe/Stockholm:20250320T100000\r\n"
            . "DTEND;VALUE=DATE-TIME;TZID=\"Europe/Berlin\":20250320T110000\r\n"
            . "EXDATE;TZID=/freeassociation.sourceforge.net/Europe/Berlin:20250327T100000\r\n"
            . "DESCRIPTION:Use DTSTART;TZID=/Europe/Paris\r\n",
            $strip->invoke($parser, $source)
        );

        // Nothing to change: the feed is passed on as it came, folds included.
        $plain = "DTSTART;TZID=Europe/Stockholm:20250320T100000\r\nDESCRIPTION:a\r\n b\r\n";
        $this->assertSame($plain, $strip->invoke($parser, $plain));
    }
}
