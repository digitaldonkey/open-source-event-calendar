<?php

namespace Osec\Tests\Unit\View;

use Osec\Tests\Utilities\HtmlAssertTrait;
use Osec\Tests\Utilities\TestBase;

/**
 * T15: the shortcode's output goes through wp_kses() with KsesHelper::allowed_html_frontend(). The agenda's first page,
 * with no earlier events, renders the previous-page link as a disabled <button>; its disabled attribute (plana styles
 * the disabled state through [disabled]) and its accessible name must survive the filter. Before the fix the browser
 * showed its default 3D button and screen readers no name.
 *
 * @group kses
 */
class ShortcodePaginationKsesTest extends TestBase
{
    use HtmlAssertTrait;

    public function test_disabled_previous_page_button_keeps_its_attributes()
    {
        $this->go_to(get_permalink(self::factory()->post->create(['post_type' => 'page'])));

        $html = do_shortcode('[osec view="agenda"]');

        $button = $this->tag_attributes($html, 'button', 'ai1ec-prev-page');
        $this->assertNotNull($button, 'previous page button');
        $this->assertArrayHasKey('disabled', $button);
        $this->assertSame('Previous page', $button['aria-label']);
    }
}
