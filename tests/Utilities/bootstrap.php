<?php

/**
 * PHPUnit bootstrap file.
 */

// phpcs:disable PSR1.Files.SideEffects

use Osec\Cache\CachePath;

$osec_tests_dir = getenv('WP_TESTS_DIR');

if (! $osec_tests_dir) {
    $osec_tests_dir = rtrim(sys_get_temp_dir(), '/\\') . '/wordpress-tests-lib';
}

// Forward custom PHPUnit Polyfills configuration to PHPUnit bootstrap file.
$osec_phpunit_polyfills_path = getenv('WP_TESTS_PHPUNIT_POLYFILLS_PATH');
if (false !== $osec_phpunit_polyfills_path) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
    define('WP_TESTS_PHPUNIT_POLYFILLS_PATH', $osec_phpunit_polyfills_path);
}

if (! file_exists("{$osec_tests_dir}/includes/functions.php")) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo "Could not find {$osec_tests_dir}/includes/functions.php, have you run bin/install-wp-tests.sh ?" . PHP_EOL;
    exit(1);
}

// Give access to tests_add_filter() function.
require_once "{$osec_tests_dir}/includes/functions.php";

/**
 * Manually load the plugin being tested.
 */
function osec_manually_load_plugin()
{
    // The tests expect a site in Europe/Berlin. WordPress's test install has no zone name; OSEC up to 1.2.2 wrote
    // php.ini's zone (Europe/Berlin here and in CI) into it, 1.2.3 no longer does. A case with its own site
    // settings (OSEC_TEST_SITE_OPTIONS, below) keeps them.
    if (! getenv('OSEC_TEST_SITE_OPTIONS')) {
        update_option('timezone_string', 'Europe/Berlin');
    }

    // Emmulate DOCUMENT_ROOT.
    // ABSPATH is defined as sys_get_temp_dir()./wordpress/
    // $_SERVER['DOCUMENT_ROOT'] = '/var/www/html'; // <-- in ddev.
    $_SERVER['DOCUMENT_ROOT'] = untrailingslashit(realpath(ABSPATH));

    // The test site shares this plugin folder with the dev site. Keep the file cache out of the plugin's
    // cache/, which the dev site serves its CSS from; the bootstrap and tests empty and chmod this folder.
    define('OSEC_FILE_CACHE_DEFAULT_PATH', trailingslashit(realpath(ABSPATH)) . 'wp-content/osec-phpunit-cache/');
    wp_mkdir_p(OSEC_FILE_CACHE_DEFAULT_PATH);

    if (!defined('OSEC_TEST__PLUGIN_ROOT_PATH')) {
        // Go two dir levels up.
        define('OSEC_TEST__PLUGIN_ROOT_PATH', trailingslashit(realpath(dirname(__DIR__, 2))));
    }

    $plugin_file = OSEC_TEST__PLUGIN_ROOT_PATH . '/open-source-event-calendar.php';

    if (! file_exists($plugin_file)) {
        throw new Exception(
            esc_html(
                "Plugin \"{$plugin_file}\" not found."
            )
        );
    }

    require_once $plugin_file;

    // The plugin creates the app on 'init' (-100), as in production. Activate right after it.
    add_action('init', 'osec_activate_test_plugin', -99);
}

/**
 * Activate the plugin once the app exists.
 */
function osec_activate_test_plugin()
{
    osec_plugin_activate();
    // Now constants like OSEC_PLUGIN_NAME, OSEC_XYZ are available.

    // Reset path conditions.
    // Avoid problems in case tearDown() didn't run.
    // @see CacheFileTestBase.
    CachePath::clean_and_check_dir(OSEC_FILE_CACHE_DEFAULT_PATH);
    // wp_upload_dir() below needs nothing from wp-admin; load file.php for the tests that use its helpers.
    require_once ABSPATH . 'wp-admin/includes/file.php';
    $wp_upload = wp_upload_dir();
    if ($wp_upload['error']) {
        throw new Exception('Error WP upload Error');
    }
    CachePath::clean_and_check_dir($wp_upload['basedir'] . OSEC_FILE_CACHE_WP_UPLOAD_DIR);
}

/*
 * Site settings for one test case in its own process (see SiteTimezoneTest).
 *
 * OSEC reads the site time zone while WordPress loads, so a test body is too late to change it. A test run in a
 * separate process passes its settings in the environment variable OSEC_TEST_SITE_OPTIONS, JSON
 * {"options": {"<option>": <value>}, "ini": {"<php.ini setting>": "<value>"}}. Options become pre_option filters,
 * so the shared test database stays untouched. Writes to them are blocked and recorded in
 * $GLOBALS['osec_test_option_writes'], admin notices are recorded in $GLOBALS['osec_test_notices'] instead of stored.
 */
$osec_test_site = json_decode((string) getenv('OSEC_TEST_SITE_OPTIONS'), true);
if (is_array($osec_test_site)) {
    foreach ($osec_test_site['ini'] ?? [] as $osec_ini_name => $osec_ini_value) {
        ini_set($osec_ini_name, $osec_ini_value);
    }
    $GLOBALS['osec_test_option_writes'] = [];
    $GLOBALS['osec_test_notices']       = [];
    foreach ($osec_test_site['options'] ?? [] as $osec_option => $osec_value) {
        // Last word: WordPress filters pre_option_gmt_offset itself.
        tests_add_filter("pre_option_{$osec_option}", fn() => $osec_value, PHP_INT_MAX);
        tests_add_filter(
            "pre_update_option_{$osec_option}",
            function ($value, $old_value) use ($osec_option) {
                $GLOBALS['osec_test_option_writes'][$osec_option] = $value;
                return $old_value;
            },
            10,
            2
        );
    }
    tests_add_filter(
        'osec_admin_notification_pre_store',
        function ($pre, $message) {
            $GLOBALS['osec_test_notices'][] = $message;
            return true;
        },
        10,
        2
    );
}

tests_add_filter('muplugins_loaded', 'osec_manually_load_plugin');

// Start up the WP testing environment.
require "{$osec_tests_dir}/includes/bootstrap.php";
