<?php

namespace Osec\App\View;

use Osec\Bootstrap\OsecBaseClass;

/**
 * KsesHelper
 *
 * WordPress made output escaping mandatory for new plugins.
 * @see WordPress.Security.EscapeOutput.OutputNotEscaped
 *
 * The appropriate output filter set for wp_kses_allowed_html was
 * "build at the frontend" with some Helper. See below.
 *
 * @see https://developer.wordpress.org/reference/functions/wp_kses_allowed_html
 * A widget that displays the next X upcoming events (similar to Agenda view).
 *
 * @replaces Ai1ec_View_Admin_Widget
 */
class KsesHelper extends OsecBaseClass
{
    /**
     * Allowed HTML by list name, for the Twig filter `kses('<name>')`.
     *
     * @throws \InvalidArgumentException On an unknown list name.
     */
    public function allowed_html(string $name): array
    {
        return match ($name) {
            'basic' => $this->allowed_html_basic(),
            default => throw new \InvalidArgumentException(esc_html('Unknown kses list: ' . $name)),
        };
    }

    /**
     * Text formatting and links, e.g. admin notices.
     */
    public function allowed_html_basic(): array
    {
        return [
            'a'      => [
                'class' => true,
                'href'  => true,
                'title' => true,
            ],
            'b'      => [],
            'br'     => [],
            'code'   => [],
            'em'     => [],
            'i'      => [],
            'p'      => [],
            'pre'    => [],
            'strong' => [],
        ];
    }

    public function allowed_html_inline(): array
    {
        /**
         * Alter allowed HTML tags and properties on inlined rendering.
         *
         * @since 1.0
         *
         * @param  array  $frontend
         */
        return apply_filters(
            'osec_kses_allowed_html_inline',
            wp_kses_allowed_html('data')
        );
    }

    public function allowed_html_frontend(): array
    {
        static $frontend = null;
        if (null === $frontend) {
            $frontend = [
                'div'    => [
                    'id'          => true,
                    'class'       => true,
                    'data-*'      => true,
                    'style'       => true,
                    'itemprop'    => true,
                    'itemscope'   => true,
                    'itemtype'    => true,
                    'tabindex'    => true,
                    'content'     => true,
                    'hidden'      => true,
                ],
                'a'      => [
                    'class'               => true,
                    'data-*'           => true,
                    'href'                => true,
                    'id'                  => true,
                    // nofollow on the event term links (event-categories.twig, event-tags.twig).
                    'rel'                 => true,
                    // Filter toggles (vortex categories.twig, tags.twig).
                    'role'                => true,
                    'tabindex'            => true,
                    'aria-haspopup'       => true,
                    'aria-expanded'       => true,
                    'style'               => true,
                    'target'              => true,
                    'title'               => true,
                    'aria-label'          => true,
                    'itemprop'    => true,
                    'itemscope'   => true,
                    'itemtype'    => true,
                ],
                'i'      => [
                    // Category colour (event-categories.twig), icon tooltips (event-single.twig).
                    'style' => true,
                    'title' => true,
                    'class' => true,
                    // Decorative icons next to a labelled control (filter-menu.twig, categories.twig, tags.twig).
                    'aria-hidden' => true,
                ],
                'span'   => [
                    'class'       => true,
                    'data-*' => true,
                    // The filter toggles' caret (vortex categories.twig, tags.twig).
                    'aria-hidden' => true,
                    'role'        => true,
                    'itemprop'    => true,
                    'itemscope'   => true,
                    'itemtype'    => true,
                    'style'       => true,
                    'title'       => true,
                    'content'     => true,
                ],
                'br' => [

                ],
                'strong' => [

                ],
                'abbr' => [
                    'class' => true,
                    'style' => true,
                    'title' => true,
                ],
                'small' => [
                    'class' => true,
                ],
                'table'  => [
                    'class'       => true,
                    'style'       => true,
                ],
                'thead'  => [
                ],
                'tr'     => [
                    'class' => true,
                ],
                'th'     => [
                    'class' => true,
                    'scope' => true,
                    'style' => true,
                ],
                'button' => [
                    'class'               => true,
                    'data-*'           => true,
                    'title'               => true,
                    // The agenda's disabled pagination button (pagination.twig).
                    'aria-label'          => true,
                    'disabled'            => true,
                    // Clear filter buttons (vortex categories.twig, tags.twig).
                    'type'                => true,
                ],
                'td'     => [
                    'class' => true,
                    'style' => true,
                ],
                'tbody'  => [
                ],
                'ul'     => [
                    'class' => true,
                    'role'  => true,
                ],
                'li'     => [
                    'class' => true,
                ],

                'dl' => [
                    'class' => true,
                ],
                'dd' => [
                    'class' => true,
                    'itemprop'    => true,
                    'itemscope'   => true,
                    'itemtype'    => true,
                ],
                'dt' => [
                    'class' => true,
                ],
                'svg'   => [
                    'class'           => true,
                    'aria-hidden'     => true,
                    'aria-labelledby' => true,
                    'role'            => true,
                    'xmlns'           => true,
                    'width'           => true,
                    'height'          => true,
                    'viewbox'         => true, // <= Must be lower case!
                    'style'           => true,
                    'stroke'          => true,
                    'stroke-width'          => true,
                    'stroke-linecap'        => true,
                    'stroke-linejoin'       => true,
                    'stroke-miterlimit'     => true,
                    'fill'          => true,
                    'fill-rule'     => true,
                    'clip-rule'     => true,
                ],
                'g'     => [ 'fill' => true ],
                // The print header's URL line (osec-print-url) and event descriptions.
                'p'     => [
                    'class' => true,
                    'id'    => true,
                ],
                'title' => [],
                // Microdata dates (startDate, endDate) on the single event page.
                'time'  => [
                    'class'    => true,
                    'datetime' => true,
                    'itemprop' => true,
                ],
                'path'  => [
                    'd'    => true,
                    'fill' => true,
                ],
                'line'  => [
                    'x1'    => true,
                    'x2' => true,
                    'y1'    => true,
                    'y2' => true,

                ],
                'img' => [
                    'alt' => true,
                    'draggable' => true,
                    'src' => true,
                    'style' => true,
                    'id' => true,
                    'itemprop'    => true,
                    'itemscope'   => true,
                    'itemtype'    => true,
                    'width'       => true,
                    'height'      => true,
                ],
                'h2' => [
                    'itemprop'    => true,
                    'class'       => true,
                ],
                'meta'  => [
                    'itemprop'    => true,
                    'content'    => true,
                ],
                // Category and tag filters (taxonomy-filter-select.twig).
                'label'  => [
                    'class' => true,
                    'for'   => true,
                ],
                'select' => [
                    'class'      => true,
                    'id'         => true,
                    'multiple'   => true,
                    'aria-label' => true,
                    'data-*'     => true,
                ],
                'option' => [
                    'value'    => true,
                    'selected' => true,
                    'data-*'   => true,
                ],
            ];
        }

        /**
         * Alter allowed HTML tags and properties on frontend rendering.
         *
         * @since 1.0
         *
         * @param  array  $frontend
         */
        return apply_filters('osec_kses_allowed_html_frontend', $frontend);
    }

    public function allowed_html_backend(): array
    {
        static $backend = null;
        if (null === $backend) {
            $backend = [
                'a' => [
                    // Organize Events dropdown (organize/header.twig).
                    'aria-expanded' => true,
                    'role' => true,
                    'class' => true,
                    'data-*' => true,
                    'href' => true,
                    'id' => true,
                    'rel' => true,
                    'style' => true,
                    'tabindex' => true,
                    'target' => true,
                    'title' => true,
                ],
                'hr' => [
                    'class' => true,
                    'style' => true,
                ],
                'abbr' => [
                    'class' => true,
                    'style' => true,
                ],
                'b' => [
                    'class' => true,
                ],
                'br' => [
                    'class' => true,
                ],
                'button' => [
                    'class' => true,
                    'aria-label' => true,
                    'aria-describedby' => true,
                    'aria-disabled' => true,
                    'aria-expanded' => true,
                    'aria-hidden' => true,
                    'data-*' => true,
                    'id' => true,
                    'name' => true,
                    'type' => true,
                    'title' => true,
                ],
                'code' => [
                    'class' => true,
                ],
                'div' => [
                    'aria-live' => true,
                    'class' => true,
                    'data-*' => true,
                    'id' => true,
                    'role' => true,
                    'style' => true,
                    'popover' => true,
                    'aria-label' => true,
                ],
                'em' => [
                    'class' => true,
                ],
                'fieldset' => [
                    // Setting fieldsets (setting/select-fieldsets.twig).
                    'id' => true,
                    'class' => true,
                ],
                'form' => [
                    'action' => true,
                    'enctype' => true,
                    'method' => true,
                ],
                'h1' => [
                    'class' => true,
                    'id' => true,
                ],
                'h2' => [
                    'class' => true,
                    'id' => true,
                ],
                'h3' => [
                    'class' => true,
                ],
                'h4' => [
                    'class' => true,
                ],
                'i' => [
                    'class' => true,
                    'style' => true,
                ],
                'img' => [
                    'alt' => true,
                    'class' => true,
                    'draggable' => true,
                    'src' => true,
                    'style' => true,
                    'id' => true,
                    'itemprop'    => true,
                    'itemscope'   => true,
                    'itemtype'    => true,
                    'width'       => true,
                    'height'      => true,
                ],
                'input' => [
                    'autocomplete' => true,
                    'checked' => true,
                    'class' => true,
                    'data-*' => true,
                    'id' => true,
                    'name' => true,
                    'placeholder' => true,
                    'size' => true,
                    'step' => true,
                    'style' => true,
                    'tabindex' => true,
                    'type' => true,
                    'value' => true,
                    'readonly' => true,
                    'disabled' => true,
                    'required' => true,
                    'pattern' => true,
                    'title' => true,
                    'minlength' => true,
                    'maxlength' => true,
                ],
                'label' => [
                    'class' => true,
                    'for' => true,
                    'id' => true,
                ],
                'legend' => [
                    'class' => true,
                ],
                'li' => [
                    // Organize Events tabs (organize/header.twig, tab.twig).
                    'role' => true,
                    'class' => true,
                    'id' => true,
                ],
                'optgroup' => [
                    'label' => true,
                ],
                'option' => [
                    'selected' => true,
                    'value' => true,
                ],
                'p' => [
                    'class' => true,
                ],
                'pre' => [
                    'class' => true,
                    'data-*' => true,
                    'id' => true,
                ],
                'select' => [
                    'class' => true,
                    'data-*' => true,
                    'id' => true,
                    'multiple' => true,
                    'name' => true,
                    'tabindex' => true,
                ],
                'small' => [
                    'class' => true,
                    'style' => true,
                    'title' => true,
                ],
                'span' => [
                    'aria-hidden' => true,
                    'class' => true,
                    'data-*' => true,
                    'id' => true,
                    'style' => true,
                    'title' => true,
                    'popover' => true,
                    'role' => true,
                ],
                'strong' => [
                ],
                'table' => [
                    'class' => true,
                    'id' => true,
                    'style' => true,
                ],
                'tbody' => [
                ],
                'td' => [
                    'class' => true,
                    'colspan' => true,
                    'style' => true,
                ],
                'textarea' => [
                    'class' => true,
                    'id' => true,
                    'name' => true,
                    'readonly' => true,
                    'rows' => true,
                ],
                'th' => [
                    'class' => true,
                    'colspan' => true,
                    'scope' => true,
                ],
                'thead' => [
                    'class' => true,
                ],
                'tr' => [
                    'class' => true,
                ],
                'ul' => [
                    'class' => true,
                    'role' => true,
                ],
                'details' => [
                    // Feed row (feed_row.twig).
                    'id' => true,
                    'class' => true,
                ],
                'summary' => [
                    'class' => true,
                ],
            ];
        }
        /**
         * Alter allowed HTML tags and properties on backend rendering.
         *
         * @since 1.0
         *
         * @param  array  $backend
         */
        $backend = apply_filters('osec_kses_allowed_html_backend', $backend);

        return $backend;
    }
}
