<?php

namespace Osec\Command;

use Osec\App\Controller\MapsController;
use Osec\App\Model\Notifications\NotificationAdmin;
use Osec\App\View\Admin\AdminPageSettings;
use Osec\Exception\Exception;
use Osec\Http\Request\ParamType;
use Osec\Http\Request\RequestParser;
use Osec\Settings\Elements\SettingsTextarea;

/**
 * The concrete command that save settings.
 *
 * @since      2.0
 *
 * @replaces Ai1ec_Command_Save_Settings
 * @author     Time.ly Network Inc.
 */
class SaveSettings extends SaveAbstract
{
    public function do_execute()
    {
        $nonce = RequestParser::get_param($this->nonceName, null);
        if (! $nonce || wp_verify_nonce($nonce, key($this->action)) !== 1) {
            wp_die('Invalid nonce');
        }
        $this->verify_capability();

        // Validation errors stop the save before any setting is written.
        $error = $this->validation_error();
        if (null !== $error) {
            NotificationAdmin::factory($this->app)->store(
                '<p>' . esc_html($error) . '</p>',
                'notice notice-error is-dismissible'
            );

            return [
                'url'        => admin_url(OSEC_ADMIN_BASE_URL . '&page=' . AdminPageSettings::MENU_SLUG),
                'query_args' => [],
            ];
        }

        $options = $this->app->settings->get_options();

        // Add common handler for tags and categories
        $_REQUEST['default_tags_categories'] = (
            RequestParser::has_param('default_tags_categories_default_categories') ||
            RequestParser::has_param('default_tags_categories_default_tags')
        );
        // Set some a variable to true to trigger the saving.
        $_REQUEST['enabled_views'] = true;

        foreach ($options as $name => $data) {
            $value = null;

            // Sanity checks.
            if ( ! isset($data['renderer']['validator']) && ! isset($data['type'])) {
                throw new Exception(
                    esc_html('No validation defined for ' . $name)
                );
            }
            if (isset($data['renderer']['validator'])) {
                throw new \Exception('Renderer->validattor is not supported anymore..');
            }

            // False booleans are not send by browser.
            if ( ! RequestParser::has_param($name) && isset($data['type']) && 'bool' === $data['type']) {
                $value = false;
            }

            $is_textarea      = SettingsTextarea::class === ($data['renderer']['class'] ?? null);
            $post_field_value = RequestParser::get_param(
                $name,
                null,
                $is_textarea ? ParamType::Textarea : ParamType::Text
            );
            if (!is_null($post_field_value)) {
                switch ($data['type']) {
                    case 'bool':
                        $value = true;
                        break;
                    case 'int':
                        $value = (int) $post_field_value;
                        break;
                    case 'string':
                        $value = $post_field_value;
                        break;
                    case 'array':
                    case 'mixed':
                        $method = 'handleSaving_' . $name;
                        $value  = null;
                        if (method_exists($this, $method)) {
                            $value = $this->$method();
                        }
                        /**
                         * Post process saving of save handler value.
                         *
                         * Settings can have save handler. Like: handleSaving_$option_name()
                         *
                         * @since 1.0
                         *
                         * @param  string  $method  Save handler.
                         * @param  array  $value  Value returned by $method or null.
                         */
                        $value = apply_filters('osec' . $method, $value);
                        break;
                    case 'wp_option':
                        // Save the corresponding WP option
                        $this->app->options->set($name, $post_field_value);
                        $value = $post_field_value;
                        break;
                    default:
                        throw new Exception(
                            esc_html('No validation defined datatype ' . $data['type'])
                        );
                }
            }

            // Save
            if (null !== $value) {
                /**
                 * Alter Settings before save.
                 *
                 * Let other plugin modify the POST variables
                 * before saving settings.
                 *
                 * @since 1.0
                 *
                 * @param  array  $value  Maybe unvalidated variables.
                 */
                $value = apply_filters('osec_pre_save_settings', $value);

                $this->app->settings->set($name, $value);
            }
        }

        // Confirm the save first: notices about single settings follow it and must not read as "not saved".
        // The save notices use WordPress' notice classes; "is-dismissible" gets WordPress' close button.
        NotificationAdmin::factory($this->app)->store(
            '<p>' . esc_html__('Settings saved.', 'open-source-event-calendar') . '</p>',
            'notice notice-success is-dismissible'
        );
        $this->check_geocoder_settings();

        $new_options = $this->app->settings->get_options();

        /**
         * Action after Settings save.
         *
         * Let other plugin act on changed settings.
         *
         * @since 1.0
         *
         * @param  array  $options  Old options.
         * @param  array  $new_options  New options.
         */
        do_action('osec_settings_updated', $options, $new_options);

        $this->app->settings->persist();

        return [
            'url' => admin_url(OSEC_ADMIN_BASE_URL . '&page=' . AdminPageSettings::MENU_SLUG),
            'query_args' => ['updated' => 1],
        ];
    }

    /**
     * Checks the submitted values that must stop the whole save.
     *
     * The address search service URL must be empty or a valid https URL, and a new or changed URL must answer
     * like a Nominatim search API (one test search from the server). Otherwise nothing is saved, so the site
     * never silently searches a wrong service. An unchanged URL is not checked again: a service that is briefly
     * down must not block saving other settings.
     *
     * @return string|null Error message (translated, not escaped), or null when the values are valid.
     */
    protected function validation_error(): ?string
    {
        $url = RequestParser::get_param('geocoder_service_url', null);
        if (null === $url || '' === trim((string) $url)) {
            return null;
        }
        $clean = MapsController::sanitize_service_url((string) $url);
        if ('' === $clean) {
            return __(
                'Settings not saved: the address search service must be an https URL,
                    e.g. https://nominatim.example.org/.',
                'open-source-event-calendar'
            );
        }
        if (
            $clean === $this->app->settings->get('geocoder_service_url')
            || MapsController::is_public_nominatim($clean)
        ) {
            return null;
        }
        $reason = MapsController::nominatim_api_error($clean);
        if (null !== $reason) {
            return sprintf(
                /* translators: 1: service URL, 2: reason, e.g. "the search answered with HTTP status 404" */
                __(
                    'Settings not saved: %1$s is not a Nominatim search API: %2$s.',
                    'open-source-event-calendar'
                ),
                $clean,
                $reason
            );
        }

        return null;
    }

    /**
     * Normalizes the address search service URL and warns about settings that break Nominatim's usage policy.
     *
     * The URL is valid here (validation_error() ran first); it gets its trailing slash. Searching while typing
     * on the public Nominatim service is saved (the admin's choice) with a warning notice.
     *
     * @return void
     */
    protected function check_geocoder_settings(): void
    {
        $settings      = $this->app->settings;
        $notifications = NotificationAdmin::factory($this->app);
        $url           = (string) $settings->get('geocoder_service_url');
        $clean         = MapsController::sanitize_service_url($url);
        if ($clean !== $url) {
            $settings->set('geocoder_service_url', $clean);
        }
        if ($settings->get('geocoder_search_as_you_type') && MapsController::is_public_nominatim($clean)) {
            // Links jump to the fields on the settings page (their ids).
            $page = admin_url(OSEC_ADMIN_BASE_URL . '&page=' . AdminPageSettings::MENU_SLUG);
            $notifications->store(
                '<p>' . sprintf(
                    /*
                     * translators: 1, 2: link to the setting "Search addresses while typing";
                     * 3, 4: link to the setting "Address search service".
                     */
                    esc_html__(
                        '%1$sSearch addresses while typing%2$s is on, but the address search uses the public
                        Nominatim service, whose usage policy forbids this. Set %3$syour own address search
                        service%4$s, or turn searching while typing off.',
                        'open-source-event-calendar'
                    ),
                    '<a href="' . esc_url($page . '#geocoder_search_as_you_type') . '">',
                    '</a>',
                    '<a href="' . esc_url($page . '#geocoder_service_url') . '">',
                    '</a>'
                ) . '</p>',
                'notice notice-warning is-dismissible'
            );
        }
    }

    /**
     * Handle saving enabled_views.
     *
     * @return array
     */
    protected function handleSaving_enabled_views()
    {
        $enabled_views = $this->app->settings->get('enabled_views');
        foreach ($enabled_views as $view => &$options) {
            $options['enabled'] = RequestParser::get_param('view_' . $view . '_enabled', 0);
            $default_view = RequestParser::get_param('default_calendar_view', null);
            $options['default'] = ($default_view === $view);
            $options['enabled_mobile'] = RequestParser::get_param('view_' . $view . '_enabled_mobile', 0);
            $default_mobile = RequestParser::get_param('default_calendar_view_mobile', null);
            $options['default_mobile'] = ($default_mobile === $view);
        }
        // phpcs:enable
        return $enabled_views;
    }

    /**
     * Handle saving default_tag_categories option
     *
     * @return array
     */
    protected function handleSaving_default_tags_categories()
    {
        return [
            'tags'       => RequestParser::get_param('default_tags_categories_default_tags', [], ParamType::IdList),
            'categories' => RequestParser::get_param(
                'default_tags_categories_default_categories',
                [],
                ParamType::IdList
            ),
        ];
    }

    /**
     * Creates the calendar page if a string is passed.
     *
     * @return int
     */
    protected function handleSaving_calendar_page_id()
    {
        $calendar_page = RequestParser::get_param('calendar_page_id', null);
        if (! is_numeric($calendar_page)
            && preg_match('#^__auto_page:(.*?)$#', $calendar_page, $matches)
        ) {
            // Provide required default.
            return wp_insert_post(
                [
                    'post_title'     => $matches[1],
                    'post_type'      => 'page',
                    'post_status'    => 'publish',
                    'comment_status' => 'closed',
                ]
            );
        }
        return (int)$calendar_page;
    }
}
