<?php

namespace Osec\Tests\Unit\App\Model;

use Osec\App\Model\Date\DT;
use Osec\App\Model\IcsImportExportParser;
use Osec\App\Model\PostTypeEvent\Event;
use Osec\App\Model\PostTypeEvent\EventSearch;
use Osec\Tests\Utilities\TestBase;

/**
 * The ICS export gives back what a feed put in, found by importing and exporting the test feeds.
 *
 * - An all-day series excludes the days its moved occurrences replace (EXDATE as dates, not 1970).
 * - An all-day series ends with UNTIL as a date, as RFC 5545 requires next to a DATE start.
 * - Titles and descriptions are not typographically changed (no curly quotes or dashes).
 *
 * @group ics
 */
class IcsExportFidelityTest extends TestBase
{
    /**
     * Imports an ICS text as a feed.
     *
     * @param  string  $url  Feed URL, identifies the imported events.
     * @param  string  $events  VEVENT blocks.
     *
     * @return Event[] Imported events, by start.
     */
    private function import(string $url, string $events): array
    {
        global $osec_app;

        IcsImportExportParser::factory($osec_app)->import([
            'events_in_db'   => [],
            'feed'           => (object)[
                'feed_id'              => '1',
                'feed_url'             => $url,
                'feed_name'            => 'fidelity',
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
            'source'         => "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nX-WR-TIMEZONE:America/Halifax\r\n"
                . $events . "END:VCALENDAR\r\n",
        ]);

        return array_map(
            fn($id) => new Event($osec_app, (int)$id),
            EventSearch::factory($osec_app)->get_event_ids_for_feed($url)
        );
    }

    /**
     * Exports events and returns the unfolded lines of one property, from the events only.
     *
     * @param  Event[]  $events  Events to export.
     * @param  string  $property  Property name.
     *
     * @return string[]
     */
    private function exported(array $events, string $property): array
    {
        global $osec_app;

        $ics = str_replace("\r\n ", '', IcsImportExportParser::factory($osec_app)->export([
            'events'                    => $events,
            'do_not_export_as_calendar' => false,
        ]));
        preg_match_all('/BEGIN:VEVENT.*?END:VEVENT/s', $ics, $blocks);
        preg_match_all('/^' . $property . '[;:][^\r\n]*/m', implode("\r\n", $blocks[0]), $matches);

        return $matches[0];
    }

    /**
     * The series of a moved all-day occurrence, as Google Calendar writes it.
     *
     * @return string VEVENT blocks.
     */
    private static function all_day_series_with_moved_occurrence(): string
    {
        return "BEGIN:VEVENT\r\nUID:ride@example.org\r\nDTSTAMP:20250101T000000Z\r\n"
            . "DTSTART;VALUE=DATE:20250416\r\nDTEND;VALUE=DATE:20250417\r\n"
            . "RRULE:FREQ=WEEKLY;WKST=SU;UNTIL=20250528;BYDAY=WE\r\nSUMMARY:Weekly ride\r\nEND:VEVENT\r\n"
            . "BEGIN:VEVENT\r\nUID:ride@example.org\r\nDTSTAMP:20250101T000000Z\r\n"
            . "RECURRENCE-ID;VALUE=DATE:20250423\r\nDTSTART;VALUE=DATE:20250424\r\nDTEND;VALUE=DATE:20250425\r\n"
            . "SUMMARY:Weekly ride (moved)\r\nEND:VEVENT\r\n";
    }

    public function test_all_day_series_excludes_the_moved_day()
    {
        $events = $this->import('https://example.org/ride.ics', self::all_day_series_with_moved_occurrence());
        $series = array_values(array_filter($events, fn(Event $e) => (bool)$e->get('recurrence_rules')))[0];

        $this->assertSame('20250423T000000Z', $series->get('exception_dates'));
        $this->assertSame(['EXDATE;VALUE=DATE:20250423'], $this->exported([$series], 'EXDATE'));
    }

    public function test_all_day_exclusion_stored_by_older_versions_exports_as_its_date()
    {
        global $osec_app;

        // Before 1.2.3 the import stored an all-day override's date without time.
        $post_id = self::factory()->post->create(['post_type' => OSEC_POST_TYPE]);
        $event = new Event($osec_app, [
            'post_id'          => $post_id,
            'post'             => get_post($post_id),
            'start'            => new DT('2025-04-16 00:00:00', 'America/Halifax'),
            'end'              => new DT('2025-04-17 00:00:00', 'America/Halifax'),
            'allday'           => true,
            'timezone_name'    => 'America/Halifax',
            'recurrence_rules' => 'FREQ=WEEKLY;COUNT=5;BYDAY=WE',
            'exception_dates'  => '20250423,20250507T000000Z',
            'recurrence_dates' => '20250501T000000Z',
        ]);

        $this->assertSame(['EXDATE;VALUE=DATE:20250423,20250507'], $this->exported([$event], 'EXDATE'));
        $this->assertSame(['RDATE;VALUE=DATE:20250501'], $this->exported([$event], 'RDATE'));
    }

    public function test_zone_stored_with_leading_slash_exports_by_its_name()
    {
        global $osec_app;

        // Before 1.2.3, PHP with the system tzdata stored libical's "/Europe/Stockholm" as it came.
        $post_id = self::factory()->post->create(['post_type' => OSEC_POST_TYPE]);
        $event = new Event($osec_app, [
            'post_id'       => $post_id,
            'post'          => get_post($post_id),
            'start'         => new DT('2025-03-20 10:00:00', 'Europe/Stockholm'),
            'end'           => new DT('2025-03-20 11:00:00', 'Europe/Stockholm'),
            'timezone_name' => '/Europe/Stockholm',
        ]);

        $this->assertSame(['DTSTART;TZID=Europe/Stockholm:20250320T100000'], $this->exported([$event], 'DTSTART'));
    }

    public function test_all_day_series_until_is_a_date()
    {
        $events = $this->import('https://example.org/ride-until.ics', self::all_day_series_with_moved_occurrence());
        $series = array_values(array_filter($events, fn(Event $e) => (bool)$e->get('recurrence_rules')))[0];

        $this->assertSame(['RRULE:FREQ=WEEKLY;UNTIL=20250528;BYDAY=WE;WKST=SU'], $this->exported([$series], 'RRULE'));
    }

    public function test_timed_series_until_stays_utc()
    {
        $events = $this->import(
            'https://example.org/timed.ics',
            "BEGIN:VEVENT\r\nUID:timed@example.org\r\nDTSTAMP:20250101T000000Z\r\n"
            . "DTSTART;TZID=America/Halifax:20250416T180000\r\nDTEND;TZID=America/Halifax:20250416T190000\r\n"
            . "RRULE:FREQ=WEEKLY;UNTIL=20250528T210000Z;BYDAY=WE\r\nSUMMARY:Timed\r\nEND:VEVENT\r\n"
        );

        $this->assertSame(['RRULE:FREQ=WEEKLY;UNTIL=20250528T210000Z;BYDAY=WE'], $this->exported($events, 'RRULE'));
    }

    public function test_title_and_description_are_exported_as_written()
    {
        $events = $this->import(
            'https://example.org/text.ics',
            "BEGIN:VEVENT\r\nUID:text@example.org\r\nDTSTAMP:20250101T000000Z\r\n"
            . "DTSTART:20250416T180000Z\r\nDTEND:20250416T190000Z\r\n"
            . "SUMMARY:New Zealand - Norway's match...\r\n"
            . "DESCRIPTION:It's on -- don't miss it\r\nEND:VEVENT\r\n"
        );

        // Double quotes are left out here: iCalcreator itself writes them as single quotes.
        $this->assertSame(["SUMMARY:New Zealand - Norway's match..."], $this->exported($events, 'SUMMARY'));
        $this->assertSame(["DESCRIPTION:It's on -- don't miss it"], $this->exported($events, 'DESCRIPTION'));
    }

    public function test_texturize_runs_again_after_the_export_in_the_same_order()
    {
        global $wp_filter;

        $order = fn(string $hook) => array_map(
            fn($priority) => array_keys($priority),
            $wp_filter[$hook]->callbacks
        );
        $before = [$order('the_title'), $order('the_content')];
        $events = $this->import(
            'https://example.org/order.ics',
            "BEGIN:VEVENT\r\nUID:order@example.org\r\nDTSTAMP:20250101T000000Z\r\n"
            . "DTSTART:20250416T180000Z\r\nSUMMARY:A - B\r\nDESCRIPTION:\"x\"\r\nEND:VEVENT\r\n"
        );
        $this->exported($events, 'SUMMARY');

        $this->assertSame($before, [$order('the_title'), $order('the_content')]);
        $this->assertSame('A &#8211; B', apply_filters('the_title', 'A - B'));
    }
}
