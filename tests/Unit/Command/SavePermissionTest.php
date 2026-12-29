<?php

namespace Osec\Tests\Unit\Command;

use Osec\App\Model\Notifications\NotificationAdmin;
use Osec\App\View\Admin\AdminPageSettings;
use Osec\App\View\Admin\AdminPageThemeOptions;
use Osec\Command\SaveSettings;
use Osec\Command\SaveThemeOptions;
use Osec\Http\Request\RequestParser;
use Osec\Tests\Utilities\TestBase;
use WPDieException;

/**
 * Only users with manage_osec_options may save the settings and theme options screens.
 *
 * A valid nonce alone is not enough: it shows the request came from the form, not that the user may submit it.
 * Editors get every event capability but not manage_osec_options, so they are the user who must be stopped.
 *
 * @group settings
 * @group request
 */
class SavePermissionTest extends TestBase
{
    /**
     * Outgoing HTTP requests seen during a test.
     */
    private int $http_requests = 0;

    /**
     * Setting values before the test: a save without the form's checkboxes turns them off, and the Settings object
     * outlives the DB rollback.
     */
    private array $saved = [];

    public function set_up()
    {
        global $osec_app;

        parent::set_up();
        $this->saved = array_map(fn($option) => $option['value'] ?? null, $osec_app->settings->get_options());
        $this->http_requests = 0;
        add_filter('pre_http_request', [$this, 'count_http_request'], 10, 3);
    }

    public function tear_down()
    {
        global $osec_app;

        foreach ($this->saved as $name => $value) {
            $osec_app->settings->set($name, $value);
        }
        $osec_app->options->delete(NotificationAdmin::OPTION_KEY);
        remove_filter('pre_http_request', [$this, 'count_http_request'], 10);
        $_REQUEST = [];
        $_POST    = [];
        parent::tear_down();
    }

    /**
     * Counts an outgoing request and answers it, so no test reaches the network.
     *
     * @param  false|array  $pre  Short-circuit value.
     * @param  array  $args  Request arguments.
     * @param  string  $url  Request URL.
     *
     * @return array Empty 404 response.
     */
    public function count_http_request($pre, $args, $url): array
    {
        ++$this->http_requests;

        return ['response' => ['code' => 404, 'message' => 'Not Found'], 'body' => '', 'headers' => [], 'cookies' => []];
    }

    public function test_editor_cannot_save_settings()
    {
        global $osec_app;

        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $before   = $osec_app->settings->get('calendar_css_selector');
        $_REQUEST = wp_slash([
            AdminPageSettings::$NONCE['nonce_name'] => wp_create_nonce(AdminPageSettings::$NONCE['action']),
            'calendar_css_selector'                 => '#changed-by-editor',
            'geocoder_service_url'                  => 'https://nominatim.example.org/',
        ]);

        try {
            (new SaveSettings($osec_app, RequestParser::factory($osec_app), AdminPageSettings::$NONCE))->do_execute();
            $this->fail('An editor saved the settings.');
        } catch (WPDieException $exception) {
            $this->assertStringContainsString('not allowed', $exception->getMessage());
        }
        $this->assertSame($before, $osec_app->settings->get('calendar_css_selector'), 'setting unchanged');
        $this->assertSame(0, $this->http_requests, 'no test request to the entered service URL');
    }

    public function test_editor_cannot_save_theme_options()
    {
        global $osec_app;

        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $_POST    = wp_slash([
            AdminPageThemeOptions::$NONCE['nonce_name'] => wp_create_nonce(AdminPageThemeOptions::$NONCE['action']),
        ]);
        $_REQUEST = $_POST;

        $this->expectException(WPDieException::class);
        $this->expectExceptionMessageMatches('/not allowed/');
        (new SaveThemeOptions($osec_app, RequestParser::factory($osec_app), AdminPageThemeOptions::$NONCE))->do_execute();
    }

    public function test_administrator_passes_the_check()
    {
        global $osec_app;

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $_REQUEST = wp_slash([
            AdminPageSettings::$NONCE['nonce_name'] => wp_create_nonce(AdminPageSettings::$NONCE['action']),
            'calendar_css_selector'                 => '#saved-by-admin',
        ]);

        (new SaveSettings($osec_app, RequestParser::factory($osec_app), AdminPageSettings::$NONCE))->do_execute();

        $this->assertSame('#saved-by-admin', $osec_app->settings->get('calendar_css_selector'));
    }
}
