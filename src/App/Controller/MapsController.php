<?php

namespace Osec\App\Controller;

use Osec\Bootstrap\OsecBaseClass;

/**
 * The class which handles ics feeds tab.
 *
 * @since      2.0
 *
 * @replaces Ai1ecIcsConnectorPlugin, Ai1ec_Connector_Plugin
 * @author     Time.ly Network Inc.
 */
class MapsController extends OsecBaseClass
{
    /**
     * Host of the public Nominatim service, used when no own service is set.
     */
    public const PUBLIC_NOMINATIM_HOST = 'nominatim.openstreetmap.org';

    protected $default_js_params = [
        'map_height'    => '20em',
        'map_max_zooom' => '19',
        'map_zoom'      => '16',
    ];

    public function register_assets()
    {
        if (! $this->app->settings->get('feature_event_location')) {
            return;
        }


        $this->default_js_params['map_height'] = $this->app->settings->get(
            'location_maps_map_height',
            $this->default_js_params
        );

        $this->register_leaflet();

        wp_register_script(
            'event-maps-common.js',
            OSEC_ADMIN_THEME_JS_URL . 'maps/event-maps-common.js',
            ['leaflet'],
            OSEC_VERSION,
            ['in_footer' => true]
        );

        if (is_admin()) {
            $this->register_leaflet_geocoder();

            wp_register_script(
                'admin-box-event-map.js',
                OSEC_ADMIN_THEME_JS_URL . 'maps/admin-box-event-map.js',
                [
                    'event-maps-common.js',
                    'leaflet-control-geocoder',
                ],
                OSEC_VERSION . time(),
                ['in_footer' => true]
            );

            // Limit the address search to the country of the site language (Nominatim countrycodes filters).
            $geocodingQueryParams = null;
            if ($this->app->settings->get('geo_region_biasing')) {
                $country = self::locale_country(get_locale());
                if (null !== $country) {
                    $geocodingQueryParams = ['countrycodes' => $country];
                }
            }
            $maps_backend_options = array_merge(
                $this->default_js_params,
                [
                    'geocoder_service_url' => self::sanitize_service_url(
                        (string) $this->app->settings->get('geocoder_service_url')
                    ),
                    'search_as_you_type' => $this->app->settings->get('geocoder_search_as_you_type') ? 1 : 0,
                    'suggest_timeout' => 1000,
                    'placeholder' => __('Search for location', 'open-source-event-calendar'),
                    'geocodingQueryParams' => $geocodingQueryParams,
                    'errorMessage' => __('Nothing found.', 'open-source-event-calendar'),
                    'geocode_to_address_template' => OSEC_GEOCODE_TO_ADDRESS_TEMPLATE,
                ]
            );

            /**
             * Alter Leaflet map options
             *
             * Lets you alter Leaflet map options on Event Edit.
             * You may change zoom levels, limit address search
             * by changing geocodingQueryParams and how address is converted from search result to Wp-form
             * (address_template). geocoder_service_url is the Nominatim-compatible service ('' = public
             * Nominatim), search_as_you_type (1/0) searches while typing instead of on Enter,
             * suggest_timeout is the pause in milliseconds after the last keystroke before that search
             * (default 1000: the public Nominatim allows at most one request per second; lower it only
             * for your own service).
             * Check out console.log(osec_leaflet_admin) at Event edit page.
             * @see: https://www.liedman.net/leaflet-control-geocoder/docs/interfaces/geocoders.NominatimOptions.html
             *
             * @since 1.1
             *
             * @param  array  $maps_backend_options  Javascript options for admin-box-event-map.js.
             */
            $maps_backend_options = apply_filters('osec_maps_backend_options_alter', $maps_backend_options);
            wp_localize_script('admin-box-event-map.js', 'osec_leaflet_admin', $maps_backend_options);
        } else {
            wp_enqueue_script(
                'event-map-public.js',
                OSEC_ADMIN_THEME_JS_URL . 'maps/event-map-public.js',
                ['event-maps-common.js'],
                OSEC_VERSION,
                ['in_footer' => true]
            );

            /**
             * Alter public Leaflet map options
             *
             * Lets you alter Leaflet map options on Event view.
             *
             * @since 1.1
             *
             * @param  array  $maps_backend_options  Javascript options event-map-public.js.
             */
            $maps_public_options = apply_filters('osec_maps_public_options_alter', $this->default_js_params);
            wp_localize_script('event-map-public.js', 'osec_leaflet', $maps_public_options);
        }
        wp_enqueue_style('leaflet-css');
    }

    protected function register_leaflet(): void
    {
        $leaflet = [
            'script' => OSEC_ADMIN_THEME_JS_URL . 'external_libs/leaflet/leaflet.js',
            'style'  => OSEC_ADMIN_THEME_JS_URL . 'external_libs/leaflet/leaflet.css',
        ];
        /**
         * Alter Leaflet Library.
         *
         * Leaflet is bundled in public/js/external_libs/leaflet; the version is
         * defined in OSEC_LEAFLET_VERSION. Use this filter to load it from a CDN
         * instead.
         *
         * Note: leaflet.css resolves the default marker icons relative to itself,
         * so a custom style URL needs a sibling images/ directory.
         *
         * @since 1.1
         *
         * @param  array  $leaflet Osec leaflet urls.
         *
         */
        $leaflet = apply_filters('osec_leaflet_library_alter', $leaflet);
        wp_register_script(
            'leaflet',
            $leaflet['script'],
            [],
            OSEC_LEAFLET_VERSION,
            ['in_footer' => true]
        );
        wp_register_style(
            'leaflet-css',
            $leaflet['style'],
            [],
            OSEC_LEAFLET_VERSION
        );
    }

    protected function register_leaflet_geocoder(): void
    {
        $leaflet_geocoder = [
            'script' => OSEC_ADMIN_THEME_JS_URL
                . 'external_libs/leaflet-control-geocoder/Control.Geocoder.js',
            'style'  => OSEC_ADMIN_THEME_CSS_URL . 'control-geocoder.css',
        ];
        /**
         * Alter Leaflet geocoder library (leaflet-control-geocoder)
         *
         * The library is bundled in public/js/external_libs/leaflet-control-geocoder;
         * the version is defined in OSEC_LEAFLET_GEOCODER_VERSION.
         *
         * @since 1.1
         *
         * @param  array  $leaflet Osec leaflet urls.
         *
         */
        $leaflet_geocoder = apply_filters('osec_leaflet_geocoder_library_alter', $leaflet_geocoder);

        wp_register_script(
            'leaflet-control-geocoder',
            $leaflet_geocoder['script'],
            ['leaflet'],
            OSEC_LEAFLET_GEOCODER_VERSION,
            ['in_footer' => true]
        );

        // Adopted custom styles
        // @see https://unpkg.com/leaflet-control-geocoder@4.0.0/dist/Control.Geocoder.css
        wp_enqueue_style(
            'control-geocoder.css',
            $leaflet_geocoder['style'],
            [],
            OSEC_VERSION,
        );
    }

    /**
     * The country of a WordPress locale, to limit the geocoder's search to it (countrycodes).
     *
     * Only a two-letter region counts (de_DE, de_DE_formal, pt_PT_ao90). A locale without one (ca, ja)
     * or with a numeric region (es_419) gives null: the language code is not a country (ca is Canada).
     *
     * @param  string  $locale  WordPress locale, e.g. get_locale().
     *
     * @return string|null Lowercase ISO 3166-1 alpha-2 code, or null for no limit.
     */
    public static function locale_country(string $locale): ?string
    {
        $parts = explode('_', $locale);
        if (isset($parts[1]) && preg_match('/^[A-Za-z]{2}$/', $parts[1])) {
            return strtolower($parts[1]);
        }

        return null;
    }

    /**
     * Cleans the address search service URL setting.
     *
     * The URL is called from the editor's browser, so only https is accepted. A trailing slash is added,
     * because the geocoder appends the endpoint ("search") to it.
     *
     * @param  string  $url  Setting value.
     *
     * @return string Clean URL, or '' (public Nominatim) when empty or invalid.
     */
    public static function sanitize_service_url(string $url): string
    {
        $url = trim($url);
        if ('' === $url) {
            return '';
        }
        $clean = esc_url_raw($url, ['https']);
        if ('' === $clean || ! wp_parse_url($clean, PHP_URL_HOST)) {
            return '';
        }

        return trailingslashit($clean);
    }

    /**
     * Checks that a service URL answers like a Nominatim search API.
     *
     * Sends one search, as the event editor does ("search?q=…&format=json"), and expects a JSON list of places.
     * An empty list is fine (a regional instance may know no "Berlin"). Uses the normal WordPress HTTP API, not
     * the "safe" variant: an own service in the intranet is valid, and only admins can set this URL.
     *
     * @param  string  $url  Clean service URL with trailing slash (sanitize_service_url()).
     *
     * @return string|null Why the service is not a Nominatim search API (translated, not escaped), or null if it is.
     */
    public static function nominatim_api_error(string $url): ?string
    {
        $response = wp_remote_get(
            $url . 'search?' . http_build_query(
                [
                    'q'      => 'Berlin',
                    'format' => 'json',
                    'limit'  => 1,
                ]
            ),
            [
                'timeout'     => 5,
                'redirection' => 2,
                'headers'     => ['Accept' => 'application/json'],
            ]
        );
        if (is_wp_error($response)) {
            return sprintf(
                /* translators: %s: error message of the HTTP request */
                __('the service could not be reached (%s)', 'open-source-event-calendar'),
                $response->get_error_message()
            );
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if (200 !== $code) {
            return sprintf(
                /* translators: %d: HTTP status code */
                __('the search answered with HTTP status %d', 'open-source-event-calendar'),
                $code
            );
        }
        $places = json_decode(wp_remote_retrieve_body($response), true);
        if (
            ! is_array($places)
            || ! array_is_list($places)
            || ( [] !== $places && ! isset($places[0]['lat'], $places[0]['lon']) )
        ) {
            return __('the search did not answer with a list of places', 'open-source-event-calendar');
        }

        return null;
    }

    /**
     * Whether a service URL setting means the public Nominatim service.
     *
     * @param  string  $url  Setting value ('' = default).
     *
     * @return bool
     */
    public static function is_public_nominatim(string $url): bool
    {
        $clean = self::sanitize_service_url($url);

        return '' === $clean || self::PUBLIC_NOMINATIM_HOST === strtolower((string) wp_parse_url($clean, PHP_URL_HOST));
    }
}
