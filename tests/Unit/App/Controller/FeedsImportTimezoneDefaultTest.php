<?php

namespace Osec\Tests\Unit\App\Controller;

use Osec\App\Controller\FeedsController;
use Osec\Tests\Utilities\TestBase;
use Osec\Theme\ThemeLoader;

/**
 * "Assign default time zone to events in UTC" is on for new feeds, and its tooltip says what it does.
 *
 * @group feeds
 */
class FeedsImportTimezoneDefaultTest extends TestBase
{
    /**
     * Renders the "add feed" form with the shared feed page texts.
     *
     * @return string Form HTML.
     */
    private function render_form(): string
    {
        global $osec_app;

        return ThemeLoader::factory($osec_app)
            ->get_file('admin_page_feeds.twig', FeedsController::merge_commom_vars(['id' => 'ics']), true)
            ->get_content();
    }

    public function test_new_feed_form_has_the_setting_checked()
    {
        $html = $this->render_form();

        $this->assertMatchesRegularExpression('/<input[^>]*id="osec_feed_import_timezone"[^>]*\schecked[\s>]/', $html);
    }

    public function test_tooltip_is_one_line_and_names_the_feed_time_zone()
    {
        $info = FeedsController::merge_commom_vars([])['feed_import_timezone_info'];

        $this->assertStringContainsString('X-WR-TIMEZONE', $info);
        $this->assertStringNotContainsString("\n", $info);
        $this->assertStringNotContainsString('  ', $info);
    }
}
