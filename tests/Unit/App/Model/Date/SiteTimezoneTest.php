<?php

namespace Osec\Tests\Unit\App\Model\Date;

use Osec\App\Model\Date\Timezones;
use Osec\Tests\Utilities\TestBase;
use PHPUnit\Framework\TestResult;

/**
 * The site's default time zone, each case in its own PHP process, like its own request.
 *
 * OSEC reads the time zone while WordPress loads, so the settings of a case are passed to its process through
 * OSEC_TEST_SITE_OPTIONS and applied by tests/Utilities/bootstrap.php before WordPress loads.
 *
 * From 1.0.7 to 1.2.2 a site without a zone name, or set to UTC, got php.ini's zone written into its
 * timezone_string ("OSEC fixed your site's timezone"), so "UTC+10" turned into the server's zone on the next
 * request. OSEC never writes the setting now: a site with a fixed offset runs in UTC, and the notice names the
 * offset and asks for a city or UTC. The notice is stored only when admin notices are shown, never while loading.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 * @group date
 */
class SiteTimezoneTest extends TestBase
{
    /**
     * Site settings, php.ini settings, expected default zone, the notice the admin gets (null: none).
     *
     * @return array<string, array{0: array, 1: array, 2: string, 3: ?string}>
     */
    public function sites(): array
    {
        $php_ini = ['date.timezone' => 'America/New_York'];

        return [
            'city'                => [['timezone_string' => 'America/Chicago'], $php_ini, 'America/Chicago', null],
            'UTC selected'        => [['timezone_string' => 'UTC'], $php_ini, 'UTC', null],
            'old zone name'       => [['timezone_string' => 'Asia/Calcutta'], $php_ini, 'Asia/Calcutta', null],
            'UTC+0'               => [
                ['timezone_string' => '', 'gmt_offset' => 0],
                $php_ini,
                'UTC',
                'Your site timezone is a fixed offset (UTC+00:00).',
            ],
            'UTC+5:30'            => [
                ['timezone_string' => '', 'gmt_offset' => 5.5],
                $php_ini,
                'UTC',
                'Your site timezone is a fixed offset (UTC+05:30).',
            ],
            'UTC-5'               => [
                ['timezone_string' => '', 'gmt_offset' => -5],
                $php_ini,
                'UTC',
                'Your site timezone is a fixed offset (UTC-05:00).',
            ],
            'UTC+10, php.ini UTC' => [
                ['timezone_string' => '', 'gmt_offset' => 10],
                ['date.timezone' => 'UTC'],
                'UTC',
                'Your site timezone is a fixed offset (UTC+10:00).',
            ],
        ];
    }

    /**
     * Hands this case's settings to its child process, which inherits the environment.
     *
     * Runs in the parent process before the child starts (and again, harmlessly, in the child).
     *
     * @param  TestResult|null  $result  Result collector.
     *
     * @return TestResult
     */
    public function run(?TestResult $result = null): TestResult
    {
        $data = $this->getProvidedData();
        putenv('OSEC_TEST_SITE_OPTIONS=' . json_encode(['options' => $data[0] ?? [], 'ini' => $data[1] ?? []]));
        try {
            return parent::run($result);
        } finally {
            putenv('OSEC_TEST_SITE_OPTIONS');
        }
    }

    /**
     * @dataProvider sites
     */
    public function test_site_timezone(array $options, array $ini, string $expected, ?string $notice): void
    {
        global $osec_app;

        $timezones = Timezones::factory($osec_app);
        $this->assertSame($expected, $timezones->get_default_timezone());
        $this->assertSame([], $GLOBALS['osec_test_option_writes'], 'OSEC must not change the site settings.');
        // Loading stores no notice: on saving the settings form it would name the old setting on the next page.
        $this->assertSame([], $GLOBALS['osec_test_notices']);

        // Not for users who cannot change the setting, not on screens where the notice does not show.
        set_current_screen('options-general');
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $timezones->notify_fixed_offset();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        set_current_screen('upload');
        $timezones->notify_fixed_offset();
        $this->assertSame([], $GLOBALS['osec_test_notices']);

        // As on admin_notices on Settings > General, right before the notices are shown.
        set_current_screen('options-general');
        $timezones->notify_fixed_offset();
        $notices = implode("\n", $GLOBALS['osec_test_notices']);
        if ($notice) {
            $this->assertStringContainsString($notice, $notices);
            $this->assertStringContainsString('uses UTC for all events instead', $notices);
        } else {
            $this->assertStringNotContainsString('uses UTC', $notices);
        }
        $this->assertStringNotContainsString('fixed your site', $notices);
    }
}
