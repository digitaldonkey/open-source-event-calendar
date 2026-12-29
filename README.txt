=== Open Source Event Calendar ===

Tags: iCal, ics, ical importer, events calendar, open-source-event-calendar
Requires PHP: 8.2
Requires at least: 6.7
Tested up to: 7.2
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Plugin URI: https://github.com/digitaldonkey/open-source-event-calendar
Domain Path: /languages
Author: digitaldonkey, Time.ly Network Inc
Author URI: https://github.com/digitaldonkey
Contributors: digitaldonkey, hubrik, vtowel, yaniiliev, nicolapeluchetti, jbutkus, lpawlik, bangelov
Donate link: https://www.paypal.com/donate/?hosted_button_id=ZNWEQRQNJBTE6
Text Domain: open-source-event-calendar
Stable Tag: 1.2.2
Version: 1.2.2

An event calendar with native iCal / ICS import and export


== Description ==

= Features =

All features are provided in their entirety. **No features are locked behind any add-ons**.

- **Full iCal / ICS import & export**
  - Automatically import external calendars
  - Categorize and tag imported feeds
- **Recurring events**, including complex recurrence rules [(RFC 5545)](https://icalendar.org/iCalendar-RFC-5545/3-8-5-3-recurrence-rule.html)
- Filtering by category and tag
- **Calendar sharing** with Google Calendar, Apple iCal, Outlook, and any other system that accepts iCalendar (.ics) feeds
- Month, week, day, and agenda views
- **Upcoming Events** Gutenberg block
- Direct links to **filtered calendar views**
- Color-coded events by category
- Featured event images and category images
- SEO-optimized event pages
- Mobile-friendly and responsive layouts
- Embedded **OpenStreetMap**
- Plana follows your WordPress theme's colours and font sizes; adjust them in Theme Options
- Your calendar can be embedded into a WordPress page without needing to create template files or modify the theme.

**Import events from other calendars** and offer users the **ability to subscribe to your calendar**.

Importing and exporting iCalendar (.ics) feeds is one of the strongest features of the Event Calendar system. This allows you to manage your websites calendar by providing a public calendar from your Google, Apple or other calendar management software.

---


= Blocks =

You can embed the calendar by adding a **OSEC Calendar Block** to any page or post. Alternatively there is a shortcode available.

> [!WARNING]
> At this time, only **one calendar per page or post** is supported.

On the long run it's planned to have a Rest API to allow the calendar being rendered with more modern frontend tools than the current, improved Bootstrap 3 stuff.

### Shortcodes

#### Calendar Views

    [osec]                       // Default view per settings
    [osec view="monthly"]
    [osec view="weekly"]
    [osec view="agenda"]
    [osec view="daily"]

#### Filtering

**By category**

    [osec cat_name="Holidays"]
    [osec cat_name="Lunar Cycles,zodia-date-ranges"]
    [osec cat_id="1"]
    [osec cat_id="1,2"]

**By tag**

    [osec tag_name="tips-and-tricks"]
    [osec tag_name="creative writing,performing arts"]
    [osec tag_id="1"]
    [osec tag_id="1,2"]

**By post ID**

    [osec post_id="1"]
    [osec post_id="1,2"]

---


= Requirements =

- WordPress: 6.7 or newer
- PHP:
  - PHP 8.2+ required for development
  - PHP 8.1 may work for production builds when installed with `composer install --no-dev`


= Languages =

OSEC supports multiple languages


= This Is a Fork =

OSEC is a fork of the GPL licensed plugin All-in-one-Event-Calendar by Timely. At it's time a great plugin with a solid but unmaintainable codebase (not all required developer tools where opensourced).

If you love truly open source software and don't mind to get your hands dirty you should join here. Free people need free software to manage and share events in a selfhosted manner.


= External services =

OSEC may connect to OpenStreetMap to render maps. If you using maps feature make sure you agree with [Terms of Service](https://operations.osmfoundation.org/policies/)

OSEC may connect to OpenStreetMap Nominatim geocoding API. [Terms of Service](https://operations.osmfoundation.org/policies/nominatim/).
The address search on the event edit page sends what the editor types from the editor's browser to this service.
You may need to switch the service on a heavy traffic site as Nominatim allows an *absolute maximum of 1 request per second*.

Settings, tab Location:

* **Address search service (Nominatim API URL)**: empty uses the public Nominatim service. Enter the https URL of
  your own Nominatim-compatible service to use that instead. When you change it, OSEC sends one test search from your
  server; if the URL does not answer like a Nominatim search API, the settings are not saved.
* **Search addresses while typing**: off by default, the search runs when you press Enter. Nominatim's usage policy
  forbids searching while typing on the public service, so turn it on only with your own service (OSEC shows a
  warning otherwise). It searches one second after the last keystroke (from 3 characters); developers can change the
  pause with `suggest_timeout` in the filter `osec_maps_backend_options_alter`.
* **Limit the address search to the country of the site language** (off by default): only results in that country,
  e.g. `en_US` to the US. Languages without a country (`ca`, `ja`) do not limit the search. The site language says
  nothing about where the site is: an English site in Berlin finds nothing in Berlin with this on.

Leaflet and leaflet-control-geocoder are bundled with the plugin, so rendering a map does not request
them from a third party.

You can load them from elsewhere, for example a CDN, using the hooks `osec_leaflet_library_alter` and
`osec_leaflet_geocoder_library_alter`.

Tom Select (Apache-2.0) is bundled for the calendar's category and tag filters.


= Developer documentation =

[Caching](https://github.com/digitaldonkey/open-source-event-calendar/blob/master/README.md#caching), [WP-CLI](https://github.com/digitaldonkey/open-source-event-calendar/blob/master/README.md#wp-cli), [Custom calendar themes](https://github.com/digitaldonkey/open-source-event-calendar/blob/master/README.md#custom-calendar-themes), [Migration Notes](https://github.com/digitaldonkey/open-source-event-calendar/blob/master/README.md#migration-notes), [Development & Support](https://github.com/digitaldonkey/open-source-event-calendar/blob/master/README.md#development--support) (README.md on GitHub)


== Installation ==

Install as any other plugin, or from GitHub.

**Setup steps**

1. Open the plugin settings page and save once
2. Configure:
    - Timezone
    - UI date formats
    - Week start day
3. Review `WordPress → Settings → General` for output date formats.
4. (Optional) Override constants file:
Copy [constants-local.php.example](https://raw.githubusercontent.com/digitaldonkey/open-source-event-calendar/refs/heads/master/constants-local.php.example) and save as `constants-local.php`

To remove all plugin data on uninstall, set: `define('OSEC_UNINSTALL_PLUGIN_DATA', true);`


== Frequently Asked Questions ==

### "I really need feature XYZ"

Let's draft it out on [GitHub](https://github.com/digitaldonkey/open-source-event-calendar). You could donnate/pay me development time to get it contributed. Invoices possible. Or feel free to implement the requested feature yourself and create a Pull Request for it.
I may also provide paid support.

### Event descriptions show other content (page builders, share buttons, related posts)

Event descriptions in the agenda view and the ICS feed are passed through WordPress' `the_content` filter, in the context of the event, so plugins hooking into it behave as on the event itself. Most of them can be switched off per post type in their own settings.

If a plugin still adds unwanted content, enable *OSEC Settings → Advanced → Strict compatibility content filtering*. Event descriptions in agenda view and the ICS feed then only get basic formatting (`wptexturize`, `convert_smilies`, `convert_chars`, `wpautop`); developers can change that list with the `osec_event_the_content_strict_filters` filter.

### A feed fails with "cURL error 60: SSL certificate problem"

Feeds are fetched with certificate verification, so a server with a self-signed, expired or incomplete certificate is refused (before 1.1.15 certificates were not checked). WordPress checks against its own list of certificate authorities, not the one of your server.

If the certificate is issued by an authority installed on your server, such as a company or local certificate authority ("unable to get local issuer certificate"), enable *Settings → Advanced → Trust this server's CA certificates for feeds*. Certificates are still verified, against WordPress' list plus your server's.

Otherwise ask the feed's provider to fix the certificate, or use `http://` if the provider offers it. If you trust that server anyway, you can exempt just its host with WordPress' `http_request_args` filter:

```php
add_filter('http_request_args', function ($args, $url) {
    if ('calendar.example.org' === wp_parse_url($url, PHP_URL_HOST)) {
        $args['sslverify'] = false;
    }
    return $args;
}, 10, 2);
```

---


== Screenshots ==
1. Month view
2. Week view
3. Agenda view
4. Calendar Block UI
5. Manage iCal Feeds
6. Recurring Events
7. Cache Settings
8. Mobile Agenda View
9. Schema.org/Event data validator

== Changelog ==

= 1.2.3 =

**Highlights**

* ICS feeds: every event is exported in its own time zone. Subscribers no longer see events from other time zones hours off (on a Berlin site a New York event was 6 hours early); affected events move to their correct time
* Event editor: the address search runs when you press Enter, as the public Nominatim service's usage policy requires. New settings for your own address search service and for searching while typing

**Fixes**

* Site timezone: OSEC no longer overwrites it with the server's time zone. A site with a fixed offset ("UTC+10") runs the calendar in UTC, and a notice explains why
* ICS feeds: time zones are kept by name. Europe/London, Lisbon and Dublin no longer turn into UTC in winter; old names (Asia/Calcutta, US/Eastern), Windows names from Exchange/Outlook and "/Europe/Stockholm" from Evolution import with their zone
* ICS feeds: events without a start date are skipped and counted instead of failing the import
* ICS export: all-day series end and skip the right days; titles and descriptions are exported as written, without curly quotes
* Feeds: new feeds give events in UTC the feed's or the site's time zone by default, so repeating events follow daylight saving time
* Event pages: no more duplicate event details with page builders such as Avada (#92)
* Event editor: address suggestions are escaped (a crafted place name could run script); street, town and province land in the right fields; the country limit applies only when the site language has a country
* Settings: saving is confirmed and needs administrator rights (`manage_osec_options`), also for Theme Options; an address search service URL is tested before it is saved

**Developers**

* Settings: `disable_autocompletion` removed (no script read it); new `geocoder_service_url` and `geocoder_search_as_you_type`; `suggest_timeout` in the filter `osec_maps_backend_options_alter`
* The default `OSEC_GEOCODE_TO_ADDRESS_TEMPLATE` takes the first street and place key the address has (`road|square|…`, `city|town|…`)
* iCalcreator is patched to decide UTC by zone name (upstream issue #106)
* Tested up to WordPress 7.2

= 1.2.2 =

**Highlights**

* Category and tag filters are searchable multiselects: Plana picks several terms and applies them together, Vortex applies each pick; with more than 300 terms in use the filter searches on the server (#86)
* Filtered calendar views are no longer indexed by search engines; category and tag links on events are nofollow

**Fixes**

* Names and labels show their text once, not `Arts &amp; Culture` or `l&#039;événement`: categories, tags, translated labels, ticket links, the event name for search engines
* ICS feeds: `&` no longer arrives as `&amp;`, long lines stay correctly folded (#76)
* ICS feeds: text written with angle brackets stays in the description (#78), and its line breaks are kept
* ICS feeds: excluded dates in one EXDATE property, without the invalid leading comma (#77)
* ICS feeds: an event address with accents (translated `/événement/` slug) no longer breaks the whole feed
* Single event export: the calendar name shows the site title as text ("Bob's Calendar")
* Event page: a wrong date in the URL is a "400 Bad Request" instead of an error page; a date no longer on the event leads to the event with a notice (#74)
* Feeds: a deleted category no longer adds a category named after its number to imported events, nor breaks the feed form
* Feed imports with ACF or SCF active no longer end in a fatal error when they create new events (#82)

**Developers**

* Custom calendar themes with their own `categories.twig` / `tags.twig` from 1.2.1 or earlier: `term.href` and `term.color` are only built with `OSEC_BUILD_LEGACY_TERM_ARGS`; an admin notice names affected templates. New template `taxonomy-filter-select.twig`
* Frontend Select2 removed; Tom Select 2.7.0 bundled (Apache-2.0)
* New: REST route `osec/v1/terms`, action `osec_event_url_not_exportable`, constants `OSEC_TAXONOMY_FILTER_SEARCH_THRESHOLD` and `OSEC_BUILD_LEGACY_TERM_ARGS`

= 1.2.1 =

**Fixes**

* Excluding a date on a repeating event no longer removes the whole series; a review page repairs affected events, also `wp osec repair-exclusions` (#71)
* "Edit this instance" and Clone now check the permission for that event; a clone only includes what the user may read (#73)
* Editing an occurrence of a private event no longer makes that occurrence public (#73)
* "Edit this instance": a moved occurrence no longer comes back on its old date; the first occurrence no longer adds a date at the end or shows twice, and no longer loses the rest of a private or draft series
* Clone no longer leaves empty items in the media library, and a clone of an occurrence is now its own event (#73)
* ICS export respects "Hide event cost" and the map setting
* Plana: the subscribe button follows filters chosen without a page reload (#72)
* With WPML, a single event's "Add event to..." exports that event, not the whole calendar

= 1.2.0 =

**Highlights**

* Plana fits the WordPress theme: colours, lines and text sizes as Theme Options, defaults from the theme
* Faster: SVG icons, stylesheet 406 to 227 KB, served as a static file; new "Clear all caches"
* Calendar block: width follows the page, agenda expanded or collapsed per block, print icon setting
* Print: month, week and day fill the page on any paper size
* Emoji in events and feeds (utf8mb4), longer event fields, option to trust the server's CA certificates for feeds
* Complete schema.org/Event microdata in all themes; names for icon-only buttons
* Updated translations; full SQLite support (for the Live Preview)

**Fixes**

* 5 security fixes: imported feed fields, event titles in the views, JSONP callback, cache report permission, admin output
* Fields escaped twice since 1.0.7 ("D&amp;D"); repair from the admin notice or with `wp osec repair-escaping`
* Feed import: categories and tags #62, duplicates, timeouts, long fields, UTC offsets
* Excluded dates of recurring events on SQLite and in other time zones #44
* Month view, agenda, date picker, print and theme fixes: 50 fixes in all

**Developers**

* Internet Explorer is no longer supported; custom themes: only the icons in `osec-icons-map.less` remain
* Templates: new `event-popup.twig`, `event.image_html`; frontend rendering with twig.js 3 and autoescape
* WP-CLI: `wp osec theme`, `wp osec content generate`, `wp osec repair-escaping`
* Calendar URLs carry `exact_date` as ISO date; URLs in the input date format keep working

All changes and older versions: [CHANGELOG.md](https://github.com/digitaldonkey/open-source-event-calendar/blob/master/CHANGELOG.md)

== Upgrade Notice ==

= 1.2.3 =

ICS subscriptions show events from other time zones at the right time; subscribers will see them move. OSEC no longer changes your site timezone: if an earlier version did, check Settings > General. Address search in the editor runs on Enter. Recommended for all sites.

= 1.2.2 =

New searchable category and tag filters. Custom calendar themes with their own categories.twig or tags.twig: update them (an admin notice names them). Fixes ICS feeds (ampersands, line folding, excluded dates) and names showing HTML entities. Recommended for all sites.

= 1.2.1 =

Fixes repeating events that lost their dates after excluding a date (1.1.15 to 1.2.0): check the notice in wp-admin and repair them there. Also fixes permission checks. Recommended for all sites.

= 1.2.0 =

Plana's colours now follow your WordPress theme: check the look, adjust in Theme Options. Custom calendar themes: icon fonts are replaced by SVG icons and templates render with autoescape, so test first. Optional: convert tables to utf8mb4 in Settings (back up first).
