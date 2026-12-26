<?php

use Osec\Command\ExportEvents;

/* phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * Define required constants, if these have not been defined already.
 *
 * @param  string  $osec_base_dir  Sanitized, absolute, path to Osec base dir
 *
 * @return void Method does not return
 * @uses plugins_url     To determine absolute URI to plug-ins' folder
 * @uses get_option      To fetch 'home' URI value
 *
 * @uses plugin_basename To determine plug-in folder+file name
 */
function osec_initiate_constants($osec_base_dir, $osec_base_url)
{
    // ===============
    // = Plugin Path =
    // ===============
    if (! defined('OSEC_PATH')) {
        define('OSEC_PATH', trailingslashit($osec_base_dir));
    }

    // ===============
    // = Plugin Name =
    // ===============
    if (! defined('OSEC_PLUGIN_NAME')) {
        define('OSEC_PLUGIN_NAME', 'open-source-event-calendar');
    }

    // ===============
    // = Plugin Short Name =
    // ===============
    // if ( ! defined('OSEC_PLUGIN_SHORT_NAME')) {
    // define('OSEC_PLUGIN_SHORT_NAME', 'osec');
    // }

    // ==================
    // = Plugin Version =
    // ==================
    if (! defined('OSEC_VERSION')) {
        define('OSEC_VERSION', '1.2.2');
    }

    // =================
    // = Language Path =
    // =================
    if (! defined('OSEC_LANGUAGE_PATH')) {
        define('OSEC_LANGUAGE_PATH', OSEC_PLUGIN_NAME . '/languages/');
    }

    // ==============
    // = Plugin Url =
    // ==============
    if (! defined('OSEC_URL')) {
        define('OSEC_URL', $osec_base_url);
    }

    // ===============
    // = ADMIN PATH  =
    // ===============
    if (! defined('OSEC_ADMIN_PATH')) {
        define(
            'OSEC_ADMIN_PATH',
            OSEC_PATH . 'public/admin/'
        );
    }

    // ===============
    // = ADMIN URL   =
    // ===============
    if (! defined('OSEC_ADMIN_URL')) {
        define(
            'OSEC_ADMIN_URL',
            OSEC_URL . '/public/admin/'
        );
    }

    // ======================
    // = Default theme name =
    // ======================
    if (! defined('OSEC_DEFAULT_THEME_NAME')) {
        define('OSEC_DEFAULT_THEME_NAME', 'plana');
    }

    // ======================
    // = Root theme name =
    // ======================
    if (! defined('OSEC_ROOT_THEME_NAME')) {
        define('OSEC_ROOT_THEME_NAME', 'vortex');
    }

    // ================
    // = THEME FOLDER =
    // ================
    if (! defined('OSEC_THEME_FOLDER')) {
        define('OSEC_THEME_FOLDER', 'osec_themes');
    }

    // =======================
    // = DEFAULT THEME PATH  =
    // =======================
    if (! defined('OSEC_DEFAULT_THEME_ROOT')) {
        define(
            'OSEC_DEFAULT_THEME_ROOT',
            OSEC_PATH . 'public/' . OSEC_THEME_FOLDER
        );
    }

    // =======================
    // = DEFAULT THEME PATH  =
    // =======================
    if (! defined('OSEC_DEFAULT_THEME_PATH')) {
        define(
            'OSEC_DEFAULT_THEME_PATH',
            OSEC_DEFAULT_THEME_ROOT . '/' . OSEC_DEFAULT_THEME_NAME
        );
    }

    // ==========================
    // = DEFAULT fallback image =
    // ==========================
    if (! defined('OSEC_DEFAULT_IMAGE')) {
        define(
            'OSEC_DEFAULT_IMAGE',
            OSEC_PATH . 'public/osec-fallback-image.png'
        );
    }

    // ===================
    // = Theme URL =
    // ===================
    if (! defined('OSEC_THEMES_URL')) {
        define(
            'OSEC_THEMES_URL',
            OSEC_URL . '/public/' . OSEC_THEME_FOLDER
        );
    }

    // =====================
    // = Core themes =
    // =====================
    if (! defined('OSEC_CORE_THEMES')) {
        define('OSEC_CORE_THEMES', 'vortex,umbra,gamma,plana');
    }

    // ===================
    // = Theme URL =
    // ===================
    if (! defined('OSEC_THEMES_URL')) {
        define('OSEC_THEMES_URL', OSEC_URL . '/public/' . OSEC_THEME_FOLDER . '/');
    }

    // =================
    // = Admin CSS URL =
    // =================
    if (! defined('OSEC_ADMIN_THEME_CSS_URL')) {
        define('OSEC_ADMIN_THEME_CSS_URL', OSEC_URL . '/public/admin/css/');
    }

    // =================
    // = Admin Js  URL =
    // =================
    if (! defined('OSEC_ADMIN_THEME_JS_URL')) {
        define('OSEC_ADMIN_THEME_JS_URL', OSEC_URL . '/public/js/');
    }

    // =============
    // = POST TYPE =
    // =============
    if (! defined('OSEC_POST_TYPE')) {
        define('OSEC_POST_TYPE', 'osec_event');
    }

    // ==============
    // = SCRIPT URL =
    // ==============
    if (! defined('OSEC_SCRIPT_URL')) {
        define(
            'OSEC_SCRIPT_URL',
            get_option('home') . '/?plugin=' . OSEC_PLUGIN_NAME
        );
    }

    // =========================================
    // = BASE URL FOR ALL CALENDAR ADMIN PAGES =
    // =========================================
    if (! defined('OSEC_ADMIN_BASE_URL')) {
        define('OSEC_ADMIN_BASE_URL', 'edit.php?post_type=' . OSEC_POST_TYPE);
    }

    // ==============
    // = EXPORT URL =
    // ==============
    if (! defined('OSEC_EXPORT_URL')) {
        // ====================================================
        // = Convert http:// to webcal:// in OSEC_SCRIPT_URL =
        // =  (webcal:// protocol does not support https://)  =
        // ====================================================
        $webcal_url = str_replace(['http://', 'https://'], 'webcal://', OSEC_SCRIPT_URL);
        define(
            'OSEC_EXPORT_URL',
            $webcal_url . '&controller=' . ExportEvents::EXPORT_CONTROLLER . '&action=export_events'
        );
        unset($webcal_url);
    }

    // ====================
    // = SPECIAL SETTINGS =
    // ====================
    //
    // If i choose to use the calendar url as the base for events permalinks,
    // i must specify another name for the events archive.
    //
    if (! defined('OSEC_ALTERNATIVE_ARCHIVE_URL')) {
        define('OSEC_ALTERNATIVE_ARCHIVE_URL', 'osec_events_archive');
    }

    // =====================
    // = Default theme url =
    // =====================
    if (! defined('OSEC_DEFAULT_THEME_URL')) {
        define('OSEC_DEFAULT_THEME_URL', OSEC_THEMES_URL . '/' . OSEC_DEFAULT_THEME_NAME . '/');
    }

    // ===================
    // = CSS Folder name =
    // ===================
    if (! defined('OSEC_CSS_FOLDER')) {
        define('OSEC_CSS_FOLDER', 'css');
    }

    // ==================
    // = JS Folder name =
    // ==================
    if (! defined('OSEC_JS_FOLDER')) {
        define('OSEC_JS_FOLDER', 'js');
    }

    // =====================
    // = Image folder name =
    // =====================
    if (! defined('OSEC_IMG_FOLDER')) {
        define('OSEC_IMG_FOLDER', 'img');
    }

    // =======================
    // = Admin theme JS path =
    // =======================
    if (! defined('OSEC_ADMIN_THEME_JS_PATH')) {
        define('OSEC_ADMIN_THEME_JS_PATH', OSEC_PATH . 'public/' . OSEC_JS_FOLDER . '/');
    }

    // =================
    // = Admin IMG URL =
    // =================
    if (! defined('OSEC_ADMIN_THEME_IMG_URL')) {
        define('OSEC_ADMIN_THEME_IMG_URL', OSEC_URL . '/public/admin/' . OSEC_IMG_FOLDER);
    }

    // ===============
    // = DEBUG MODE  =
    // ===============
    //
    // Enable debug mode, Including TWIG debug
    // which means, that extra output may appear at places
    // and you can use {{ dump() }} in twig files.
    // Do set to "FALSE" on production sites!
    //
    if (! defined('OSEC_DEBUG')) {
        define('OSEC_DEBUG', false);
    }

    //
    // Do not compress and add debug maps at css compile.
    // Do set to "FALSE" on production sites!
    //
    if (! defined('OSEC_DEBUG_CSS')) {
        define('OSEC_DEBUG_CSS', false);
    }

    // ================
    // = DEBUG VENDOR =
    // ================
    //
    // Let non-fatal Errors in /vendor crash fatal when OSEC_DEBUG enabled.
    if (! defined('OSEC_DEBUG_VENDOR')) {
        define('OSEC_DEBUG_VENDOR', false);
    }

    // ============================
    // = FILE CACHE DEFAULT PATH  ==
    // ============================
    //
    // Optional absolute folder for the file cache: compiled CSS in css/, Twig templates in twig/site-<id>/.
    // Empty (default): both in the site's uploads folder, see OSEC_FILE_CACHE_WP_UPLOAD_DIR.
    // The CSS is linked as a static file when the folder is below wp-content, the WordPress folder
    // or the web root, otherwise PHP serves it. Not writable: the default is used.
    // Takes effect at the next compile (Theme Options save).
    //
    if (! defined('OSEC_FILE_CACHE_DEFAULT_PATH')) {
        define('OSEC_FILE_CACHE_DEFAULT_PATH', '');
    }

    // ================================
    // = WP-UPLOADS CACHE DIRECTORY  ==
    // ================================
    //
    // Subfolder of each site's uploads folder holding the compiled CSS (css/) and the compiled Twig
    // templates (twig/). 1.1.x used open_source_event_calendar_cache/, removed a week after the upgrade.
    //
    if (! defined('OSEC_FILE_CACHE_WP_UPLOAD_DIR')) {
        define('OSEC_FILE_CACHE_WP_UPLOAD_DIR', 'osec_cache/');
    }

    // =======================
    // = ENABLE FILE CACHE  ==
    // =======================
    //
    // Store the compiled CSS as a static file, served by the web server.
    // false: the CSS is kept in the object cache, APCu or the database and served by PHP through
    // ?osec-css-cache=. Twig templates are cached as files either way.
    // Takes effect at the next compile (Theme Options save).
    //
    if (! defined('OSEC_ENABLE_CACHE_FILE')) {
        define('OSEC_ENABLE_CACHE_FILE', true);
    }

    // ============================
    // = ENABLE TRANSIENT CACHE  ==
    // ============================
    //
    // Keep the compiled CSS in the persistent object cache (Redis, Memcached) as a site transient
    // when no cache folder is writable. Served by PHP through ?osec-css-cache=.
    // Without an object cache this has no effect.
    //
    if (! defined('OSEC_ENABLE_CACHE_TRANSIENT')) {
        define('OSEC_ENABLE_CACHE_TRANSIENT', true);
    }

    // =======================
    // = ENABLE ACPU CACHE  ==
    // =======================
    //
    // Keep the compiled CSS in APCu when no cache folder is writable and there is no persistent
    // object cache (Redis, Memcached), before the database.
    // Served by PHP through ?osec-css-cache=.
    //
    if (! defined('OSEC_ENABLE_CACHE_APCU')) {
        define('OSEC_ENABLE_CACHE_APCU', true);
    }

    // Defines amount of needed free memory to compile LESS files.
    if (! defined('OSEC_LESS_MIN_AVAIL_MEMORY')) {
        define('OSEC_LESS_MIN_AVAIL_MEMORY', '24M');
    }

    // Debug only: compile the CSS on every request and print it inline. Never on a live site.
    if (! defined('OSEC_PARSE_LESS_FILES_AT_EVERY_REQUEST')) {
        define('OSEC_PARSE_LESS_FILES_AT_EVERY_REQUEST', false);
    }

    // ================================================
    // = Force WordPress updates command link         =
    // ================================================
    if (! defined('OSEC_FORCE_UPDATES_URL')) {
        define(
            'OSEC_FORCE_UPDATES_URL',
            OSEC_ADMIN_BASE_URL . '&osec_force_updates=true'
        );
    }

    /**
     * This string in query indicates serialized variables.
     * @see \Osec\Http\Request\WordpressAdaptor.
     *
     * @replaces Ai1ec_Uri::DIRECTION_SEPARATOR
     */
    if (! defined('OSEC_URI_DIRECTION_SEPARATOR')) {
        define(
            'OSEC_URI_DIRECTION_SEPARATOR',
            '~'
        );
    }

    // ================================================
    // Uninstall Plugin Data, purge on Uninstall (Purge)
    //
    // Set to clean up DB and caches on plugin uninstall.
    // Some things might be left if you did SWITCH caches.
    // ================================================
    if (! defined('OSEC_UNINSTALL_PLUGIN_DATA')) {
        define('OSEC_UNINSTALL_PLUGIN_DATA', false);
    }

    /**
     * Shortcode.
     */
    if (! defined('OSEC_SHORTCODE')) {
        define(
            'OSEC_SHORTCODE',
            'osec'
        );
    }
    // Lets globalize Table names for now.
    if (! defined('OSEC_DB__EVENTS')) {
        define(
            'OSEC_DB__EVENTS',
            'osec_events'
        );
    }
    if (! defined('OSEC_DB__FEEDS')) {
        define(
            'OSEC_DB__FEEDS',
            'osec_event_feeds'
        );
    }
    if (! defined('OSEC_DB__INSTANCES')) {
        define(
            'OSEC_DB__INSTANCES',
            'osec_event_instances'
        );
    }
    if (! defined('OSEC_DB__META')) {
        define(
            'OSEC_DB__META',
            'osec_event_category_meta'
        );
    }

    /**
     * Define the timeframe for recurring events.
     *
     * Relative time frame.
     * Don't get excessive, it affects performance,
     * @see https://www.php.net/manual/en/datetime.formats.php#datetime.formats.relative
     */
    if (! defined('OSEC_REOCCURRENCE_TIMEFRAME')) {
        define(
            'OSEC_REOCCURRENCE_TIMEFRAME',
            '+ 3years'
        );
    }

    /**
     * Define the maximum number of instances one event may generate.
     *
     * The timeframe only bounds rules that name no end of their own, so this is
     * what limits a rule with a large COUNT or a far UNTIL. The default leaves
     * room above the daily series the timeframe allows (about 1100 instances for
     * `+ 3years`), which is roughly five and a half years of a daily event.
     */
    if (! defined('OSEC_REOCCURRENCE_MAX_INSTANCES')) {
        define(
            'OSEC_REOCCURRENCE_MAX_INSTANCES',
            2000
        );
    }

    /**
     * Define Excerpt length in words
     *
     * Applies to autogenerated, pre-more-tag-text and custom excerpts (when enabled).
     */
    if (! defined('OSEC_EXCERPT_LENGTH_WORDS')) {
        define(
            'OSEC_EXCERPT_LENGTH_WORDS',
            35
        );
    }

    /**
     * Leaflet version
     *
     * Bundled in public/js/external_libs/leaflet. Bump this, then run
     * bin/update-leaflet.sh to refresh the files.
     *
     * @see osec_leaflet_library_alter.
     */
    if (! defined('OSEC_LEAFLET_VERSION')) {
        define(
            'OSEC_LEAFLET_VERSION',
            '1.9.4'
        );
    }

    /**
     * Leaflet control geocoder version
     *
     * Bundled in public/js/external_libs/leaflet-control-geocoder. Bump this,
     * then run bin/update-leaflet.sh to refresh the files.
     *
     * @see osec_leaflet_geocoder_library_alter.
     */
    if (! defined('OSEC_LEAFLET_GEOCODER_VERSION')) {
        define(
            'OSEC_LEAFLET_GEOCODER_VERSION',
            '4.0.0'
        );
    }

    /**
     * Tom Select version
     *
     * Bundled in public/js/external_libs/tom-select (the calendar's category
     * and tag filters). Bump this, then run bin/update-tom-select.sh to
     * refresh the files.
     */
    if (! defined('OSEC_TOM_SELECT_VERSION')) {
        define(
            'OSEC_TOM_SELECT_VERSION',
            '2.7.0'
        );
    }

    /**
     * Legacy term arguments for the category and tag filters
     *
     * The calendar's filters are selects (taxonomy-filter-select.twig); they
     * print no link per term. Theme overrides of categories.twig / tags.twig
     * written for the former term lists may still print term.href (a link to
     * the calendar filtered by that term) and term.color (the colour swatch
     * markup). Building them costs a URL and a template render per term on
     * every view load, so they are only built when this is true.
     */
    if (! defined('OSEC_BUILD_LEGACY_TERM_ARGS')) {
        define('OSEC_BUILD_LEGACY_TERM_ARGS', false);
    }

    /**
     * Search threshold of the category and tag filters
     *
     * Up to this many terms (in use) per taxonomy, the filter lists them all
     * in the page and searches as you type in the browser. Above it, the page
     * holds only the selected terms, and the filter searches the server
     * (REST osec/v1/terms) as you type. 0 always lists all terms.
     */
    if (! defined('OSEC_TAXONOMY_FILTER_SEARCH_THRESHOLD')) {
        define('OSEC_TAXONOMY_FILTER_SEARCH_THRESHOLD', 300);
    }


    /**
     * Experimental.
     *
     * Define how address is saved/displayed after location search.
     * @see https://nominatim.org/release-docs/develop/api/Lookup/
     *
     * Comma separated keys of Nominatim's address object, in output order.
     * "a|b" takes the first key the result has: a street can be a "road",
     * but also a "square", "pedestrian" zone, "footway" or "path".
     *
     * E.g:
     *   separator, translating into a comma.
     *   ISO3166-2-lvl4: "DE-BE"
     *   amenity: "Berghain"
     *   road: "Am Wriezener Bahnhof"
     *   house_number: "65"
     *   postcode: "10243"
     *   city: "Berlin"
     *   quarter: "Andreasviertel"
     *   suburb: "Friedrichshain"
     *   state: "Bayern"
     *   borough: "Friedrichshain-Kreuzberg"
     *   country: "Deutschland"
     *   country_code: "de"
     */
    if (! defined('OSEC_GEOCODE_TO_ADDRESS_TEMPLATE')) {
        define(
            'OSEC_GEOCODE_TO_ADDRESS_TEMPLATE',
            'road|square|pedestrian|footway|path,house_number,separator,'
            . 'borough|suburb,separator,'
            . 'postcode,city|town|village|hamlet|municipality,separator,'
            . 'state,separator,country'
        );
    }

    //
    // Allow your users to keep te old calendar feed uri
    //
    // e.g. ?plugin=all-in-one-event-calendar&controller=ai1ec_exporter_controller&action=export_events&no_html=true
    //
    if (! defined('OSEC_LEGACY_FEED_URIS')) {
        define(
            'OSEC_LEGACY_FEED_URIS',
            false
        );
    }

    //
    // Fallback on serialized cost format.
    //
    // All in one used php serialize to store the cost fields in DB.
    // This has been migrated to Json for security considerations.
    // Enabling OSEC_LEGACY_COST_SERIALIZED will support the old data
    // format.
    //
    if (! defined('OSEC_LEGACY_COST_SERIALIZED')) {
        define('OSEC_LEGACY_COST_SERIALIZED', false);
    }
    // Defines if backward (<= 2.1.5) theme compatibility is enabled or not.
    if (defined('AI1EC_THEME_COMPATIBILITY_FER')) {
        throw new Exception('Backward compatibility to ali1ec (<= 2.1.5) is not supported.');
    }
}
