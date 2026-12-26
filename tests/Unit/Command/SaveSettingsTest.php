<?php

namespace Osec\Tests\Unit\Command;

use Osec\App\Model\Notifications\NotificationAdmin;
use Osec\App\View\Admin\AdminPageSettings;
use Osec\Command\SaveSettings;
use Osec\Http\Request\RequestParser;
use Osec\Tests\Utilities\TestBase;

/**
 * Settings are saved as submitted: unslashed once, textareas keep line breaks.
 *
 * @group settings
 * @group request
 */
class SaveSettingsTest extends TestBase
{
    /**
     * Setting values before the test. A save without view checkboxes disables
     * every view, and the Settings object outlives the DB rollback.
     */
    private array $saved = [];

    public function set_up()
    {
        global $osec_app;

        parent::set_up();
        $this->saved = array_map(fn($option) => $option['value'] ?? null, $osec_app->settings->get_options());
    }

    public function tear_down()
    {
        global $osec_app;

        $_REQUEST = [];
        $osec_app->options->delete(NotificationAdmin::OPTION_KEY);
        foreach ($this->saved as $name => $value) {
            $osec_app->settings->set($name, $value);
        }
        parent::tear_down();
    }

    public function test_backslashes_and_line_breaks_survive()
    {
        global $osec_app;

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $_REQUEST = wp_slash([
            AdminPageSettings::$NONCE['nonce_name'] => wp_create_nonce(key([AdminPageSettings::$NONCE['action'] => 1])),
            'calendar_css_selector'                 => '#main\:content',
            'edit_robots_txt'                       => "User-agent: *\nDisallow: /x",
        ]);

        SaveSettings::factory(
            $osec_app,
            RequestParser::factory($osec_app),
            AdminPageSettings::$NONCE
        )->do_execute();

        $this->assertSame('#main\:content', $osec_app->settings->get('calendar_css_selector'));
        $this->assertSame("User-agent: *\nDisallow: /x", $osec_app->settings->get('edit_robots_txt'));
    }

    /**
     * Saves the settings screen with the given fields.
     */
    private function save(array $fields): void
    {
        global $osec_app;

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $_REQUEST = wp_slash([
            AdminPageSettings::$NONCE['nonce_name'] => wp_create_nonce(key([AdminPageSettings::$NONCE['action'] => 1])),
        ] + $fields);
        (new SaveSettings($osec_app, RequestParser::factory($osec_app), AdminPageSettings::$NONCE))->do_execute();
    }

    /**
     * Messages stored for the admin notice.
     */
    private function notices(): string
    {
        global $osec_app;

        $stored = $osec_app->options->get(NotificationAdmin::OPTION_KEY, []);

        return implode(' ', array_column($stored['_messages'] ?? [], 'message'));
    }

    public function test_geocoder_defaults()
    {
        global $osec_app;

        $this->assertSame('', $osec_app->settings->get('geocoder_service_url'));
        $this->assertFalse($osec_app->settings->get('geocoder_search_as_you_type'));
        $this->assertNull($osec_app->settings->get('disable_autocompletion'), 'removed setting');
    }

    public function test_own_service_saved_with_trailing_slash()
    {
        global $osec_app;

        $this->save([
            'geocoder_service_url'        => 'https://geo.example.org/nominatim',
            'geocoder_search_as_you_type' => '1',
        ]);
        $this->assertSame('https://geo.example.org/nominatim/', $osec_app->settings->get('geocoder_service_url'));
        $this->assertTrue($osec_app->settings->get('geocoder_search_as_you_type'));
        $this->assertStringNotContainsString('address search', $this->notices());
        $this->assertStringNotContainsString('typing', $this->notices());
    }

    public function test_invalid_service_url_falls_back_with_notice()
    {
        global $osec_app;

        $this->save(['geocoder_service_url' => 'http://geo.example.org/']);
        $this->assertSame('', $osec_app->settings->get('geocoder_service_url'));
        $this->assertStringContainsString('must be an https URL', $this->notices());
    }

    public function test_search_as_you_type_on_public_nominatim_is_kept_with_warning()
    {
        global $osec_app;

        $this->save(['geocoder_service_url' => '', 'geocoder_search_as_you_type' => '1']);
        $this->assertTrue($osec_app->settings->get('geocoder_search_as_you_type'));
        $this->assertStringContainsString('usage policy forbids this', $this->notices());
    }
}
