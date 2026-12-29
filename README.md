# Open Source Event Calendar (OSEC)

> A fully open-source WordPress event calendar with native iCal / ICS import and export.

![WordPress](https://img.shields.io/badge/WordPress-6.7%2B-blue)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-8892BF)
![License](https://img.shields.io/badge/License-GPL--3.0--or--later-green)

**Open Source Event Calendar (OSEC)** is a WordPress plugin for creating, managing, sharing, and aggregating events in a self-hosted and fully open-source manner.
It is based on **All-in-One Event Calendar v2.3.4 by Timely**, but reintroduces removed core features and does not depend on proprietary services.

This plugin is open source software in the traditional sense. I pledge this plugin will not urge you to connect to any proprietary/payed service to use described features. All source code is available on [GitHub](https://github.com/digitaldonkey/open-source-event-calendar).

💖 **Donate:** [PayPal](https://www.paypal.com/donate/?hosted_button_id=ZNWEQRQNJBTE6)

---

## Table of Contents

- [Features](#features)
- [Import & Export (iCal / ICS)](#import--export-ical--ics)
- [Blocks & Shortcodes](#blocks)
- [Requirements](#requirements)
- [Installation](#installation)
- [WP-CLI](#wp-cli)
- [Custom calendar themes](#custom-calendar-themes)
- [Fork Notice](#this-is-a-fork)
- [Migration Notes](#migration-notes)
- [Development & Support](#development--support)
- [FAQ](#frequently-asked-questions)
- [Future Plans](#future-plans)
- [Screenshots](#screenshots)

---

## Features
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

## Blocks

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

## Requirements

- WordPress: 6.7 or newer
- PHP:
  - PHP 8.2+ required for development
  - PHP 8.1 may work for production builds when installed with `composer install --no-dev`

## Installation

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

## Caching

The calendar compiles its theme stylesheet on your site and stores it as a static file in
`wp-content/uploads/osec_cache/css/`, which the web server sends without PHP. Without a writable uploads folder it
is kept in your object cache (Redis, Memcached), APCu or the database and served by PHP. Compiled Twig templates go
next to it, to `wp-content/uploads/osec_cache/twig/`.

- **Events → Settings → Cache Report** shows where the CSS and the templates are. **Clear all caches** rebuilds
  the CSS right away; if it does not compile, the current CSS is kept and the error is shown.
- The stylesheet is added to the page header for the calendar page, single events, and posts or pages with the
  calendar shortcode or block. A calendar placed elsewhere (widgets, template parts, patterns, page builders) gets it
  with the footer styles, which can show the calendar unstyled for a moment while the page loads.
- In `constants-local.php`: `OSEC_FILE_CACHE_DEFAULT_PATH` moves the file cache to another folder;
  `OSEC_ENABLE_CACHE_FILE` set to `false` keeps the CSS out of static files (served by PHP), e.g. if your host does
  not serve them; templates are still cached as files. Changes take effect at the next compile (Theme Options → Save, or Clear all caches).

---

## WP-CLI

**Rebuild recurring event instances.** Instances are only written when an event is saved. After an update that fixes recurrence, regenerate them. Rows left behind by deleted event posts are removed along the way.

    wp osec event regenerate --dry-run              # what would happen
    wp osec event regenerate --yes                  # all events
    wp osec event regenerate 123 456                # some events
    wp osec event regenerate --feed=3               # events of one feed
    wp osec event regenerate --yes --resave         # save like the editor does, firing all save hooks
    wp osec event regenerate --yes --start-after=4711   # resume an interrupted run

Events are processed in batches (`--batch-size`, default 500). Every batch line prints the `--start-after` value to resume with, so any number of events can be processed.

**Update feeds now**, instead of waiting for the scheduled import. Problems are printed to the console instead of being stored as admin notices.

    wp osec feed list
    wp osec feed update --yes                       # all feeds
    wp osec feed update 3                           # one feed
    wp osec feed update 3 --force                   # break the lock a crashed import left behind

Only use `--force` when no other import of that feed is running, or events may be imported twice. A feed is imported in one go: a feed of 10,000 events needs about 150 MB of PHP memory (`php -d memory_limit=256M $(which wp) osec feed update 3`).

To give a slow feed server more time than the default 120 seconds, use WordPress' `http_request_args` filter:

```php
add_filter('http_request_args', function ($args, $url) {
    if (str_starts_with($url, 'https://slow.example.org/')) {
        $args['timeout'] = 300;
    }
    return $args;
}, 10, 2);
```

The commands run per site. On multisite, loop over the sites:

    wp site list --field=url | xargs -I{} wp --url={} osec event regenerate --yes

Exit code is 1 if any event or feed failed.

---

## Custom calendar themes

The calendar has its own themes (Events › Calendar Themes), independent of your WordPress theme. A custom calendar theme is based on Vortex: it only contains the files that add to or replace Vortex's.

1. Create a folder in `wp-content/themes/osec_themes/`, e.g. `wp-content/themes/osec_themes/my-calendar/`. The plugin's Gamma theme (`public/osec_themes/gamma/`) is an empty skeleton you can copy.
2. Add an empty `index.php` (WordPress lists a theme folder only with one) and a `style.css` with a theme header, and optionally a `screenshot.png`:

        /**
         * Theme Name: My Calendar
         * Description: My own calendar theme.
         * Version: 1.0.0
         */

3. Add your styles, compiled after all Vortex styles:
    - `less/override.less` - [LESS](https://lesscss.org/). You can use the Vortex variables (`less/variables.less`, `less/user_variables.php`) and the Bootstrap 3 mixins, which carry an `ai1ec-` prefix:

            @import "bootstrap/mixins.less";
            .my-calendar-box { .ai1ec-clearfix(); color: @link-color; }

    - or `css/override.css` - plain CSS. If both files exist, only `less/override.less` is used.
4. Activate the theme under Events › Calendar Themes.

Optional:

- `twig/<template>.twig` replaces the Vortex template of the same name (copy it from `public/osec_themes/vortex/twig/`). With "Use frontend rendering" enabled in the settings, the agenda, month and day views are rendered in the browser from the Vortex templates, so overrides of `agenda.twig`, `month.twig` and `oneday.twig` only apply to views rendered on the server.
- `less/user_variables.php`, copied from Vortex, sets your own defaults for Events › Theme Options.

The CSS is compiled when the theme is activated, when Theme Options are saved and after a plugin update. **After editing your theme's files, save Events › Theme Options once.** Activating a theme resets the saved Theme Options.

Use `em` or `%` for font sizes, not `px` or `rem`, so they follow the "Base font size" theme option.

### Plana's appearance settings

Plana's Theme Options (colours, backgrounds and lines, text sizes, agenda spacing) set CSS custom properties, all
defined in `public/osec_themes/plana/less/plana-variables.less`, e.g. `--osec-link`, `--osec-toolbar-background`,
`--osec-font-size-normal`. A value is a colour or size, a variable of your WordPress theme with a fallback
(`var(--wp--preset--color--contrast, #3d6b99)`, the defaults) or another setting (`var(--osec-link)`); the page shows
what each one resolves to. Use the variables in your own CSS to match the calendar. `--osec-event-category-color` is
not a setting: it holds each event's category colour.

---

## Languages

OSEC supports multiple languages

## This Is a Fork

OSEC is a fork of the GPL licensed plugin All-in-one-Event-Calendar by Timely. At it's time a great plugin with a solid but unmaintainable codebase (not all required developer tools where opensourced).

If you love truly open source software and don't mind to get your hands dirty you should join here. Free people need free software to manage and share events in a selfhosted manner.

## External services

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

## Migration Notes
Database structure is not fully compatible with All-in-One Event Calendar v2.3.4

Migration may be possible with manual effort

A standardized upgrade path may be developed if there is demand and contributions

See this [wiki](https://github.com/digitaldonkey/open-source-event-calendar/wiki/migration-from-all%E2%80%90in%E2%80%90one%E2%80%90event%E2%80%90calendar) for currently known information on migrating.

### Upgrading from versions before 1.0.7

Categories and tags were renamed (prefix requirements). Rename the taxonomies:

```
# events_categories => osec_events_categories
UPDATE  `wp_term_taxonomy` SET  `taxonomy` =  'osec_events_categories' WHERE  `taxonomy` = 'events_categories';
# events_tags       => osec_events_tags
UPDATE  `wp_term_taxonomy` SET  `taxonomy` =  'osec_events_tags' WHERE  `taxonomy` = 'events_tags';
```

---

## Development & Support

The principle behind this plugin is to be Open Source. Get in touch on [GitHub](https://github.com/digitaldonkey/open-source-event-calendar) to report issues, propose feature enhancements, and get general guidance for contributing.

Writing this fork was [a huge effort](https://github.com/wp-plugins/all-in-one-event-calendar/compare/master...digitaldonkey:open-source-event-calendar:master).

Digitaldonkey believes everybody should be able to set up and manage public calendars.

If you are implementing this plugin for others you should support ongoing development with a [donation](https://www.paypal.com/donate/?hosted_button_id=ZNWEQRQNJBTE6) or [contribution](https://github.com/digitaldonkey/open-source-event-calendar/issues).

[Be a maker](https://dri.es/solving-the-maker-taker-problem)😀

Those wishing to contribute to the development of this project, please see the [Development Guide](https://github.com/digitaldonkey/open-source-event-calendar/blob/master/.github/CONTRIBUTORS.md) for more information.

## Upgrade Notice

= 1.2.3 =

ICS subscriptions show events from other time zones at the right time; subscribers will see them move. OSEC no longer changes your site timezone: if an earlier version did, check Settings > General. Address search in the editor runs on Enter. Recommended for all sites.

= 1.2.2 =

New searchable category and tag filters. Custom calendar themes with their own categories.twig or tags.twig: update them (an admin notice names them). Fixes ICS feeds (ampersands, line folding, excluded dates) and names showing HTML entities. Recommended for all sites.

= 1.2.1 =

Fixes repeating events that lost their dates after excluding a date (1.1.15 to 1.2.0): check the notice in wp-admin and repair them there. Also fixes permission checks. Recommended for all sites.

= 1.2.0 =

Plana's colours now follow your WordPress theme: check the look, adjust in Theme Options. Custom calendar themes: icon fonts are replaced by SVG icons and templates render with autoescape, so test first. Optional: convert tables to utf8mb4 in Settings (back up first).

## Frequently Asked Questions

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

## Screenshots
![Month view](assets/screenshot-1.png)
Month View

![Week view](assets/screenshot-2.png)
Week View

![Agenda view](assets/screenshot-3.png)
Agenda View

![Calendar Block UI](assets/screenshot-4.png)
Calendar Block UI

![Manage iCal Feeds](assets/screenshot-5.png)
Manage iCal Feeds

![Recurring Events](assets/screenshot-6.png)
Recurring Events

![Cache Settings](assets/screenshot-7.png)
Cache Settings

![Mobile Agenda View](assets/screenshot-8.png)
Mobile Agenda View

![Schema.org/Event data validator](assets/screenshot-9.png)
Schema.org/Event data validator

## Contributors
### WordPress:
digitaldonkey, hubrik, vtowel, yaniiliev, nicolapeluchetti, jbutkus, lpawlik, bangelov

### GitHub:
<a href="https://github.com/digitaldonkey/open-source-event-calendar/graphs/contributors">
  <img src="https://contrib.rocks/image?repo=digitaldonkey/open-source-event-calendar" />
</a>

> Contributor list made with [contrib.rocks](https://contrib.rocks).
