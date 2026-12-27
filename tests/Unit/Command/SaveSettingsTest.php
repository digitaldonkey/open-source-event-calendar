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

    /**
     * Notice class of the first stored message containing the text, or null.
     */
    private function notice_class(string $text): ?string
    {
        global $osec_app;

        $stored = $osec_app->options->get(NotificationAdmin::OPTION_KEY, []);
        foreach ($stored['_messages'] ?? [] as $entity) {
            if (str_contains($entity['message'], $text)) {
                return $entity['class'];
            }
        }

        return null;
    }

    public function test_save_is_confirmed_before_other_notices()
    {
        global $osec_app;

        $this->save(['geocoder_service_url' => '', 'geocoder_search_as_you_type' => '1']);
        $this->assertSame('notice notice-success is-dismissible', $this->notice_class('Settings saved.'));
        $messages = array_values($osec_app->options->get(NotificationAdmin::OPTION_KEY, [])['_messages']);
        $saved    = array_search('Settings saved.', array_map(fn($m) => wp_strip_all_tags($m['message']), $messages), true);
        $warning  = array_search(true, array_map(fn($m) => str_contains($m['message'], 'usage policy'), $messages), true);
        $this->assertLessThan($warning, $saved, 'saved notice first');
    }

    /**
     * Fakes the address search service: every HTTP request gets this body and status. Returns the request log.
     */
    private function fake_service(string $body, int $code = 200): \ArrayObject
    {
        $requested = new \ArrayObject();
        add_filter(
            'pre_http_request',
            function ($pre, $args, $url) use ($body, $code, $requested) {
                $requested[] = $url;

                return [
                    'headers'  => [],
                    'body'     => $body,
                    'response' => ['code' => $code, 'message' => ''],
                    'cookies'  => [],
                ];
            },
            10,
            3
        );

        return $requested;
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

        $requested = $this->fake_service('[{"lat":"52.5","lon":"13.4"}]');
        $this->save([
            'geocoder_service_url'        => 'https://geo.example.org/nominatim',
            'geocoder_search_as_you_type' => '1',
        ]);
        $this->assertSame('https://geo.example.org/nominatim/', $osec_app->settings->get('geocoder_service_url'));
        $this->assertTrue($osec_app->settings->get('geocoder_search_as_you_type'));
        $this->assertStringNotContainsString('address search', $this->notices());
        $this->assertStringNotContainsString('typing', $this->notices());
        $this->assertSame(['https://geo.example.org/nominatim/search?q=Berlin&format=json&limit=1'], (array) $requested);
    }

    public function test_service_that_is_not_nominatim_saves_nothing()
    {
        global $osec_app;

        $this->fake_service('<html>Example Domain</html>');
        $this->save([
            'geocoder_service_url'  => 'https://example.org/',
            'calendar_css_selector' => '#changed',
        ]);
        $this->assertSame('', $osec_app->settings->get('geocoder_service_url'));
        $this->assertNotSame('#changed', $osec_app->settings->get('calendar_css_selector'), 'other fields not saved');
        $this->assertSame('notice notice-error is-dismissible', $this->notice_class('is not a Nominatim search API'));
        $this->assertStringContainsString('https://example.org/', $this->notices());
        $this->assertNull($this->notice_class('Settings saved.'));
    }

    public function test_unchanged_or_public_service_is_not_requested()
    {
        global $osec_app;

        $this->fake_service('[]');
        $this->save(['geocoder_service_url' => 'https://geo.example.org/']);

        // The service is down now: saving other settings must still work.
        $requested = $this->fake_service('', 503);
        $this->save(['geocoder_service_url' => 'https://geo.example.org/', 'calendar_css_selector' => '#kept']);
        $this->assertSame('#kept', $osec_app->settings->get('calendar_css_selector'));

        $this->save(['geocoder_service_url' => 'https://nominatim.openstreetmap.org/']);
        $this->assertSame('https://nominatim.openstreetmap.org/', $osec_app->settings->get('geocoder_service_url'));
        $this->assertSame([], (array) $requested, 'no request for an unchanged or the public service');
    }

    public static function invalid_service_url_provider(): array
    {
        return [
            'http'       => ['http://geo.example.org/'],
            'ftp'        => ['ftp://geo.example.org/'],
            'javascript' => ['javascript:alert(1)'],
        ];
    }

    /**
     * @dataProvider invalid_service_url_provider
     */
    public function test_invalid_service_url_saves_nothing(string $url)
    {
        global $osec_app;

        $this->fake_service('[]');
        $this->save(['geocoder_service_url' => 'https://old.example.org/']);
        $osec_app->options->delete(NotificationAdmin::OPTION_KEY);

        $this->save([
            'geocoder_service_url'        => $url,
            'geocoder_search_as_you_type' => '1',
            'calendar_css_selector'       => '#changed',
        ]);
        $this->assertSame('https://old.example.org/', $osec_app->settings->get('geocoder_service_url'));
        $this->assertFalse($osec_app->settings->get('geocoder_search_as_you_type'), 'other fields not saved');
        $this->assertNotSame('#changed', $osec_app->settings->get('calendar_css_selector'), 'other fields not saved');
        $this->assertSame('notice notice-error is-dismissible', $this->notice_class('Settings not saved'));
        $this->assertNull($this->notice_class('Settings saved.'));
    }

    public function test_search_as_you_type_on_public_nominatim_is_kept_with_warning()
    {
        global $osec_app;

        $this->save(['geocoder_service_url' => '', 'geocoder_search_as_you_type' => '1']);
        $this->assertTrue($osec_app->settings->get('geocoder_search_as_you_type'));
        $this->assertStringContainsString('usage policy forbids this', $this->notices());
        $this->assertSame('notice notice-warning is-dismissible', $this->notice_class('usage policy'), 'saved anyway: warning');
        $this->assertMatchesRegularExpression('#<a href="[^"]+\#geocoder_search_as_you_type">Search addresses while typing</a>#', $this->notices());
        $this->assertMatchesRegularExpression('#<a href="[^"]+\#geocoder_service_url">your own address search\s+service</a>#', $this->notices());
    }
}
