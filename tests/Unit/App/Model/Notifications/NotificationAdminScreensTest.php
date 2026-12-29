<?php

namespace Osec\Tests\Unit\App\Model\Notifications;

use Osec\App\Model\Notifications\NotificationAdmin;
use Osec\Tests\Utilities\TestBase;

/**
 * Which wp-admin screens show a notice of which importance (NotificationAdmin::are_notices_available()).
 *
 * Importance 2 also shows on Settings > General, where the site timezone is set: the fixed-offset notice of
 * Timezones::get_default_timezone() belongs there.
 *
 * @group notifications
 */
class NotificationAdminScreensTest extends TestBase
{
    public function tear_down()
    {
        $GLOBALS['current_screen'] = null;
        parent::tear_down();
    }

    /**
     * Screen id, importance, whether the notice shows.
     *
     * @return array<string, array{0: string, 1: int, 2: bool}>
     */
    public function screens(): array
    {
        return [
            'Settings > General, importance 2' => ['options-general', 2, true],
            'Settings > General, importance 1' => ['options-general', 1, false],
            'Settings > General, importance 0' => ['options-general', 0, false],
            'Dashboard, importance 2'          => ['dashboard', 2, true],
            'Dashboard, importance 1'          => ['dashboard', 1, false],
            'Plugins, importance 1'            => ['plugins', 1, true],
            'Plugins, importance 0'            => ['plugins', 0, false],
            'Media, importance 2'              => ['upload', 2, false],
        ];
    }

    /**
     * @dataProvider screens
     */
    public function test_notice_shows_on_screen(string $screen, int $importance, bool $shows): void
    {
        global $osec_app;

        set_current_screen($screen);
        $this->assertSame($shows, NotificationAdmin::factory($osec_app)->are_notices_available($importance));
    }
}
