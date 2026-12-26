<?php

namespace Osec\Tests\Utilities;

use WP_HTML_Tag_Processor;

/**
 * Compares HTML by meaning, not by its exact spelling.
 *
 * WordPress 7.2's wp_kses() (HTML API based) writes equivalent HTML differently from 7.1: attributes sorted by name,
 * numeric entities without leading zeros (`&#38;` for `&#038;`), entities in attribute values kept as written
 * (`&#x20;`). Tests that check what kses keeps compare token lists instead of strings, so they hold on both.
 *
 * Uses WordPress' HTML API (WP_HTML_Tag_Processor), available on every supported PHP version.
 *
 * Usage: `use HtmlAssertTrait;` in a test, then `$this->assertSameHtml($expected, $actual)` or
 * `$this->tag_attributes($html, 'button', 'ai1ec-prev-page')`.
 */
trait HtmlAssertTrait
{
    /**
     * The HTML as a list of tokens: tags with sorted, decoded attributes; text (adjacent text merged); all others.
     *
     * @param  string  $html  HTML fragment.
     *
     * @return array<int, array> Tokens, e.g. ['<a', ['href' => '#']], ['#text', 'Print'], ['</a'].
     */
    protected function html_tokens(string $html): array
    {
        $processor = new WP_HTML_Tag_Processor($html);
        $tokens    = [];
        while ($processor->next_token()) {
            $type = $processor->get_token_type();
            if ('#tag' === $type) {
                $name = strtolower($processor->get_tag());
                if ($processor->is_tag_closer()) {
                    $tokens[] = ['</' . $name];
                    continue;
                }
                $attributes = [];
                foreach ($processor->get_attribute_names_with_prefix('') ?? [] as $attribute) {
                    $attributes[strtolower($attribute)] = $processor->get_attribute($attribute);
                }
                ksort($attributes);
                $tokens[] = ['<' . $name, $attributes];
                // Text inside SCRIPT, STYLE, TEXTAREA, TITLE is part of the tag token.
                $inner = $processor->get_modifiable_text();
                if ('' !== $inner) {
                    $tokens[] = ['#text', $inner];
                }
            } elseif ('#text' === $type) {
                $text = $processor->get_modifiable_text();
                if ($tokens && '#text' === end($tokens)[0]) {
                    $tokens[count($tokens) - 1][1] .= $text;
                } else {
                    $tokens[] = ['#text', $text];
                }
            } else {
                // Comments, and every other token (doctype, CDATA, funky comments): never dropped silently.
                $tokens[] = [$type, $processor->get_modifiable_text()];
            }
        }

        return $tokens;
    }

    /**
     * Asserts that two HTML fragments mean the same: tags, attributes (any order, decoded values), text, comments.
     *
     * @param  string  $expected  Expected HTML.
     * @param  string  $actual  Actual HTML.
     * @param  string  $message  Failure message.
     */
    protected function assertSameHtml(string $expected, string $actual, string $message = ''): void
    {
        $this->assertSame(
            $this->html_tokens($expected),
            $this->html_tokens($actual),
            $message ?: "HTML differs.\nExpected: $expected\nActual:   $actual"
        );
    }

    /**
     * Attributes of the first matching start tag, decoded.
     *
     * @param  string  $html  HTML to search.
     * @param  string  $tag  Tag name.
     * @param  string|null  $class  Required class name, or null.
     * @param  string|null  $id  Required id, or null.
     *
     * @return array<string, string|true>|null Attributes by name (true for boolean ones), null if no such tag.
     */
    protected function tag_attributes(string $html, string $tag, ?string $class = null, ?string $id = null): ?array
    {
        $processor = new WP_HTML_Tag_Processor($html);
        $query     = ['tag_name' => $tag];
        if (null !== $class) {
            $query['class_name'] = $class;
        }
        while ($processor->next_tag($query)) {
            if (null !== $id && $processor->get_attribute('id') !== $id) {
                continue;
            }
            $attributes = [];
            foreach ($processor->get_attribute_names_with_prefix('') ?? [] as $attribute) {
                $attributes[strtolower($attribute)] = $processor->get_attribute($attribute);
            }

            return $attributes;
        }

        return null;
    }
}
