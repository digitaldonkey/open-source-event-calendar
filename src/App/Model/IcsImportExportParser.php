<?php

namespace Osec\App\Model;

use DateTime;
use DateTimeZone;
use Kigkonsult\Icalcreator\CalendarComponent;
use Kigkonsult\Icalcreator\IcalInterface;
use Kigkonsult\Icalcreator\Pc;
use Kigkonsult\Icalcreator\Vcalendar;
use Kigkonsult\Icalcreator\Util\VtimezonePopulateFactory;
use Kigkonsult\Icalcreator\Vevent;
use Osec\App\Model\Date\DT;
use Osec\App\Model\Date\Timezones;
use Osec\App\Model\PostTypeEvent\Event;
use Osec\App\Model\PostTypeEvent\EventFeedTerms;
use Osec\App\Model\PostTypeEvent\EventSearch;
use Osec\App\Model\PostTypeEvent\EventTaxonomy;
use Osec\App\View\Event\EventAvatarView;
use Osec\App\View\Event\EventContentView;
use Osec\App\View\PlainText;
use Osec\App\View\RepeatRuleToText;
use Osec\Bootstrap\OsecBaseClass;
use Osec\Exception\BootstrapException;
use Osec\Exception\Exception;
use Osec\Exception\ImportExportParseException;
use Osec\Exception\InvalidArgumentException;
use Osec\Exception\TimezoneException;
use WpOrg\Requests\Iri;

/**
 * The ics import/export engine.
 *
 * @since      2.0
 * @author     Time.ly Network Inc.
 * @package Ical
 * @replaces Ai1ec_Ics_Import_Export_Engine
 */
class IcsImportExportParser extends OsecBaseClass implements ImportExportParserInterface
{
    protected ?TaxonomyAdapter $taxonomyAdapter = null;

    /**
     * Recurrence rule class. Contains filter method.
     */
    protected ?RepeatRuleToText $ruleFilter = null;

    /**
     * Timezones used by the events of the export running now, as keys. Each gets a VTIMEZONE.
     *
     * @var array<string, true>
     */
    protected array $export_timezones = [];

    /**
     * @var array $override_exclussions Format is [UID][] = ['post_id' => int, 'recurrence_id' => int|string|null].
     *
     * Overriding events (same UID) may a REOCURRENCE-ID
     * containing a date, to alter the provided FREQ.
     * Thus events having a REOCURRENCE-ID need to get into
     * the exclude list of the parent (repeating) event.
     *
     * Holds one entry per imported event until the calendar is done, so only
     * IDs and dates: keeping the Event objects cost about 100 MB per 10,000 events.
     */
    protected $override_exclussions = [];

    /**
     * @param  array  $arguments
     *
     * @return array
     * @throws ImportExportParseException
     */
    public function import(array $arguments): array
    {
        $unique_prefix = site_url();
        $unique        = md5($unique_prefix . $arguments['feed']->feed_url);
        $cal           = Vcalendar::factory([IcalInterface::UNIQUE_ID => $unique]);

        try {
            $parsed = $cal->parse($this->strip_tzid_leading_slash($arguments['source']));
        } catch (\Throwable $exception) {
            // iCalcreator validates the whole calendar while parsing, so a single
            // malformed property (a RRULE the RFC does not allow, for example)
            // rejects the feed. Report it instead of failing the request.
            throw new ImportExportParseException(
                esc_html(
                    'The feed could not be read: ' . $exception->getMessage()
                )
            );
        }

        if ($parsed) {
            try {
                $result = $this->add_vcalendar_events_to_db(
                    $cal,
                    $arguments
                );
            } catch (ImportExportParseException $exception) {
                throw new ImportExportParseException(
                    esc_html(
                        'Processing "' . $arguments['source'] .
                        '" triggered error: ' . $exception->getMessage()
                    )
                );
            }

            return $result;
        }
        throw new ImportExportParseException('The passed string is not a valid ics feed');
    }

    /**
     * Process vcalendar instance - add events to database.
     *
     * @param  vcalendar  $v  Calendar to retrieve data from.
     * @param  array  $args  Arbitrary arguments map.
     *
     * @return array Info about Import
     *
     * @internal param string   $comment_status WP comment status: 'open' or
     *   'closed'.
     * @internal param int      $do_show_map    Map display status (DB boolean: 0
     *   or 1).
     *
     * @internal param stdClass $feed           Instance of feed (see Ai1ecIcs
     *   plugin).
     */
    public function add_vcalendar_events_to_db(Vcalendar $v, array $args): array
    {
        // The parser is shared within a process, e.g. by the cron import of all
        // feeds, so overrides of an earlier calendar must not be processed again.
        $this->override_exclussions = [];
        $output         = [
            'count'            => 0,
            'events_to_delete' => $args['events_in_db'] ?? 0,
            'messages'         => [],
            'name'             => $v->getXprop('X-WR-CALNAME'),
        ];
        $feed           = $args['feed'] ?? null;
        $comment_status = $args['comment_status'] ?? 'open';
        $do_show_map    = $args['do_show_map'] ?? 0;
        $v->sort();

        /**
         * Timezone Data
         *
         * @var string $local_timezone WP Timezone
         */
        $local_timezone = Timezones::factory($this->app)->get_default_timezone();

        /**
         * @var string $x_wr_timezone X-WR-TIMEZONE
         *  - is not part of the iCalendar standard in either RFC 2445 or RFC 5545.
         *  - is typically used fora default calendar display timezone.
         *  - WR timezone is used for Force Override true, falling back to local.
         */
        $x_wr_timezone = null;
        $x_wr_timezone_comp = $v->getXprop('X-WR-TIMEZONE');
        if (is_array($x_wr_timezone_comp) && isset($x_wr_timezone_comp[1])) {
            // "Specify your timestamps in UTC and add the X-WR-TIMEZONE"
            $x_wr_timezone = (string) $x_wr_timezone_comp[1];
        }
        $x_wr_timezone = $this->isRecognizedTz($x_wr_timezone) ? $x_wr_timezone : null;
        unset($x_wr_timezone_comp);

        // UI "Assign default time zone to events in UTC, DATE (only) Floating local time events.
        $override_timezone = $x_wr_timezone ?? $local_timezone;

        /**
         * Change override timzone for feed
         *
         * Alter time zone of a feed. Effecting UTC and DATE (only) Floating local time events.
         *
         * @since 1.5
         *
         * @param string $override_timezone Currently calculated value
         * @param  object  $feed  Ical feed
         * @param  ?string  $x_wr_timezone  X_WR_TIMEZONE if available
         * @param  string  $local_timezone  Default Timezone
         */
        $override_timezone = apply_filters(
            'osec_feed_timezone_override',
            $override_timezone,
            $feed,
            $x_wr_timezone,
            $local_timezone
        );

        // Filter out events only.
        $events = array_filter(
            $v->getComponents(),
            fn($c) => $c instanceof \Kigkonsult\Icalcreator\Vevent
        );

        // A rule the generator cannot apply is reported, not thrown, so the
        // rest of the feed still imports. Collect what happened per feed.
        $truncated      = 0;
        $invalid        = 0;
        $on_truncated   = function () use (&$truncated) {
            ++$truncated;
        };
        $on_invalid     = function () use (&$invalid) {
            ++$invalid;
        };
        add_action('osec_recurrence_truncated', $on_truncated);
        add_action('osec_recurrence_rule_invalid', $on_invalid);
        $too_long       = 0;
        $on_too_long    = function () use (&$too_long) {
            ++$too_long;
        };
        add_action('osec_event_value_too_long', $on_too_long);
        $uid_too_long   = 0;
        $uid_length     = Event::column_length('ical_uid');
        $no_start       = 0;

        // Walk events.
        $walked = 0;
        foreach ($events as $e) {
            /* @var \Kigkonsult\Icalcreator\Vevent $e Vevent component. */
            ++$walked;
            if (0 === $walked % 500) {
                $this->release_runtime_cache();
            }

            // RFC 5545 requires DTSTART in a feed (no METHOD); without one there is no date to show.
            if (! $e->getDtstart()) {
                ++$no_start;
                continue;
            }

            /* @var array $data Data to create Event */
            $data = $this->process_event_date_fields(
                $e,
                $local_timezone, // Default
                (bool) $feed->import_timezone, // Should override
                $x_wr_timezone, // Calendar TZ
                $override_timezone
            );

            $event_timezone = $data['start']->getObject()->getTimezone()->getName();
            $allday = $data['allday'];

            // Shortened, the UID would never match on the next import and the event would be duplicated each time.
            if ($uid_length && mb_strlen($this->getIcalUid($e, $allday)) > $uid_length) {
                ++$uid_too_long;
                continue;
            }

            /* Categories */
            // One call per CATEGORIES line, false after the last one.
            $categories = [];
            while (false !== ($category = $e->getCategories())) {
                $categories[] = $category;
            }
            $imported_cat = [EventTaxonomy::CATEGORIES => []];
            // If the user chose to preserve taxonomies during import, add categories.
            if ($categories && $feed->keep_tags_categories) {
                $imported_cat = $this->add_categories_and_tags(
                    implode(',', $categories),
                    $imported_cat,
                    false,
                    true
                );
            }
            $feed_categories = $feed->feed_category;
            if (! empty($feed_categories)) {
                $imported_cat = $this->add_categories_and_tags(
                    $feed_categories,
                    $imported_cat,
                    false,
                    false
                );
            }

            /* Tags */
            $tags = $e->getXprop('X-TAGS', false, true);
            $imported_tags = [EventTaxonomy::TAGS => []];
            // If the user chose to preserve taxonomies during import, add tags.
            if ($tags && $feed->keep_tags_categories) {
                $imported_tags = $this->add_categories_and_tags(
                    $tags[1]['value'],
                    $imported_tags,
                    true,
                    true
                );
            }
            $feed_tags = $feed->feed_tags;
            if (! empty($feed_tags)) {
                $imported_tags = $this->add_categories_and_tags(
                    $feed_tags,
                    $imported_tags,
                    true,
                    true
                );
            }

            // =======================================
            // = Recurrence rules & recurrence dates =
            // =======================================
            $rrule = $e->createRrule();
            if ($rrule) {
                // Remove prefix `RRULE:`
                $rrule = explode(':', (string)$rrule);
                $rrule = trim(end($rrule));
            }

            $exrule = $e->createExrule();
            if ($exrule) {
                // Remove Prefix `EXULE:`
                $exrule = explode(':', (string)$exrule);
                $exrule = trim(end($exrule));
            }

            // Every RDATE line, each may list several dates.
            $rdates = [];
            while (false !== ($pc = $e->getRdate(null, true))) {
                array_push($rdates, ...$this->recurrence_dates($pc, $allday, $event_timezone));
            }
            $rdate = $rdates ? implode(',', array_unique($rdates)) : null;

            // ===================
            // = Exception dates =
            // ===================

            $exdates = [];
            while (false !== ($pc = $e->getExdate(null, true))) {
                array_push($exdates, ...$this->recurrence_dates($pc, $allday, $event_timezone));
            }
            /* @var string $exdate Aggregated exdates to store in DB */
            $exdate = implode(',', array_unique($exdates));

            // ========================
            // = Latitude & longitude =
            // ========================
            $latitude = null;
            $longitude = null;
            $geo_tag  = $e->getGeo();
            if (is_array($geo_tag)) {
                if (
                    isset($geo_tag['latitude']) &&
                    isset($geo_tag['longitude'])
                ) {
                    $latitude  = (float)$geo_tag['latitude'];
                    $longitude = (float)$geo_tag['longitude'];
                }
            } elseif (! empty($geo_tag) && str_contains((string)$geo_tag, ';')) {
                [$latitude, $longitude] = explode(';', (string)$geo_tag, 2);
                $latitude  = (float)$latitude;
                $longitude = (float)$longitude;
            }
            unset($geo_tag);
            if (null !== $latitude) {
                $data += compact('latitude', 'longitude');
                // Check the input coordinates checkbox, otherwise lat/long data
                // is not present on the edit event page
                $data['show_coordinates'] = 1;
            }

            // ===================
            // = Venue & address =
            // ===================
            $address  = '';
            $venue = '';
            $location = $e->getLocation();
            $matches  = [];
            // This regexp matches a venue / address in the format
            // "venue @ address" or "venue - address".
            preg_match('/\s*(.*\S)\s+[\-@]\s+(.*)\s*/', (string)$location, $matches);
            // if there is no match, it's not a combined venue + address
            if (empty($matches)) {
                // temporary fix for Mac ICS import. Se AIOEC-2187
                // and https://github.com/iCalcreator/iCalcreator/issues/13
                $location = str_replace('\n', "\n", $location);
                // if there is a comma, probably it's an address
                if (! str_contains($location, ',')) {
                    $venue = $location;
                } else {
                    $address = $location;
                }
            } else {
                $venue   = $matches[1] ?? '';
                $address = $matches[2] ?? '';
            }

            // =====================================================
            // = Set show map status based on presence of location =
            // =====================================================
            $event_do_show_map = $do_show_map;
            if (
                1 === $do_show_map &&
                null === $latitude &&
                empty($address)
            ) {
                $event_do_show_map = 0;
            }

            // ==================
            // = Cost & tickets =
            // ==================
            $cost       = $e->getXprop('X-COST');
            $cost       = $cost ? $cost[1] : '';
            $ticket_url = $e->getXprop('X-TICKETS-URL');
            $ticket_url = $ticket_url ? $ticket_url[1] : '';

            // ===============================
            // = Contact name, phone, e-mail =
            // ===============================
            // Organizer
            $organizerParam = $e->getOrganizer(true);
            $organizer_name = null;
            $organizer_email = null;
            if ($organizerParam) {
                $organizer_name = $organizerParam->getParams('CN');
            }
            $organizer = (string) $e->getOrganizer();
            if (
                str_starts_with($organizer, 'MAILTO:') &&
                ! str_contains($organizer, '@')
            ) {
                $organizer = substr($organizer, 7);
            }
            $contact  = $e->getContact();
            $elements = explode(';', (string)$contact, 4);
            foreach ($elements as $el) {
                $el = trim($el);

                if (str_contains($el, '@')) {
                    // Detected e-mail address.
                    $data['contact_email'] = $el;
                } elseif (str_contains($el, '://')) {
                    // Detected URL.
                    $data['contact_url'] = $el;
                } elseif (preg_match('/\d/', $el) && mb_strlen($el) <= (Event::column_length('contact_phone') ?? 32)) {
                    // Detected phone number. A longer part with digits is text ("Jane Smith, Tel: ..."), kept as name.
                    $data['contact_phone'] = $el;
                } else {
                    // Default to name.
                    $data['contact_name'] = $el;
                }
            }
            if (empty($data['contact_name'])) {
                // No contact name: the organizer's name (CN), else its address.
                if ($organizer_name) {
                    $data['contact_name'] = $organizer_name;
                } elseif ($organizer) {
                    $data['contact_name'] = preg_replace('/^mailto:/i', '', $organizer);
                }
            }

            // Store yet-unsaved values to the $data array.
            $data += [
                'recurrence_rules' => $rrule,
                'exception_rules'  => $exrule,
                'recurrence_dates' => $rdate,
                'exception_dates'  => $exdate,
                'venue'            => $venue,
                'address'          => $address,
                'cost'             => $cost,
                'hide_cost'        => (bool) $feed->hide_cost,
                'ticket_url'       => $ticket_url,
                'show_map'         => $event_do_show_map,
                'ical_feed_url'    => $feed->feed_url,
                'ical_source_url'  => $e->getUrl() ?: null,
                'ical_organizer'   => $organizer,
                'ical_contact'     => $contact,
                'ical_uid'         => $this->getIcalUid($e, $allday),
                'categories'       => array_keys($imported_cat[EventTaxonomy::CATEGORIES]),
                'tags'             => array_keys($imported_tags[EventTaxonomy::TAGS]),
                'feed'             => $feed,
                'post'             => [
                    'post_status'    => $feed->import_post_status,
                    'comment_status' => $comment_status,
                    'post_type'      => OSEC_POST_TYPE,
                    'post_author'    => 1,
                    // Feed content is untrusted, whoever runs the import: without this, a feed
                    // could store script in title or description, which the calendar prints as
                    // HTML. SUMMARY is plain text (RFC 5545); DESCRIPTION often carries HTML, so
                    // it gets what WordPress allows authors without unfiltered_html.
                    'post_title'     => wp_strip_all_tags((string)$e->getSummary()),
                    'post_parent'    => null,
                    'post_content'   => wp_kses_post(
                        stripslashes(
                            str_replace(
                                '\n',
                                "\n",
                                (string)$e->getDescription()
                            )
                        )
                    ),
                ],
            ];

            $data = $this->sanitize_feed_fields($data);

            /**
             * Alter FeedsData before processing.
             *
             * @since 1.0
             *
             * @param  array  $data  Preprocessed Feeds data.
             * @param  CalendarComponent  $e
             * @param  ImportExportParserInterface  $feed
             */
            $data  = apply_filters('osec_ics_import_pre_init_event', $data, $e, $feed);
            $event = new Event($this->app, $data);

            // Instant Event
            $is_instant = $e->getXprop('X-INSTANT-EVENT');
            if ($is_instant) {
                $event->set_no_end_time();
            }

            $recurrence = $event->get('recurrence_rules');
            $search     = EventSearch::factory($this->app);
            // first let's check by UID
            $matching_event_id = $search->get_matching_event_by_uid_and_url(
                $event->get('ical_uid'),
                $event->get('ical_feed_url')
            );
            // If no result, perform the feed based check.
            if (null === $matching_event_id) {
                $matching_event_id = $search->get_matching_event_id(
                    $event->get('ical_uid'),
                    $event->get('ical_feed_url'),
                    $event->get('start'),
                    ! empty($recurrence)
                );
            }
            if (null === $matching_event_id) {
                // =================================================
                // = Event was not found, so store it and the post =
                // =================================================
                $event->save();
                ++$output['count'];
            } else {
                // ======================================================
                // = Event was found, let's store the new event details =
                // ======================================================

                // Update the post
                $post = get_post($matching_event_id);

                if (null !== $post) {
                    $post->post_title   = $event->get('post')->post_title;
                    $post->post_content = $event->get('post')->post_content;
                    wp_update_post($post);

                    // Update the event
                    $event->set('post_id', $matching_event_id);
                    $event->set('post', $post);
                    $event->save(true);
                    ++$output['count'];
                }
            }
            if ($event->get('post_id')) {
                // A term aliased into the other taxonomy lands in the other list.
                $feed_terms = $imported_cat;
                foreach ($imported_tags as $taxonomy => $ids) {
                    $feed_terms[$taxonomy] = ($feed_terms[$taxonomy] ?? []) + $ids;
                }
                EventFeedTerms::factory($this->app)->sync((int) $event->get('post_id'), $feed_terms);
            }
            /**
             * Do something after IMPORTED event is saved
             *
             * The categories and tags of the feed are assigned by then. Terms
             * assigned here count as assigned by hand: later imports keep them.
             *
             * @since 1.0
             *
             * @param  Event  $event
             * @param $feed
             */
            do_action('osec_ics_import_event_saved', $event, $feed);

            unset($output['events_to_delete'][$event->get('post_id')]);

            /**
             * If REOCURRENCE-ID contains a date,
             * it must be included in parent event exclude list.
             */
            $recurrence_id = $e->getRecurrenceid();
            $this->add_parent_child_relations(
                $e->getUid(),
                (int)$event->get('post_id'),
                $recurrence_id instanceof DateTime ? $recurrence_id : null,
                $allday
            );

            // End event processing.
        }

        remove_action('osec_recurrence_truncated', $on_truncated);
        remove_action('osec_recurrence_rule_invalid', $on_invalid);
        remove_action('osec_event_value_too_long', $on_too_long);
        if ($uid_too_long > 0) {
            $output['messages'][] = sprintf(
                /* translators: 1: number of events, 2: maximum length. */
                _n(
                    '%1$s event was not imported: its UID is longer than %2$s characters.',
                    '%1$s events were not imported: their UIDs are longer than %2$s characters.',
                    $uid_too_long,
                    'open-source-event-calendar'
                ),
                number_format_i18n($uid_too_long),
                number_format_i18n($uid_length)
            );
        }
        if ($no_start > 0) {
            $output['messages'][] = sprintf(
                /* translators: %s: number of events. */
                _n(
                    '%s event was not imported: it has no start date (DTSTART).',
                    '%s events were not imported: they have no start date (DTSTART).',
                    $no_start,
                    'open-source-event-calendar'
                ),
                number_format_i18n($no_start)
            );
        }
        if ($too_long > 0) {
            $output['messages'][] = sprintf(
                /* translators: %s: number of values. */
                _n(
                    '%s value was too long for the calendar and was shortened or left out.',
                    '%s values were too long for the calendar and were shortened or left out.',
                    $too_long,
                    'open-source-event-calendar'
                ),
                number_format_i18n($too_long)
            );
        }
        if ($invalid > 0) {
            $output['messages'][] = sprintf(
                /* translators: %s: number of events. */
                _n(
                    'The repeat rule of %s event is not valid and was ignored.',
                    'The repeat rules of %s events are not valid and were ignored.',
                    $invalid,
                    'open-source-event-calendar'
                ),
                number_format_i18n($invalid)
            );
        }
        if ($truncated > 0) {
            $output['messages'][] = sprintf(
                /* translators: 1: number of events, 2: number of instances. */
                _n(
                    '%1$s event repeats more often than the calendar stores, only %2$s occurrences were created.',
                    '%1$s events repeat more often than the calendar stores, only %2$s occurrences each were
                    created.',
                    $truncated,
                    'open-source-event-calendar'
                ),
                number_format_i18n($truncated),
                number_format_i18n(OSEC_REOCCURRENCE_MAX_INSTANCES)
            );
        }

        // Update parent/child relations.
        $this->process_parent_child_relations();
        return $output;
    }

    /**
     * Removes the leading slash libical/Evolution put in front of time zone names ("/Europe/Stockholm").
     *
     * iCalcreator creates a DateTimeZone for every TZID while parsing. Only PHP built with the system tzdata
     * (Debian, Ubuntu) accepts the slash; others reject the whole feed. Only names that are IANA zones without
     * the slash are changed, in the TZID property and in TZID parameters. A feed without such a name is
     * returned unchanged.
     *
     * @param  string  $source  The feed's calendar text.
     *
     * @return string The calendar text, unfolded if a name was changed.
     */
    protected function strip_tzid_leading_slash(string $source): string
    {
        $unfolded = preg_replace('/\r?\n[ \t]/', '', $source);
        if (! is_string($unfolded) || ! preg_match('/TZID[:=]"?\//i', $unfolded)) {
            return $source;
        }
        $zones    = array_flip(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC));
        $replaced = 0;
        $result   = preg_replace_callback(
            // The TZID property, or a TZID parameter before the property value (no ':' in front of it).
            '/^(TZID:|[^:\r\n]*;TZID=)("?)\/+([^";:,\r\n]+)/im',
            function ($found) use ($zones, &$replaced) {
                if (! isset($zones[$found[3]])) {
                    return $found[0];
                }
                ++$replaced;

                return $found[1] . $found[2] . $found[3];
            },
            $unfolded
        );

        return ($replaced && is_string($result)) ? $result : $source;
    }

    /**
     * Feed values are untrusted: plain text, addresses keep their line breaks, URLs lose unsafe schemes.
     *
     * The calendar's frontend rendering (twig.js) prints them without escaping.
     */
    protected function sanitize_feed_fields(array $data): array
    {
        $text = ['venue', 'contact_name', 'contact_phone', 'contact_email', 'cost', 'ical_organizer', 'ical_contact'];
        foreach ($text as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = sanitize_text_field($data[$field]);
            }
        }
        if (isset($data['address']) && is_string($data['address'])) {
            $data['address'] = sanitize_textarea_field($data['address']);
        }
        foreach (['contact_url', 'ticket_url', 'ical_source_url'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = esc_url_raw($data[$field]);
            }
        }

        return $data;
    }

    /**
     * Writes a recurrence rule into the exported event, if iCalcreator takes it.
     *
     * A rule the generator already refused is still stored on the event, so the
     * export is the second place it surfaces. Exporting the event without the
     * rule keeps the feed readable, and matches the calendar, which shows the
     * event as a single occurrence for the same reason.
     *
     * @param  Vevent  $component  Event being exported.
     * @param  string  $property  'RRULE' or 'EXRULE'.
     * @param  array  $rule  Rule parts.
     * @param  Event  $event  Event being exported.
     * @param  array  $params  Property parameters; VALUE=DATE makes UNTIL a date (all-day series).
     *
     * @return void
     */
    protected function export_recurrence_rule(
        Vevent $component,
        string $property,
        array $rule,
        Event $event,
        array $params = []
    ): void {
        try {
            if ('EXRULE' === $property) {
                $component->setExrule($this->sanitizeValue($rule), $params);

                return;
            }
            $component->setRrule($this->sanitizeValue($rule), $params);
        } catch (\InvalidArgumentException $exception) {
            /**
             * Fired when a stored recurrence rule cannot be exported.
             *
             * @since 1.1.15
             *
             * @param  string  $rrule  Rule that was left out.
             * @param  string  $message  Why iCalcreator rejected it.
             * @param  Event  $event  Event being exported.
             */
            do_action(
                'osec_recurrence_rule_not_exportable',
                $property . ':' . wp_json_encode($rule),
                $exception->getMessage(),
                $event
            );
        }
    }

    /**
     * Writes the event's permalink as URL, or leaves it out if iCalcreator refuses it.
     *
     * The permalink can hold non-ASCII characters, as the translated rewrite slug is used as typed ("/événement/").
     * iCalcreator accepts only URIs, so these are percent-encoded first. A URL it still refuses (a non-ASCII host)
     * would end the whole feed; it is left out and reported instead.
     *
     * @param  Vevent  $component  Component to write to.
     * @param  Event  $event  Event being exported.
     *
     * @return void
     */
    protected function export_event_url(Vevent $component, Event $event): void
    {
        $url = (string)get_permalink($event->get('post_id'));
        if ('' === $url) {
            return;
        }
        try {
            $component->setUrl($this->to_uri($url));
        } catch (\InvalidArgumentException $exception) {
            /**
             * Fired when an event's URL cannot be written to the iCalendar export.
             *
             * The event is exported without its URL.
             *
             * @since 1.2.2
             *
             * @param  string  $url  Permalink that was left out.
             * @param  string  $message  Why iCalcreator rejected it.
             * @param  Event  $event  Event being exported.
             */
            do_action('osec_event_url_not_exportable', $url, $exception->getMessage(), $event);
        }
    }

    /**
     * Removes the tags of an HTML description and keeps its line breaks, for the plain-text DESCRIPTION.
     *
     * `<br>` becomes a newline; the end of a paragraph, heading, div, blockquote, list, table or pre a blank line;
     * the end of a list item or table row a newline. Newlines in the HTML source are whitespace, except inside
     * <pre>. Never more than one blank line. Entities are left encoded: the caller decodes
     * them after the tags are gone, so text written as "&lt;b&gt;" is not taken for a tag.
     *
     * @param  string  $html  Filtered content (and excerpt).
     *
     * @return string Text with line breaks.
     */
    protected function html_to_text(string $html): string
    {
        // A newline in HTML source is whitespace (wpautop adds them between list items); <pre> keeps its own.
        $html = preg_replace_callback(
            '#<pre\b.*?</pre>#is',
            fn($pre) => str_replace("\n", '<br>', $pre[0]),
            $html
        );
        $html = preg_replace('/\s*\n\s*/', ' ', $html);
        $html = preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = preg_replace('#</(p|h[1-6]|div|blockquote|ul|ol|table|pre)\s*>#i', "\n\n", $html);
        $html = preg_replace('#</(li|tr)\s*>#i', "\n", $html);
        $text = wp_strip_all_tags($html);
        $text = preg_replace("/[ \t]*\n[ \t]*/", "\n", $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * Percent-encodes the non-ASCII characters of a URL (IRI to URI), as iCalendar URI values must be ASCII.
     *
     * @param  string  $url  URL as WordPress returns it, e.g. "https://example.org/événement/".
     *
     * @return string The URI ("https://example.org/%C3%A9v%C3%A9nement/"), or the URL unchanged if it cannot be
     *                parsed.
     */
    protected function to_uri(string $url): string
    {
        // Iri gives false (not null) for a value it cannot parse: keep the URL then, iCalcreator judges it.
        $uri = (new Iri($url))->uri;

        return is_string($uri) && '' !== $uri ? $uri : $url;
    }

    /**
     * Empties the in-memory object cache during a long import.
     *
     * Saving an event caches its post and five term queries, which nothing
     * evicts within one request: about 70 MB per 10,000 events. Only a cache
     * declaring a runtime-only flush is flushed, which is WordPress' own cache
     * and drop-ins that implement it; a persistent cache is never wiped.
     */
    protected function release_runtime_cache(): void
    {
        if (wp_cache_supports('flush_runtime')) {
            wp_cache_flush_runtime();
        }
    }

    /**
     * Remembers an imported event for process_parent_child_relations().
     *
     * @param  string  $uid  UID shared by a series and its overrides.
     * @param  int  $post_id  Post ID of the imported event.
     * @param  DateTime|null  $recurrence_id  RECURRENCE-ID, null for the series itself.
     * @param  bool  $allday  All-day dates are kept as written, times as an instant.
     */
    protected function add_parent_child_relations(
        string $uid,
        int $post_id,
        ?DateTime $recurrence_id,
        bool $allday
    ): void {
        if (null !== $recurrence_id) {
            $recurrence_id = $allday ? $recurrence_id->format('Ymd') : (int)$recurrence_id->format('U');
        }
        $this->override_exclussions[$uid][] = [
            'post_id'       => $post_id,
            'recurrence_id' => $recurrence_id,
        ];
    }

    /**
     * Excludes each override's occurrence from its series and links it as a child.
     *
     * Runs once the whole calendar is imported, so an override may come before
     * or after its series in the feed.
     */
    protected function process_parent_child_relations(): void
    {
        foreach ($this->override_exclussions as $items) {
            if (count($items) < 2) {
                continue;
            }
            $parent_id = null;
            $children  = [];
            foreach ($items as $item) {
                if (null !== $item['recurrence_id']) {
                    $children[] = $item;
                    continue;
                }
                if (null !== $parent_id) {
                    throw new Exception(esc_html('There must be only one parent.'));
                }
                $parent_id = $item['post_id'];
            }
            if (null === $parent_id || ! $children) {
                continue;
            }

            $parent   = new Event($this->app, $parent_id);
            $timezone = Timezones::factory($this->app)->get_name($parent->get('start')->get_timezone()) ?: 'UTC';
            $dates    = array_filter(explode(',', (string)$parent->get('exception_dates')));
            foreach ($children as $child) {
                // Stored as Ymd\THis\Z like every other exclusion; an all-day RECURRENCE-ID keeps its date.
                $dates[] = is_int($child['recurrence_id'])
                    ? $this->exclusion_date($child['recurrence_id'], $timezone)
                    : $child['recurrence_id'] . 'T000000Z';
                wp_update_post(
                    [
                        'ID'          => $child['post_id'],
                        'post_parent' => $parent_id,
                    ]
                );
            }
            $parent->set('exception_dates', implode(',', array_unique($dates)));
            $parent->save(true);
        }
    }

    /**
     * The dates of an RDATE or EXDATE property the way the instance generator reads them.
     *
     * A date (VALUE=DATE) and a floating time (no TZID, no Z) are wall clock
     * values and keep their date. Anything else is a point in time and becomes
     * the date it falls on in the series' timezone. A PERIOD counts by its start.
     *
     * @param  Pc  $pc  The property, with its parameters.
     * @param  bool  $allday  Whether the series is an all-day event.
     * @param  string  $timezone  Timezone of the series.
     *
     * @return string[] Dates as Ymd\THis\Z, see exclusion_date().
     */
    protected function recurrence_dates(Pc $pc, bool $allday, string $timezone): array
    {
        $wall_clock = $allday || $pc->hasParamValue(IcalInterface::DATE) || $pc->hasParamIsLocalTime();
        $dates      = [];
        foreach ((array)$pc->getValue() as $value) {
            if (is_array($value)) {
                $value = reset($value);
            }
            if (! $value instanceof \DateTimeInterface) {
                continue;
            }
            $dates[] = $wall_clock
                ? $value->format('Ymd') . 'T000000Z'
                : $this->exclusion_date((int)$value->format('U'), $timezone);
        }

        return $dates;
    }

    /**
     * An exclusion date the way the instance generator reads it.
     *
     * EventInstance::process_rrule_datelist() only reads the date part and applies
     * the series' own start time, so the date must be the one in the series'
     * timezone. Taken in UTC it names the wrong day, or none, whenever the local
     * start falls on another UTC date: after midnight east of UTC, in the evening
     * west of it. The time part is ignored, as in EventParent::add_exception_date().
     *
     * @param  int  $timestamp  Occurrence to exclude.
     * @param  string  $timezone  Timezone of the series.
     *
     * @return string Date as Ymd\THis\Z.
     */
    protected function exclusion_date(int $timestamp, string $timezone): string
    {
        // Separate setTimezone(): the constructor ignores a timezone for '@' strings.
        $date = new DateTime('@' . $timestamp);
        $date->setTimezone(new DateTimeZone($timezone));

        return $date->format('Ymd') . 'T000000Z';
    }

    /**
     * Process date fields
     *
     * For cases where a "VEVENT" calendar component
     * specifies a "DTSTART" property with a DATE value type but none
     * of "DTEND" nor "DURATION" property, the event duration is taken to
     * be one day.  For cases where a "VEVENT" calendar component
     * specifies a "DTSTART" property with a DATE-TIME value type but no
     * "DTEND" property, the event ends on the same calendar date and
     * time of day specified by the "DTSTART" property.
     *
     * @param \Kigkonsult\Icalcreator\Vevent $e The Event
     * @param string $local_timezone Local (WordPress) timezone.
     * @param ?string $override_timezone Ui Setting to override import with local TZ.
     *
     * @return array
     */
    public function process_event_date_fields(
        Vevent $e,
        string $local_timezone, // = Default TZ
        bool $override_UTC_TZ,
        ?string $x_wr_timezone = null,
        ?string $override_timezone = null
    ): array {
        // For reference only.
        $UID = $e->getUid();

        /* @var array $start_raw See \Kigkonsult\Icalcreator\Pc->getAsArray() to understand. */
        $start_raw = $e->getDtstart(true)->getAsArray();

        /* @var DateTime $start_value Start date and time or date. */
        $start_value = $start_raw['value'];
        $start_value_params = $start_raw['params'];
        unset($start_raw);

        /**
         * @var bool $is_date_only : There is no time set in DTStart.
         *
         *  The default value type is DATE-TIME. The time value
         *  MUST be one of the forms defined for the DATE-TIME value type.
         * The value type can be set to a DATE value type.
         * e.g VALUE=DATE:19960401.
         * In case of DATE values (VALUE=DATE)
         *  - No VTIMEZONE is needed (full day in local TZ).
         *  - Local timezone applies.
         * @see https://datatracker.ietf.org/doc/html/rfc5545#section-3.8.2.4
         */
        $is_date_only = isset($start_value_params['VALUE'])
                      && $start_value_params['VALUE'] === 'DATE'
                      && $this->isTimeless($start_value);

        /**
         * @var bool $is_local_time Floating local time events.
         *
         * The local time form is simply a time value that does not contain
         * the UTC designator nor does it reference a time zone.
         *
         * Time values of this type are said to be "floating" and are not
         * bound to any time zone in particular.  They are used to represent
         * the same hour, minute, and second value regardless of which time
         * zone is currently being observed.  For example, an event can be
         * defined that indicates that an individual will be busy from 11:00
         * AM to 1:00 PM every day, no matter which time zone the person is
         * in.
         * In these cases, a local time can be specified.  The recipient
         * of an iCalendar object with a property value consisting of a local
         * time, without any relative time zone information, SHOULD interpret
         * the value as being fixed to whatever time zone the "ATTENDEE" is
         * in at any given moment.  This means that two "Attendees", may
         * participate in the same event at different UTC times; floating
         * time SHOULD only be used where that is reasonable behavior.
         *
         * In most cases, a fixed time is desired. To properly communicate a
         * fixed time in a property value, either UTC time or local time with
         * time zone reference MUST be specified.
         *
         * The use of local time in a TIME value without the "TZID" property
         * parameter is to be interpreted as floating time, regardless of the
         * existence of "VTIMEZONE" calendar components in the iCalendar
         * object.
         *
         * - No TZID
         * - No UTC time
         */
        $is_local_time = isset($start_value_params['ISLOCALTIME'])
                            && $start_value_params['ISLOCALTIME'] === true;

        /**
         * @var ?string $event_timezone Event DateTime timezone if applicable and valid
         *
         *  - it is not needed explicitly as it is included in the DateTime value.
         *  - if it's not recognizes it might be an issue.
         */
        $event_timezone = $start_value_params['TZID'] ?? null;
        // Microsoft Exchange/Outlook write Windows names ("Pacific Standard Time"); iCalcreator has already
        // given the value the matching IANA zone, which is what counts.
        if (
            !is_null($event_timezone)
            && !$this->isRecognizedTz($event_timezone)
            && !$this->isRecognizedTz($start_value->getTimezone())
        ) {
            throw new TimezoneException(
                esc_html(
                    'Invalid event timezone: ' . $event_timezone
                )
            );
        }

        $duration_end = null;
        if ($e->getDuration(false, true) instanceof DateTime) {
            $duration_end = $e->getDuration(false, true);
        }

        /**
         * @var ?DateTime $end_value End date and time or date.
         */
        $end_value = $e->getDtend() ?? 0 ?: null;
        if (empty($end_value)) {
            // #1 if duration is present, assign it to end time
            $end_value = $duration_end;
            if (empty($end_value)) {
                // #2 set end date to start time.
                $end_value = clone $start_value;
                if ($is_date_only) {
                    // #3 if only DATE value is set for start, set duration to 1 day.
                    $end_value->modify('+1 day');
                }
            }
        }

        /**
         * @var bool $is_instant Defined by providing only a DTSTART
         *   (Start Date/Time) with a DATE-TIME value type, while entirely
         *   omitting both the DTEND (End Date/Time) and DURATION properties.
         *   By spec, if DTEND is missing, it implicitly occurs at the
         *   identical date and time as DTSTART.
         */
        $is_instant = (!empty($end_value) && $start_value->format('U') === $end_value->format('U'))
                    || empty($end_value);
        /**
         * @var bool $allday If Event spans full day.
         */
        $allday = $is_date_only
                  || (
                      self::isTimeless($start_value)
                      && self::isTimeless($end_value)
                  );
        // Check the proprietary MS all-day field.
        $ms_allday = $e->getXprop('X-MICROSOFT-CDO-ALLDAYEVENT');
        if (! empty($ms_allday) && $ms_allday[1] === 'TRUE') {
            $allday = true;
        }

        // Apply timezone if necessary.
        $dates = [
            'start' => $start_value,
            'end' => $end_value,
        ];
        foreach ($dates as $key => $date) {
            /**
             * @var bool $is_utc If Event time us set in UTC DATE-TIME values.
             *
             * No VTIMEZONE is needed because UTC is globally defined.
             * Consumers convert from UTC into local display time themselves.
             */
            // By name, not by offset: Europe/London, Lisbon, Dublin are at offset 0 in winter but are no UTC.
            $is_utc = $date->getTimezone() && in_array(
                strtoupper($date->getTimezone()->getName()),
                ['UTC', 'Z', 'GMT', 'ETC/UTC', 'ETC/GMT', '+00:00'],
                true
            );

            if ($is_utc) {
                $applied_timezone = 'UTC';

                if ($is_local_time || $is_date_only) {
                    $applied_timezone = $x_wr_timezone ?? $local_timezone;
                }

                // Final TZ
                $timezone = new DateTimeZone($override_UTC_TZ ? $override_timezone : $applied_timezone);

                // Floating time and Allday Events use local time.
                if ($is_local_time || $is_date_only) {
                    $date = new DateTime($date->format('Y-m-d H:i:s'), $timezone);
                }

                $date = $date->setTimezone($timezone);

                // Reset to TZ relative date start.
                if ($is_date_only) {
                    $date->setTime(0, 0, 0);
                }

                $DT = new DT($date, $timezone->getName());
            } else {
                $DT = new DT($date, $date->getTimezone()->getName());
            }
            $dates[$key] = $DT;
        }

        $date_fields = array_merge(
            $dates, // start, end,
            [
                'uid' => $UID, // Used for phpunit testing.
                'allday' => $allday,
                'instant_event' => $is_instant,
            ]
        );

        // Add info at if run by phpunit.
        if (isset($_SERVER['SCRIPT_FILENAME'])
            && sanitize_text_field(wp_unslash($_SERVER['SCRIPT_FILENAME'])) === './vendor/bin/phpunit'
        ) {
            $date_fields = array_merge(
                $date_fields, // start, end, allday, instant_event
                [
                    'uid' => $UID,
                    'startval_localized' => $date_fields['start']->format('Y-m-d H:i:s', $local_timezone),
                    'startval_UTC'       => $date_fields['start']->format('U'),
                    'startval_TZ'        => $date_fields['start']->get_timezone(),
                    'start_is_local_timezone'  => $date_fields['start']->get_timezone() === $local_timezone,
                    'endval_localized'   => $date_fields['end']->format('Y-m-d H:i:s', $local_timezone),
                    'endval_UTC'         => $date_fields['end']->format('U'),
                    'endval_TZ'          => $date_fields['end']->get_timezone(),
                    // phpcs:disable Squiz.PHP.CommentedOutCode.Found
                    //  'source' => explode("\r\n", $e->createComponent()),
                    //  'params' => [
                    //      'is_date_only' => $is_date_only,
                    //      'is_local_time' => $is_local_time,
                    //      'allday' => $allday,
                    //      'instant_event' => $is_instant,
                    //      'ics_timezone' => $event_timezone,
                    //],
                    // phpcs:enable Squiz.PHP.CommentedOutCode.Found
                ]
            );
        }
        return $date_fields;
    }

    public function isRecognizedTz(mixed $tz): bool
    {
        if (!$tz) {
            return false;
        }
        if ($tz instanceof DateTimeZone) {
            $tz = $tz->getName();
        }
        try {
            $tztest = timezone_open($tz);
        } catch (\Exception) {
            // Catching \DateInvalidTimeZoneException available in PHP 8.3.
            return false;
        }
        if (! $tztest) {
            return false;
        }
        preg_match('/GMT[+|-][0-9]{4}.*/', $tz);
        return false !== Timezones::factory($this->app)->get_name($tz);
    }

    /**
     * Takes a comma-separated list of tags or categories.
     * If they exist, reuses
     * the existing ones. If not, creates them.
     *
     * The $imported_terms array uses keys to store values rather than values to
     * speed up lookups (using isset() insted of in_[]).
     *
     * @param  string  $terms
     * @param  bool  $is_tag
     * @param  bool  $use_name
     *
     * @return array
     */
    public function add_categories_and_tags(
        $terms,
        array $imported_terms,
        $is_tag,
        $use_name
    ) {
        $taxonomy       = $is_tag ? 'osec_events_tags' : 'osec_events_categories';
        $categories     = explode(',', $terms);
        $event_taxonomy = EventTaxonomy::factory($this->app);

        foreach ($categories as $cat_name) {
            $cat_name = trim($cat_name);
            if (empty($cat_name)) {
                continue;
            }
            $term = $event_taxonomy->initiate_term($cat_name, $taxonomy, ! $use_name);
            if (false !== $term) {
                if (! isset($imported_terms[$term['taxonomy']])) {
                    $imported_terms[$term['taxonomy']] = [];
                }
                $imported_terms[$term['taxonomy']][$term['term_id']] = true;
            }
        }

        return $imported_terms;
    }

    /**
     * Check if date-time specification has no (empty) time component.
     *
     * @param  DateTime  $datetime  Datetime array returned by iCalcreator.
     *
     * @return bool Timelessness.
     */
    public static function isTimeless(DateTime $datetime)
    {
        return $datetime->format('His') === '000000';
    }

    /**
     * Parse importable feed timezone to sensible value.
     *
     * @param  string  $def_timezone  Timezone value from feed.
     *
     * @return string Valid timezone name to use.
     */
    protected function getTimezone($def_timezone): string
    {
        $parser   = Timezones::factory($this->app);
        $timezone = $parser->get_name($def_timezone);
        if (false === $timezone) {
            return 'sys.default';
        }

        return $timezone;
    }

    /**
     * Returns modified ical uid for google recurring edited events.
     *
     * For a recurring event series, the UID alone refers to the whole
     * recurrence set. RECURRENCE-ID narrows that reference down to a
     * single instance.
     *
     * @see https://icalendar.org/iCalendar-RFC-5545/3-8-4-4-recurrence-id.html
     *
     * @param  vevent  $e  Vevent object.
     *
     * @return string ICAL uid.
     */
    protected function getIcalUid($e, $is_allday): string
    {
        $ical_uid      = $e->getUid();
        $recurrence_id = $e->getRecurrenceid();
        if ($recurrence_id instanceof \DateTime) {
            if ($is_allday) {
                $ical_uid = $recurrence_id->format('Ymd') . '-' . $ical_uid;
            } else {
                $ical_uid = $recurrence_id->format('Ymd\THms\Z') . '-' . $ical_uid;
            }
        }
        return $ical_uid;
    }

    public function export(array $arguments, array $params = []): string
    {
        $c = new Vcalendar();
        $c->setCalscale('GREGORIAN')
          ->setMethod('PUBLISH')
          ->setXprop('X-FROM-URL', home_url());

        // if no post id are specified do not export those properties
        // as they would create a new calendar in outlook.
        // a user reported this in AIOEC-982 and said this would fix it
        if (true === $arguments['do_not_export_as_calendar']) {
            // Stored HTML-encoded (esc_html() on save); iCalendar text is plain.
            $c->setXprop('X-WR-CALNAME', PlainText::decode(get_bloginfo('name')));
            $c->setXprop('X-WR-CALDESC', PlainText::decode(get_bloginfo('description')));
        }

        // The site's timezone is only a display hint for the whole calendar; each event carries its own TZID.
        $tz = Timezones::factory($this->app)->get_default_timezone();
        if ($tz) {
            $c->setXprop('X-WR-TIMEZONE', $tz);
        }
        $this->export_timezones = [];

        $this->taxonomyAdapter = TaxonomyAdapter::factory($this->app);
        $post_ids              = [];
        foreach ($arguments['events'] as $event) {
            $post_ids[] = $event->get('post_id');
        }
        $this->taxonomyAdapter->prepare_meta_for_ics($post_ids);
        foreach ($arguments['events'] as $event) {
            $c = $this->insertEventInCalendar(
                $event,
                $c,
                true,
                $params
            );
        }
        $this->add_vtimezones($c);

        // VALUE=DATE only made iCalcreator write an all-day UNTIL as a date; RRULE and EXRULE take no VALUE parameter.
        // A property name always starts a line, folding never splits it.
        $ics = ltrim((string)$c->createCalendar());

        return preg_replace('/^(RRULE|EXRULE);VALUE=DATE:/m', '$1:', $ics) ?? $ics;
    }

    /**
     * Adds one VTIMEZONE per timezone the exported events use.
     *
     * Called after the events are added: iCalcreator takes the range of the daylight saving transitions it writes
     * from the events' DTSTARTs, so each VTIMEZONE covers the events' own dates. UTC needs none (written as "Z").
     *
     * @param  Vcalendar  $calendar  Calendar holding the exported events.
     *
     * @return void
     */
    protected function add_vtimezones(Vcalendar $calendar): void
    {
        foreach (array_keys($this->export_timezones) as $timezone) {
            if ('UTC' === $timezone) {
                continue;
            }
            VtimezonePopulateFactory::processSingleTimezone($calendar, $timezone, ['X-LIC-LOCATION' => $timezone]);
        }
    }

    /**
     * The timezone an event is exported in: its own, or the site's if it has no valid named one.
     *
     * Dates are written as wall clock time in this zone with its TZID, so subscribers see the real moment and a
     * repeating event follows the same daylight saving rules as on the site.
     *
     * @param  Event  $event  Event being exported.
     *
     * @return string Timezone identifier.
     */
    protected function export_timezone(Event $event): string
    {
        static $identifiers = null;
        $identifiers ??= array_flip(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC));
        // Stored by older versions on PHP with the system tzdata: libical's "/Europe/Stockholm".
        $timezone = ltrim((string)$event->get('timezone_name'), '/');
        if ('UTC' === $timezone || isset($identifiers[$timezone])) {
            return $timezone;
        }

        return Timezones::factory($this->app)->get_default_timezone();
    }

    /**
     * Convert an event from a feed into a new Event object and add it to
     * the calendar.
     *
     * @param  Event  $event  Event object.
     * @param  vcalendar  $calendar  Calendar object.
     * @param  bool  $export  States whether events are created for export.
     * @param  array  $params  Additional parameters for export.
     *
     * @return Vcalendar
     */
    protected function insertEventInCalendar(
        Event $event,
        Vcalendar $calendar,
        $export = false,
        array $params = []
    ) {
        $use_html = isset($params['no_html']) && $params['no_html'] === false;

        // Every date of the event is formatted in its own timezone, whatever timezone the site displays it in.
        $tz = $this->export_timezone($event);
        $this->export_timezones[$tz] = true;
        $e = $calendar->newVevent();

        /* @var string $uid Unique ID */
        $uid = addcslashes((string)$event->get_uid(), "\\;,\n");
        $e->setUid($this->sanitizeValue($uid));
        $this->export_event_url($e, $event);

        // =========================
        // = Summary & description =
        // =========================
        // Calendar apps get the text as written: no curly quotes or dashes from wptexturize().
        $e->setSummary(
            $this->sanitizeValue(
                html_entity_decode(
                    EventContentView::without_texturize(
                        'the_title',
                        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                        fn() => apply_filters('the_title', $event->get('post')->post_title)
                    ),
                    ENT_QUOTES,
                    'UTF-8'
                )
            )
        );

        // Prepend Excerpt if in use.
        $post_excerpt = null;
        if ($this->app->settings->get('feature_use_excerpt')) {
            $post_excerpt = $event->get('post')->post_excerpt;
        }

        $content = apply_filters(
            'osec_the_content',
            EventContentView::factory($this->app)->get_filtered_content($event->get('post'), true, false)
        );
        $content = str_replace(']]>', ']]&gt;', $content);


        // Prepend featured image if available.
        $size       = null;
        $avatar_view = EventAvatarView::factory($this->app);
        $content_image_uri    = $avatar_view->get_image_uri_from_content($content);
        $img_url = $avatar_view->get_post_thumbnail_url($event, $size);

        // if no img is already present - add thumbnail
        $html_image = '';
        if (empty($content_image_uri) && $img_url && $use_html) {
            $html_image = '<img src="' . esc_attr($img_url) . '" width="' . $size[0] . '" height="' . $size[1] . '" />';
        }
        // Set image with ATTACH
        if ($img_url || $content_image_uri) {
            // Use featured image if available or fall back to content image if exists.
            $img_url = $img_url ? $avatar_view->get_post_attachment_url($event, ['full'], $size) : $content_image_uri;
            // An empty value would write an empty ATTACH (or end the feed, if iCalcreator refuses empty values).
            if ('' !== (string)$img_url) {
                $e->setAttach(
                    $this->sanitizeValue($this->to_uri((string)$img_url)),
                );
            }
        }

        // ===============================
        // = DESCRIPTION plain text
        // ===============================
        // The excerpt is plain text with typed line breaks; wpautop() as on the site, so they survive html_to_text().
        $description = $post_excerpt ? wpautop($post_excerpt) . $content : $content;
        $e->setDescription(
            $this->sanitizeValue(
                html_entity_decode(
                    $this->html_to_text(strip_shortcodes($description)),
                    ENT_QUOTES,
                    'UTF-8'
                )
            )
        );

        // ============================
        // = X-ALT-DESC  HTML version of description
        // ============================
        if ($use_html) {
            if (! empty($content) || !empty($post_excerpt)) {
                $post_excerpt = $post_excerpt ? '<p><strong>' . $post_excerpt . '</strong></p>' : '';
                $event_url    = (string)get_permalink($event->get('post_id'));
                $link = '<p><a href="' . esc_url($event_url) . '">' . esc_url($event_url) . '</a></p>';
                $html = '<html ' . get_language_attributes() . '>'
                        . '<body>'
                        . $post_excerpt
                        . $content . $html_image
                        . $link
                        . '</body></html>';
                $html = "<!DOCTYPE html>\n" . wp_kses(
                    $html,
                    [
                        'html' => ['lang' => true],
                        'head' => true,
                        'title' => true,
                        'body' => true,
                        'p' => true,
                        'strong' => true,
                        'em' => true,
                        'a' => [
                            'href' => true,
                            'title' => true,
                        ],
                        'br' => true,
                    ]
                );
                $e->setXprop(
                    'X-ALT-DESC',
                    $this->sanitizeValue($html),
                    ['FMTTYPE' => 'text/html']
                );
                unset($html);
            }
        }

        $revision = (int)current(
            array_keys(
                wp_get_post_revisions($event->get('post_id'))
            )
        );
        $e->setSequence($revision);

        // =====================
        // = Start & end times =
        // =====================
        $dtstart = [];
        $dtend = [];

        if ($event->is_allday()) {
            $dtstart['VALUE'] = 'DATE';
            $dtend['VALUE'] = 'DATE';
            // For exporting all day events, don't set a timezone
            if ($tz && ! $export) {
                $dtstart['TZID'] = $tz;
                $dtend['TZID'] = $tz;
            }

            // For exportin' all day events, only set the date not the time
            if ($export) {
                $e->setDtstart(
                    $this->sanitizeValue(
                        $event->get('start')->format('Ymd', $tz)
                    ),
                    $dtstart
                );
                $e->setDtend(
                    $this->sanitizeValue(
                        $event->get('end')->format('Ymd', $tz)
                    ),
                    $dtend
                );
            } else {
                $e->setDtstart(
                    $this->sanitizeValue(
                        $event->get('start')->format('Ymd\T', $tz)
                    ),
                    $dtstart
                );
                $e->setDtend(
                    $this->sanitizeValue(
                        $event->get('end')->format('Ymd\T', $tz)
                    ),
                    $dtend
                );
            }
        } else {
            if ($tz) {
                $dtstart['TZID'] = $tz;
                $dtend['TZID']   = $tz;
            }
            // This is used later.
            $dtstartstring = $event->get('start')->format('Ymd\THis', $tz);
            $e->setDtstart(
                $this->sanitizeValue($dtstartstring),
                $dtstart
            );

            if (false === (bool)$event->get('instant_event')) {
                $e->setDtend(
                    $this->sanitizeValue(
                        $event->get('end')->format('Ymd\THis', $tz)
                    ),
                    $dtend
                );
            }
        }

        // ========================
        // = Latitude & longitude =
        // ========================
        // As on the event page, which shows them only with the map.
        if (
            $event->get('show_map') && (
                floatval($event->get('latitude')) ||
                floatval($event->get('longitude'))
            )
        ) {
            $e->setGeo($event->get('latitude'), $event->get('longitude'));
        }

        // ===================
        // = Venue & address =
        // ===================
        if ($event->get('venue') || $event->get('address')) {
            $location = [$event->get('venue'), $event->get('address')];
            $location = array_filter($location);
            $location = implode(' @ ', $location);
            $e->setLocation($this->sanitizeValue($location));
        }

        $categories = [];
        $language   = get_bloginfo('language');

        foreach (
            $this->taxonomyAdapter->get_post_categories(
                $event->get('post_id')
            ) as $cat
        ) {
            // Stored HTML-encoded ("Arts &amp; Culture"); iCalendar text is plain.
            $categories[] = PlainText::decode($cat->name);
        }
        $e->setCategories(implode(',', $categories), ['LANGUAGE' => $language]);

        $tags = [];
        foreach (
            $this->taxonomyAdapter->get_post_tags($event->get('post_id')) as $tag
        ) {
            $tags[] = PlainText::decode($tag->name);
        }
        if (! empty($tags)) {
            $e->setXprop(
                'X-TAGS',
                implode(',', $tags),
                ['LANGUAGE' => $language]
            );
        }
        // ==================
        // = Cost & tickets =
        // ==================
        if ($event->get('cost') && ! $event->get('hide_cost')) {
            $e->setXprop(
                'X-COST',
                $this->sanitizeValue($event->get('cost'))
            );
        }
        if ($event->get('ticket_url')) {
            $e->setXprop(
                'X-TICKETS-URL',
                $this->sanitizeValue(
                    $event->get('ticket_url')
                )
            );
        }
        // =================
        // = Instant Event =
        // =================
        if ($event->is_instant()) {
            $e->setXprop(
                'X-INSTANT-EVENT',
                $this->sanitizeValue($event->is_instant())
            );
        }

        // ====================================
        // = Contact name, phone, e-mail, URL =
        // ====================================
        $contact = [
            $event->get('contact_name'),
            $event->get('contact_phone'),
            $event->get('contact_email'),
            $event->get('contact_url'),
        ];
        $contact = array_filter($contact);
        $contact = implode('; ', $contact);
        $e->setContact($this->sanitizeValue($contact));

        // Organizer
        $contact_mail = $event->get('contact_email', null);
        $contact_name = $event->get('contact_name', null);
        if ($contact_mail) {
            if ($contact_name) {
                $e->setOrganizer($contact_mail, ['CN' => $contact_name]);
            } else {
                $e->setOrganizer($contact_mail);
            }
        }

        // ====================
        // = Recurrence rules =
        // ====================
        $rrule      = [];
        $recurrence = $event->get('recurrence_rules');
        $recurrence = $this->filterRule($recurrence);
        if (! empty($recurrence)) {
            foreach (explode(';', $recurrence) as $v) {
                if (! str_contains($v, '=')) {
                    continue;
                }

                [$k, $v] = explode('=', $v);
                $k = strtoupper($k);
                // If $v is a comma-separated list, turn it into array for iCalcreator
                $exploded = match ($k) {
                    'BYSECOND',
                    'BYMINUTE',
                    'BYHOUR',
                    'BYDAY',
                    'BYMONTHDAY',
                    'BYYEARDAY',
                    'BYWEEKNO',
                    'BYMONTH',
                    'BYSETPOS' => explode(
                        ',',
                        $v
                    ),
                    default => $v,
                };
                // iCalcreator requires a more complex array structure for BYDAY...
                if ($k === 'BYDAY') {
                    $v = [];
                    foreach ($exploded as $day) {
                        if (! ctype_alpha($day)) {
                            // e.g: $day == 2WE
                            // https://regex101.com/r/LQnNAr/2
                            $matches = [];
                            preg_match(
                                '/^(?\'nth\'[-+]?[\d]*)(?\'day\'[a-zA-Z]{2})$/m',
                                $day,
                                $matches,
                                PREG_OFFSET_CAPTURE,
                            );
                            $nth = $matches['nth'][0];
                            $day = $matches['day'][0];
                            // @see https://github.com/iCalcreator/iCalcreator/blob/a4d35d7a58c08b816dc8a7778db19f461c1429bd/test/RecurMonthTest.php#L861
                            $v[] = [
                                $nth,
                                'DAY' => $day,
                            ];
                        } else {
                            $v[] = ['DAY' => $day];
                        }
                    }
                } else {
                    $v = $exploded;
                }
                $rrule[$k] = $v;
            }
        }

        // ===================
        // = Exception rules =
        // ===================
        $exceptions = $event->get('exception_rules');
        $exceptions = $this->filterRule($exceptions);
        $exrule     = [];
        if (! empty($exceptions)) {
            foreach (explode(';', $exceptions) as $v) {
                if (! str_contains($v, '=')) {
                    continue;
                }

                [$k, $v] = explode('=', $v);
                $k = strtoupper($k);
                // If $v is a comma-separated list, turn it into array for iCalcreator
                $exploded = match ($k) {
                    'BYSECOND',
                    'BYMINUTE',
                    'BYHOUR',
                    'BYDAY',
                    'BYMONTHDAY',
                    'BYYEARDAY',
                    'BYWEEKNO',
                    'BYMONTH',
                    'BYSETPOS' => explode(
                        ',',
                        $v
                    ),
                    default => $v,
                };
                // iCalcreator requires a more complex array structure for BYDAY...
                if ($k === 'BYDAY') {
                    $v = [];
                    foreach ($exploded as $day) {
                        // Handle intervals
                        if (! ctype_alpha($day)) {
                            $matches = [];
                            preg_match(
                                '/^(?<interval>-?[0-9]){0,1}(?<day>[a-zA-Z]{2})$/',
                                $day,
                                $matches
                            );
                            if (isset($matches['interval']) && is_int($matches['interval'])) {
                                $v['INTERVAL'] = (int) $matches['interval'];
                            }
                            $v[] = ['DAY' => $matches['day']];
                        } else {
                            // No interval.
                            $v[] = ['DAY' => $day];
                        }
                    }
                } else {
                    $v = $exploded;
                }
                $exrule[$k] = $v;
            }
        }

        // add rrule to exported calendar
        // An all-day series needs UNTIL as a date; iCalcreator writes one only with VALUE=DATE (removed in export()).
        $rule_params = $event->is_allday() ? ['VALUE' => 'DATE'] : [];
        if (! empty($rrule) && ! isset($rrule['RDATE'])) {
            $this->export_recurrence_rule($e, 'RRULE', $rrule, $event, $rule_params);
        }
        // add exrule to exported calendar
        if (! empty($exrule) && ! isset($exrule['EXDATE'])) {
            $this->export_recurrence_rule($e, 'EXRULE', $exrule, $event, $rule_params);
        }

        // ===================
        // = Exception dates =
        // ===================
        // Same value type as DTSTART: a date for an all-day series, else the series' start time in its timezone.
        $stored            = (string)$this->filterRule($event->get('recurrence_dates'));
        [$values, $params] = $this->recurrence_date_values($stored, $event, $tz);
        foreach ($values as $value) {
            $e->setRdate([$value], $params);
        }
        $stored            = (string)$this->filterRule($event->get('exception_dates'));
        [$values, $params] = $this->recurrence_date_values($stored, $event, $tz);
        if ($values) {
            $e->setExdate($values, $params);
        }
        return $calendar;
    }

    /**
     * RDATE or EXDATE values of an event and their parameters, from the stored dates.
     *
     * Stored dates carry the date in the series' own timezone; only that date part counts (see
     * exclusion_date()), so a value stored without time (all-day overrides before 1.2.3) reads the same.
     *
     * @param  string  $stored  Comma separated stored dates.
     * @param  Event  $event  The series.
     * @param  string  $tz  Timezone the event is exported in.
     *
     * @return array{0: string[], 1: array} Values and property parameters.
     */
    protected function recurrence_date_values(string $stored, Event $event, string $tz): array
    {
        $dates = [];
        foreach (explode(',', $stored) as $date) {
            if (preg_match('/^\s*(\d{8})/', $date, $match)) {
                $dates[] = $match[1];
            }
        }
        if ($event->is_allday()) {
            return [$dates, ['VALUE' => 'DATE']];
        }
        $time = $event->get('start')->format('\THis', $tz);

        return [
            array_map(fn($date) => $date . $time, $dates),
            [
                'VALUE' => 'DATE-TIME',
                'TZID'  => $tz,
            ],
        ];
    }

    /**
     * sanitizeValue method
     *
     * Convert value, so it be safe to use on ICS feed. Used before passing to
     * iCalcreator methods, for rendering.
     *
     * @param mixed $value Scalar or Array of Scalars to be sanitized.
     *
     * @return string|array Safe value with coresponding type.
     */
    protected function sanitizeValue(mixed $value): string|array
    {
        if (is_array($value)) {
            array_walk(
                $value,
                function (&$value) {
                    $value = $this->sanitizeValue($value);
                }
            );
            return $value;
        }
        if (! is_scalar($value)) {
            throw new InvalidArgumentException();
        }
        $safe_eol = "\n";
        $value    = strtr(
            trim($value),
            [
                "\r\n" => $safe_eol,
                "\r"   => $safe_eol,
                "\n"   => $safe_eol,
            ]
        );
        $value    = addcslashes($value, '\\');

        return $value;
    }

    /*
     *  Check if the timezone is a recognized TZ in PHP
     *    TZ may be perfectly valid, but it may not be an accepted
     *    value in the PHP version the plugin is running on.
    */

    /**
     * Filter recurrence / exclusion rule or dates. Avoid throwing exception for
     * old, malformed values.
     *
     * @param  string  $rule  Rule or dates value.
     *
     * @return string Fixed rule or dates value.
     * @throws BootstrapException
     */
    protected function filterRule($rule)
    {
        if (null === $this->ruleFilter) {
            $this->ruleFilter = RepeatRuleToText::factory($this->app);
        }

        return $this->ruleFilter->filter_rule($rule);
    }
}
