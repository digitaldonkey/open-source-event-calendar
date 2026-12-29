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

<!-- readme-end -->

**Faster and lighter**

- Icons are inline SVG instead of icon fonts
- Calendar stylesheet down from 406 to 227 KB (gzipped 137 to 30 KB)
- Default cache is now FILE: Stylesheet served as a static file from wp-content/uploads/osec_cache/
- Other caches use persistent object cache (Redis, Memcached) or APCu
- Improved CSS compilation
- Moved caches to be multisite safe: wp-content/uploads/osec_cache/twig/, kept on plugin updates
- Cache Report: where CSS and templates are, new "Clear all caches" button, which cleans TWIG and recompiles CSS

**Plana Update**

- Try to integrate better with common themes. Colours, backgrounds and lines as settings on the Theme Options page and built with CSS variables
- Fixed Text size inconsistencies
- Defaults follow the colours and font sizes of the WordPress theme
- Font size and font come from the site

**Calendar and print visual improvements**

- Calendar width follows the page or block around it
- Full-width calendar block: edge padding, agenda with a readable maximum width
- Calendar block: agenda expanded or collapsed per block
- Calendar block: print icon shown, hidden or as in the settings
- Calendar block: settings open and close from the header
- "Show all 24 hours" stays on when changing the date
- Selected categories and tags show a remove x
- "Edit" links in every view
- Print improvements: month, week and day fill the page on any paper size
- Accessibility: names for icon-only buttons
- Complete schema.org/Event microdata on the event page for ALL THEMES now

**Events, feeds and database**

- utf8mb4: Fixed: Emoji and other 4-byte characters in events and feeds
- Table conversion action in the UI
- Longer event fields (venue, address, URLs, iCal UID and others)
- A value that still does not fit is shortened or left out, with a notice
- New setting "Trust this server's CA certificates for feeds"
- Event list in wp-admin: date is now visible under the title on narrow screens, event times dates and times use the backend date and time format
- Updated translations
- FULL SQLite support (don't use it, it's just for the **Live Preview** Show ;) )

**Deveelopers**

- WP-CLI: `wp osec theme list|activate`
- WP-CLI: `wp osec content generate` (test content)
- WP-CLI: `wp osec repair-escaping`

**Fixes**

- Security: imported venue, address, contact, cost and URLs stored as plain text and safe URLs
- Security: event titles filtered with kses before the calendar views print them
- Security: JSONP callback accepts only a JavaScript function name
- Security: "Check again" in the cache report needs capability and nonce
- Security: admin output lets no script or event handler attributes through
- Event and feed fields were saved and shown escaped twice ("D&amp;D")
- Double escaped fields can be repaired via UI (notice) or with `wp osec repair-escaping`
- Fix: Event image alt text escaped twice
- Feed import: categories and tags of the feed assigned again #62
- Feed import: categories and tags set by hand are kept #62
- Feed import: duplicates of events with a quote or backslash in the iCal UID
- Feed import: a timeout could block the feed until the lock was removed by hand
- Feed import: a too long field failed the save and stopped the import
- Feed import: fatal error on a UTC offset without a named time zone
- Imported events link their original again ("View original")
- Imported events without a contact name show the organizer again
- Excluded dates on SQLite and outside the site time zone #44
- A plain numeric cost ("10", "0") broke the event
- Settings lost backslashes and line breaks
- Saving a custom frontend date format could end in a fatal error
- Ticket and contact URLs lost percent-encoded characters
- "Got it – dismiss this" on admin notices did nothing
- Custom calendar themes did not compile after switching to them
- A calendar theme was not found after its folder moved
- An invalid calendar theme setting caused a fatal error
- Category image missing from calendar views (since 1.1.9)
- "Something went wrong while fetching events" after Back following a view change
- Calendar views led to a deleted page after the calendar page changed
- Plana: changing the view loaded a new page
- Month view: multi-day bars crossing the same day covered each other
- Month view: titles overlapped with "Word-wrap event stubs in Month view"
- Month view: event text clipped at the bottom
- Plana month view: events without category colour use the link colour again
- Agenda: "Expand all/Collapse all" state is kept when navigating date
- Agenda: an empty agenda showed the current month instead of the requested one. Now it will not jump BACK but show empty. Past dates requested will still "forward" to next existing event and "correct" selected date silently.
- Date picker: picking the shown date again crashed js
- Date picker: month and week views start on the first day selected timeframe
- Date picker links changed meaning with the input date format setting
- Print: agenda images floated out of their event
- Print: plana's event page moved the whole details list to the next page
- Map script errors on events without a map
- Calendar block editor strings were not translatable
- Event editor styles loaded on every admin page #65
- "Remove all data": events left behind on SQLite and with a table prefix other than wp_
- "Remove all data": other plugins' options starting with "osec" were removed
- Deactivation emptied the server's whole APCu cache
- Stylesheet linked with a broken URL after WP-CLI or cron compiled it
- Shortcode or block on a classic theme got its stylesheet late or not at all
- Broken "Preview" link in the time zone notice
- PHP 8.1 deprecation for unknown UTC offsets

**For developers and custom themes**
- Internet Explorer is no longer supported
- Custom themes: Fontcustom icon font classes outside the shipped set are removed. Left is only what you find in `public/osec_themes/vortex/less/osec-icons-map.less`
- Custom themes: add own icons in `override.less` (see `osec-icons.less`)
- The precompiled theme CSS fallback is gone; every theme compiles on first use
- New template `event-popup.twig` for the month, week and day popups
- Event image is `event.image_html`; `event.avatar_not_wrapped` is deprecated
- Frontend templates render with twig.js 3 and autoescape
- Fields printed with `|raw` must be safe server-side
- `osec_pre_save_settings` receives the values unslashed once
- `OSEC_FILE_CACHE_DEFAULT_PATH` is empty by default
- `OSEC_ENABLE_CACHE_FILE` no longer turns off the template cache
- New constant `OSEC_ENABLE_CACHE_TRANSIENT`
- The category colour PHP writes on each event is `--osec-event-category-color` (was `--osec-event-color`, used by the print styles)
- `public/js/scripts/` is gone; the four used files moved (check `get_module()` users)
- Calendar URLs: `exact_date` is always ISO (yyyy-m-d); URLs in the input date format keep working
- Request parameters are read and cleaned by type (`RequestParser::get_param()` with `ParamType`); an array where one value is expected counts as missing

= 1.1.16 =
- Security: title and description of events imported from feeds are sanitized, whoever runs the import. Every earlier version stored them unfiltered when a feed was added or refreshed by an administrator (since All-in-One Event Calendar 1.0, 2011, which this plugin is based on) or updated with `wp osec feed update` (1.1.15)

= 1.1.15 =
- Print support for all calendar views with a print header; overlapping events print side by side, busy days as a list; category colors print as event borders; a calendar block can hide the print icon #55
- Fix: many overlapping events in week and day view ran into the next day's column
- Week and day grid follows the window width
- Month view can show start and end time above the event title (new option)
- Fix: recurring events drifted an hour at every daylight saving change (since 1.1.5). Existing events are corrected when saved again, or all at once with `wp osec event regenerate`
- A recurring event creates at most 2000 occurrences; rules that cannot be expanded are rejected and reported
- WP-CLI: `wp osec event regenerate`, `wp osec feed update`, `wp osec feed list`
- Feed import: events removed from a feed are deleted again when "keep old events" is off, EXDATE, RDATE and moved occurrences land on the right day, every RDATE is imported, a failed import no longer blocks the feed for 24 hours
- Feed fetches verify TLS certificates again; a self-signed feed now fails with "cURL error 60" (see FAQ)
- The calendar block works in the WordPress 7 editor
- Leaflet maps are shipped with the plugin instead of loaded from unpkg.com
- Fix: agenda paging got stuck or led to empty pages
- Fix: category and tag filters combined with OR showed draft and private events
- Fix: agenda view showed the entire homepage in the expanded toggle #59
- Shortcode taxonomy filters warn about unknown terms instead of silently showing everything #53 #54 (thanks @xnaveira)
- Fix: error when meta boxes are added on other post types #63
- Fix: "Default calendar start date" was ignored, dates like 21/9/2026 showed as 1970, the date picker was off by a day and ignored "week starts on"
- Fix: events deleted outside wp-admin left their occurrences behind
- Database schema updates no longer report false failures

= 1.1.14 =
- Fix: an exception rule with an ordinal BYDAY did not parse as recurring rule #45
- Fix: default fallback image issues #49
- Fix: agenda view still listed an all-day event of yesterday #51
- (first built as 1.1.12, which never reached WordPress.org)

= 1.1.13 =
WP 7.1 compatibility

= 1.1.11 =
Fix: Json displayed instead of coast #52

= 1.1.10 =
- Include ongoing events in ical export #47
- Display hide cost, enable to hide cost when importing events via feed #42
- Fix double escaped Urls in some links
- Introduce OSEC_LEGACY_COST_SERIALIZED and to support fallback on Ai1ec serialized DB cost format #46

= 1.1.9 =
- Reword Subscribe button text  on single, fix subscribe buttons display and JS loading
- deploy development releases to WP.org
- Fixed ICS feed not refreshing #43
- Allow to select a post status for feed imports
- add blueprint
- Fix some Url/ampersans issues around edit instance
-  fix Aspect ratio in Event Popups
- Rework image fallback mechanisms. Add option for default fallback image

= 1.1.8 =
- Fix Location, GEO and Contact - Events from ICS feed lose their location #40
- Weekly/Monthly view not respecting the "week starts on day" when set to Sunday #38
- Add iCal ORGANIZER prop import/export
- fix HTML display in iCal export
- Unify how subscribe buttons are displayd and oepened in apps
- Add image as attachment to ical export.

= 1.1.7 =
- plugin-check waste of time release only

= 1.1.6 =
- Add unit tests for iCal import dates handling and fix date issues related to iCalcreateor 2.41 upgrade
- Extended ical_feed_url max length from to 768 chars #34
- Timezone storage and display improved
- Remove feed 'Keep Events' fixed. Enhanced filter so a filter relating removed feed is kept
- End times short by a minute. Fixes #33
- Checked WordPress 7.x compatibility
- Buffers are not cleared before rendering Ical or Json. Caused wrong HTTP content type for Json/ical in sad circumstances
- Adapt to WP-7 CSS change
- Fix Calendar url decoding. Fixes #35
- icalCreator feed import refactored, added tests for dates and reuoccurence handling. Added php-rrule to circumvent Iclalcreator API changes.
- Fix: parent event not found
- Hide date boxes in Agenda views on screens <16rem/480px
- Remove Add to timely calendar from subscribe options
- Imported events now reflect overrides with RECURRENCE-ID
- Improve toggle-all button display in plana theme
- 1.1.5 was dropped due to deployment issues

= 1.1.4 =
 - Upgrade Icalcreateor to 2.4.1
 - Cleaned some PHP-8.5 deprecation messages.

= 1.1.3 =
 - minor reponsive improvements in Plana theme
 - Removed: Serverside Javascript compression

 = 1.1.2 =
- Fix webcal URLs are not generated when OSEC_SCRIPT_URL uses https. #18
- Fix: Tags not working in Edit form
- Agenda-forward-and-back-buttons-are-not-transative #32

= 1.1.1 =
- Change default theme to plana
- Reworking Plana theme

= 1.1.0 =
- OpenStreetMap support including Geocoding in Edit form.
- Added full schema.org/Event support for single Event page using plana theme. Check [search engine readability](https://validator.schema.org).
- Reworked backend forms: Event edit, Themes, Theme options, Settings, Feeds.
- Reworked PLANA theme fit better into current WP standard themes.
- Removed outdated Google Maps support.
- Reworked Readme.md to look better on github. Build tool to generate Readme.txt from Readme.md, CHANGELOG.md and constants.
- Automated WordPress plugin directory deployment
- Excerpt support: Enables to write Event summary and content separately.
- Ability to enable/disable features: Location, Excerpt, Maps, Coast, Comments, Shortcodes.

= 1.0.11 =
- Beautified Theme options admin page
- Adjusted information text on settings page
- Back button url is not stored in cookie die to missing div#id. Fixes #16
- Fixing Can not selext Sunday in admin page settings fixes #14
- Add legacy Uri support for Ical feeds. Maybe Fixes: #12
- Cleanup Metaboxes, fix Metabox-Editing, remove unnecessary constants.

= 1.0.10 =
- Beautified Admin Theme admin page
- Twigify Admin Theme theme-row.
- Add more plugin-check fixes, escape shortcodes,

= 1.0.7 =
- Fix additional redirect happening due to trailing slash in Link
- Fix custom font. Closes #8
More WP plugin check work.
- Renaming capabilities with prefix
- Rename Taxonomies: events_categories, events_tags, events_feeds to osec_events_categories,  osec_events_...
- Fix some default value issues, timezone default
- clean up translations, nonces, prefixes
- migrate php templates to twig
- Rework/fix: robots.txt generation, exact_date, get_exact_date, variable variants,
- Updates: WP phpcs config, tools (npm) and composer updates


= 1.0.4 =
- Fix: Move content display out of OSEC block
- Fix: subscribe display settings inverted.
- Disallow direct file access
- Renaming capabilities consistently
- composer upgrade

= 1.0.3 =
- Allow all data attributes in Kses. Fixes persisten admin notices can not be dismissed.
- fix overriding time/date-separators using i18n

= 1.0.2 =

- Rework translation at German example (I love Loco Translate)
- Fixed: Category image will now be used as default featured image in single event view.
- Fixed: Function _load_textdomain_just_in_time was called incorrectly.
- If toggle in Agenda view is disabled link to the single Event on title click.
- Fixed: "Click on title toggles when toggler is disabled."
- Fixed: OSEC_PARSE_LESS_FILES_AT_EVERY_REQUEST does not work but lead to undefined variables.
- Enabled disabling the Print icon in settings.
- Improve (responsive) Linebreaks in date views with non-breaking spaces.
- Simplified Plana theme to apply more WP global styles.
- Update Twi-js tooling enables updating Twig-JS based templates for frontend-rendering
- Simplify plana singe page template
- Fix Category image upload UI and add option to use fallback image if no post featured image is set.

= 1.0.1 =
- Add more integration tests

= 1.0.0 =

* Rework query params, fixed date pagers
* Reworked date display to be consistent for Single and multiday and Allday Events.
* Add flexible width Gutenberg Calendar Block
* Removed Widget and Agenda Widget.
* Reworked date display to be consistent.

= 0.9.0 =

* Added Sourcemaps for CSS (requires OSEC_DEBUG )
* Documented hooks and actions (@see hooks-and-filters.md)
* Added WP > 6 compatibility
* Reworked plugin using PHP-Composer, Added PHP8 compatibility. Replaced Registry class loading with PHP use-statements
* Removed tons of unused, service integration and legacy code.
* Rewrote install/Uninstall/bootstrapping. You can purge all data on uninstallation by setting OSEC_UNINSTALL_PLUGIN_DATA to TRUE.
* Cleand up unclear date formatter settings. Frontend Date formats are now defined/changed in WordPress settings-general page.
* Removed legacy theme support, merged chains of purposeless inherited classes, renamed many things hopefully improving code clarity and maintainability.
* Fixed Week-view date selection.
* Fixed/rewrote caching system. Added APCU caching.
* Added Test environment working well in ddev. Based on WP handbook standards [plugin-unit-tests](https://make.wordpress.org/cli/handbook/misc/plugin-unit-tests/).
* Upgrade strings to match current translation requirements.
* Solving WordPress "Plugin Check" minimum requirements.
