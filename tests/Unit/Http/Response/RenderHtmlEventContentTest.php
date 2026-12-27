<?php

namespace Osec\Tests\Unit\Http\Response;

use Osec\App\View\Event\EventSingleView;
use Osec\Http\Response\RenderHtml;
use Osec\Tests\Utilities\TestBase;

/**
 * Event details go into the event's own content only, once (#92).
 *
 * Page builders (Avada) filter the_content for header, title bar and footer sections on an event page.
 *
 * @group osec
 */
class RenderHtmlEventContentTest extends TestBase
{
    private int $event_id;
    private int $other_id;

    public function set_up()
    {
        global $osec_app;

        parent::set_up();
        $osec_app->settings->set('skip_in_the_loop_check', false);
        $this->event_id = self::factory()->post->create([
            'post_type'    => OSEC_POST_TYPE,
            'post_content' => 'EVENT_BODY',
        ]);
        $this->other_id = self::factory()->post->create([
            'post_type'    => 'page',
            'post_content' => 'LAYOUT',
        ]);
        $this->go_to(get_permalink($this->event_id));
        (new RenderHtml($osec_app))->render(['data' => 'DETAILS|', 'is_event' => true, 'footer' => '|FOOTER']);
    }

    public function tear_down()
    {
        global $osec_app;

        $osec_app->settings->set('skip_in_the_loop_check', false);
        parent::tear_down();
    }

    public function test_main_loop_gets_details_once()
    {
        $this->assertTrue(is_singular(OSEC_POST_TYPE));
        $out = '';
        while (have_posts()) {
            the_post();
            $out = apply_filters('the_content', 'BODY');
        }
        $this->assertSame(1, substr_count($out, 'DETAILS|'));
        $this->assertStringContainsString('BODY', $out);
        $this->assertStringContainsString('|FOOTER', $out);
    }

    public function test_layout_before_the_loop_is_unchanged()
    {
        $out = apply_filters('the_content', 'LAYOUT');
        $this->assertStringNotContainsString('DETAILS', $out);
    }

    public function test_layout_after_the_loop_is_unchanged()
    {
        while (have_posts()) {
            the_post();
        }
        $out = apply_filters('the_content', 'LAYOUT');
        $this->assertStringNotContainsString('DETAILS', $out);
    }

    public function test_other_post_inside_the_loop_is_unchanged()
    {
        $out = '';
        while (have_posts()) {
            the_post();
            $GLOBALS['post'] = get_post($this->other_id);
            setup_postdata($GLOBALS['post']);
            $out = apply_filters('the_content', 'LAYOUT');
        }
        $this->assertStringNotContainsString('DETAILS', $out);
    }

    /**
     * Themes that call the_content() outside The Loop rely on "Skip in_the_loop() check".
     */
    public function test_outside_the_loop_with_skip_setting_gets_details()
    {
        global $osec_app;

        $osec_app->settings->set('skip_in_the_loop_check', true);
        $out = apply_filters('the_content', 'BODY');
        $this->assertSame(1, substr_count($out, 'DETAILS|'));
    }

    public function test_description_wraps_only_the_event_content()
    {
        global $osec_app;

        EventSingleView::factory($osec_app)->add_actions();
        $event = $other = '';
        while (have_posts()) {
            the_post();
            $event = apply_filters('the_content', 'BODY');
            $GLOBALS['post'] = get_post($this->other_id);
            setup_postdata($GLOBALS['post']);
            $other = apply_filters('the_content', 'LAYOUT');
        }
        $this->assertStringContainsString('itemprop="description"', $event);
        $this->assertStringNotContainsString('itemprop="description"', $other);
    }
}
