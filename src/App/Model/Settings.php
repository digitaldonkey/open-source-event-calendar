<?php

namespace Osec\App\Model;

use Osec\App\Controller\FrontendCssController;
use Osec\App\Controller\ShutdownController;
use Osec\App\Model\Date\Timezones;
use Osec\Bootstrap\OsecBaseInitialized;
use Osec\Exception\Exception;
use Osec\Exception\SettingsException;
use Osec\Theme\ThemeLoader;

/**
 * Model used for storing/retrieving plugin options.
 *
 * @since      2.0
 * @author     Time.ly Network, Inc.
 * @package App
 * @replaces Ai1ec_Settings
 */
class Settings extends OsecBaseInitialized
{
    /**
     * @constant string Name of WordPress options key used to store settings.
     */
    public const WP_OPTION_KEY = 'osec_settings';

    /**
     * @var array Map of value names and their representations.
     */
    protected $options = [];

    /**
     * @var bool Indicator for modified object state.
     */
    protected $isUpdated = false;

    /**
     * @var array The core options of the plugin.
     */
    protected $defaultOptions;

    /**
     * @var array The core options of the plugin.
     */
    public $defaultSettingsSections;

    /**
     * Delete all Osec prefixed options.
     *
     * @param  bool  $purge
     *
     * @return void
     */
    public function uninstall(bool $purge = false)
    {
        global $wpdb;
        if ($purge) {
            // "osec_" literally: a bare _ in LIKE matches any character (osecurity_*, osec-*).
            // delete_option() so that the object cache forgets them too.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $names = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $wpdb->esc_like('osec_') . '%'
                )
            );
            foreach ($names as $name) {
                delete_option($name);
            }
        }
    }

    /**
     * Just to see what's happening.
     */
    public function getOptionsList()
    {
        $allSettings = [];
        foreach ($this->defaultOptions as $name => $option) {
            $allSettings[$name] = $option;
            if (isset($this->options[$name])) {
                $allSettings[$name]['current_value'] = $this->options[$name]['value'];
            }
        }
        ksort($allSettings);

        return $allSettings;
    }

    /**
     * Get field options as registered.
     *
     * @param  string  $option  Name of option field to describe.
     *
     * @return array|null Description or null if nothing is found.
     */
    public function describe($option)
    {
        if (! isset($this->options[$option])) {
            return null;
        }

        return $this->options[$option];
    }

    /**
     * Remove an option if is set.
     *
     * @param  string  $option
     */
    public function remove_option($option)
    {
        if (isset($this->options[$option])) {
            unset($this->options[$option]);
            $this->changeUpdateStatus(true);
        }
    }

    /**
     * Change `updated` flag value.
     *
     * @param  bool  $new_status  Status to change to.
     *
     * @return bool Previous status flag value.
     */
    protected function changeUpdateStatus($new_status)
    {
        $previous        = $this->isUpdated;
        $this->isUpdated = (bool)$new_status;

        return $previous;
    }

    /**
     * Hide an option by unsetting it's renderer
     *
     * @param  string  $option
     */
    public function hide_option($option)
    {
        if (isset($this->options[$option])) {
            unset($this->options[$option]['renderer']);
            $this->changeUpdateStatus(true);
        }
    }

    /**
     * Show an option by setting it's renderer
     *
     * @param  string  $option
     */
    public function show_option($option, array $renderer)
    {
        if (isset($this->options[$option])) {
            $this->options[$option]['renderer'] = $renderer;
            $this->changeUpdateStatus(true);
        }
    }

    /**
     * Check object state and update it's database representation as needed.
     *
     * @return void Destructor does not return.
     */
    public function shutdown()
    {
        if ($this->isUpdated) {
            $this->persist();
        }
    }

    /**
     * Write object representation to persistence layer.
     *
     * Upon successful write to persistence layer the objects internal
     * state {@see self::$updated} is updated respectively.
     *
     * @return bool Success.
     */
    public function persist()
    {
        $success = $this->app->options
            ->set(self::WP_OPTION_KEY, $this->options, true);
        if ($success) {
            $this->changeUpdateStatus(false);
        }

        return $success;
    }

    /**
     * Set new value for previously initialized option.
     *
     * @param  string  $option  Name of option to update.
     * @param  mixed  $value  Actual value to be used for option.
     *
     * @return Settings Instance of self for chaining.
     */
    public function set($option, mixed $value)
    {
        if (! isset($this->options[$option])) {
            throw new SettingsException(
                esc_html('Option "' . $option . '" was not registered')
            );
        }
        if ('array' === $this->options[$option]['type']) {
            if (
                ! is_array($this->options[$option]['value'])
                || ! is_array($value)
                || $value !== $this->options[$option]['value']
            ) {
                $this->options[$option]['value'] = $value;
                $this->changeUpdateStatus(true);
            }
        } elseif (
            (string)$value !== (string)$this->options[$option]['value']
        ) {
            $this->options[$option]['value'] = $value;
            $this->changeUpdateStatus(true);
        }

        return $this;
    }

    /**
     * Observes wp_options changes. If any matches related setting then
     * updates that setting.
     *
     * @param  string  $option  Name of the updated option.
     * @param  mixed  $old_value  The old option value.
     * @param  mixed  $value  The new option value.
     *
     * @return void Method does not return.
     */
    public function wp_options_observer($option, mixed $old_value, mixed $value)
    {
        $options = $this->get_options();
        if (
            self::WP_OPTION_KEY === $option ||
            empty($options)
        ) {
            return;
        }

        if (
            isset($options[$option]) &&
            'wp_option' === $options[$option]['type'] &&
            $this->get($option) !== $value
        ) {
            $this->set($option, $value);
        }
    }

    /**
     * Gets the options.
     *
     * @return array:
     */
    public function get_options()
    {
        return $this->options;
    }

    /**
     * Get value for option.
     *
     * @param  string  $option  Name of option to get value for.
     * @param  mixed  $default  Value to return if option is not found.
     *
     * @return mixed Value or $default if none is found.
     */
    public function get($option, mixed $defaultVal = null)
    {
        // notice, that `null` is not treated as a value
        if (! isset($this->options[$option])) {
            return $defaultVal;
        }

        return $this->options[$option]['value'];
    }

    /**
     * Initiate options map from storage.
     *
     * @return void Return from this method is ignored.
     */
    protected function initialize()
    {
        $this->setDefaults();
        $stored_options = $this->app->options->get(self::WP_OPTION_KEY, []);

        if ($stored_options instanceof Settings) {
            // Warn about unsupported legacy...
            throw new Exception('Legacy settings are not supported anymore.');
        }

        // Ensure we have up to date wp-option values.
        if (is_array($stored_options)) {
            foreach ($stored_options as $key => $val) {
                if (isset($val['type']) && $val['type'] === 'wp_option') {
                    $default      = $this->defaultOptions[$key]['default'];
                    $val['value'] = get_option($key, $default);
                }
            }
        }

        // Set changed for Settings persistence on shutdown.
        $this->changeUpdateStatus(false);

        // Ensure option-versions matching current version.
        $stored_options_version = null;

        if (is_array($stored_options)) {
            // Always assign existing values, if any
            $this->options = $stored_options;
            if (isset($stored_options['calendar_page_id'])) {
                $stored_options_version = $stored_options['calendar_page_id']['version'];
            }
        }
        // check for updated translations
        $this->registerDefaultValues();

        // Install/update settings if required.
        if (empty($stored_options) || is_null($stored_options_version) || OSEC_VERSION !== $stored_options_version ) {
            $this->registerDefaultValues();
            $this->updateNameTranslations();
            $this->perform_upgrade_actions($stored_options);
            $this->changeUpdateStatus(true);
        }

        ShutdownController::factory($this->app)->register(
            $this->shutdown(...)
        );
    }

    /**
     * Set the standard values for the options of the core plugin.
     */
    protected function setDefaults()
    {
        /**
         * Sometimes refered as "tab" due to legacy.
         */
        $this->defaultSettingsSections = [
            'viewing-events' => [],
            'editing-events' => [],
            'location'       => [],
            'advanced'       => [],
        ];

        // Renderer-> class must be in this namespace (Osec\Html\Settings\XXX).
        $this->defaultOptions = [
            'osec_db_version' => [
                'type'    => 'string',
                'default' => false,
            ],
            'feeds_page' => [
                'type'    => 'string',
                'default' => false,
            ],
            'settings_page' => [
                'type'    => 'string',
                'default' => false,
            ],
            'less_variables_page' => [
                'type'    => 'string',
                'default' => false,
            ],
            // TODO Is this correct?
            // This is the WP default format commented out.
            // 'input_date_format' => ['type' => 'string', 'default' => 'd/m/yyyy'],
            'plugins_options' => [
                'type'    => 'array',
                'default' => [],
            ],
            'calendar_page_id' => [
                'type'     => 'mixed',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCalenderPageSelect',
                    'tab'   => 'viewing-events',
                    'label' => __('Calendar page', 'open-source-event-calendar'),
                ],
                'default'  => false,
            ],
            'week_start_day' => [
                'type'     => 'int',
                'renderer' => [
                    'class'   => 'Osec\Settings\Elements\SettingsSelect',
                    'tab'     => 'viewing-events',
                    'item'    => 'viewing-events',
                    'label'   => __('Week starts on', 'open-source-event-calendar'),
                    'options' => 'get_weekdays_settings',
                ],
                'default'  => (int)get_option('start_of_week', 1),
            ],
            'enabled_views' => [
                'type'     => 'array',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsEnabledViews',
                    'tab'   => 'viewing-events',
                    'label' => __('Available views', 'open-source-event-calendar'),
                ],
                'default'  => [
                    'agenda' => [
                        'enabled'        => true,
                        'default'        => true,
                        'enabled_mobile' => true,
                        'default_mobile' => true,
                        'longname'       => _n_noop(
                            'Agenda',
                            'Agenda',
                            'open-source-event-calendar'
                        ),
                    ],
                    'oneday' => [
                        'enabled'        => true,
                        'default'        => false,
                        'enabled_mobile' => true,
                        'default_mobile' => false,
                        'longname'       => _n_noop(
                            'Day',
                            'Day',
                            'open-source-event-calendar'
                        ),
                    ],
                    'month'  => [
                        'enabled'        => true,
                        'default'        => false,
                        'enabled_mobile' => true,
                        'default_mobile' => false,
                        'longname'       => _n_noop(
                            'Month',
                            'Month',
                            'open-source-event-calendar'
                        ),
                    ],
                    'week'   => [
                        'enabled'        => true,
                        'default'        => false,
                        'enabled_mobile' => true,
                        'default_mobile' => false,
                        'longname'       => _n_noop(
                            'Week',
                            'Week',
                            'open-source-event-calendar'
                        ),
                    ],
                ],
            ],
            // THis is actually an ALIAS
            'timezone_string' => [
                'type'     => 'wp_option',
                'renderer' => [
                    'class'   => 'Osec\Settings\Elements\SettingsSelect',
                    'tab'     => 'viewing-events',
                    'item'    => 'viewing-events',
                    'label'   => __('Timezone', 'open-source-event-calendar'),
                    'options' => 'Osec\App\Model\Date\Timezones::get_timezones',
                    'help'    => __(
                        'This is an alias to wp-settings timezone and could also be
                            changed on <a href="/wp-admin/options-general.php">Settings&nbsp;>&nbsp;general</a>.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => Timezones::factory($this->app)->get_default_timezone(),
            ],
            'default_tags_categories' => [
                'type'     => 'array',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCatsTagsFilter',
                    'tab'   => 'viewing-events',
                    'label' => __('Preselected calendar filters', 'open-source-event-calendar'),
                    'help'  => __(
                        'To clear, hold &#8984;/<abbr class="initialism">CTRL</abbr> and click selection.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => [
                    'categories' => [],
                    'tags'       => [],
                ],
            ],
            'exact_date' => [
                'type'     => 'string',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsInput',
                    'tab'   => 'viewing-events',
                    'label' => __('Default calendar start date (optional)', 'open-source-event-calendar'),
                    'type'  => 'date',
                ],
                'default'  => '',
            ],
            'agenda_events_per_page' => [
                'type'     => 'int',
                'renderer' => [
                    'class'  => 'Osec\Settings\Elements\SettingsInput',
                    'tab'    => 'viewing-events',
                    'item'   => 'viewing-events',
                    'label'  => __('Agenda pages show at most', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append' => 'events',
                ],
                'default'  => 10,
            ],
            'week_view_starts_at' => [
                'type'     => 'int',
                'renderer' => [
                    'class'  => 'Osec\Settings\Elements\SettingsInput',
                    'tab'    => 'viewing-events',
                    'item'   => 'viewing-events',
                    'label'  => __('Week/Day view starts at', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append' => 'hrs',
                ],
                'default'  => 8,
            ],
            'week_view_ends_at' => [
                'type'     => 'int',
                'renderer' => [
                    'class'  => 'Osec\Settings\Elements\SettingsInput',
                    'tab'    => 'viewing-events',
                    'item'   => 'viewing-events',
                    'label'  => __('Week/Day view ends at', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append' => 'hrs',
                ],
                'default'  => 24,
            ],
            'show_year_in_agenda_dates' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        'Show year in calendar date labels',
                        'open-source-event-calendar'
                    ),
                    'help' => __(
                        'For output date formats please check <a href="/wp-admin/options-general.php">
                             Settings&nbsp;>&nbsp;general</a>.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'month_show_times' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __('Show times in Month view', 'open-source-event-calendar'),
                ],
                'default'  => false,
            ],
            'month_word_wrap' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __('Word-wrap event stubs in Month view', 'open-source-event-calendar'),
                    'help'  => __('Only applies to events that span a single day.', 'open-source-event-calendar'),
                ],
                'default'  => false,
            ],
            'agenda_include_entire_last_day' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        'In Agenda-like views, include all events
                            from last day shown',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'agenda_events_expanded' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        'Keep all events expanded in Agenda view (disables toggler).',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'exclude_from_search' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        'Exclude events from search results',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'turn_off_subscription_buttons' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        'Hide Subscribe/Add to Calendar
                            buttons in calendar and single event views ',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'affix_filter_menu' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        ' Affix filter menu to top of window when it scrolls out of view',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Only applies to first visible calendar found on the page.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'affix_vertical_offset_md' => [
                'type'     => 'int',
                'renderer' => [
                    'class'  => 'Osec\Settings\Elements\SettingsInput',
                    'tab'    => 'viewing-events',
                    'item'   => 'viewing-events',
                    'label'  => __('Offset affixed filter bar vertically by', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append' => 'pixels',
                ],
                'default'  => 0,
            ],
            'affix_vertical_offset_lg' => [
                'type'     => 'int',
                'renderer' => [
                    'class'  => 'Osec\Settings\Elements\SettingsInput',
                    'tab'    => 'viewing-events',
                    'item'   => 'viewing-events',
                    'label'  =>
                        '<i class="ai1ec-fa ai1ec-fa-lg ai1ec-fa-fw ai1ec-fa-desktop"></i> ' .
                        __('Wide screens only (&#8805; 1200px)', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append' => 'pixels',
                ],
                'default'  => 0,
            ],
            'affix_vertical_offset_sm' => [
                'type'     => 'int',
                'renderer' => [
                    'class'  => 'Osec\Settings\Elements\SettingsInput',
                    'tab'    => 'viewing-events',
                    'item'   => 'viewing-events',
                    'label'  =>
                        '<i class="ai1ec-fa ai1ec-fa-lg ai1ec-fa-fw ai1ec-fa-tablet"></i> ' .
                        __('Tablets only (< 980px)', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append' => 'pixels',
                ],
                'default'  => 0,
            ],
            'affix_vertical_offset_xs' => [
                'type'     => 'int',
                'renderer' => [
                    'class'  => 'Osec\Settings\Elements\SettingsInput',
                    'tab'    => 'viewing-events',
                    'item'   => 'viewing-events',
                    'label'  =>
                        '<i class="ai1ec-fa ai1ec-fa-lg ai1ec-fa-fw ai1ec-fa-mobile"></i> ' .
                        __('Phones only (< 768px)', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append' => 'pixels',
                ],
                'default'  => 0,
            ],
            'hide_featured_image' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        ' Hide featured image from event details page',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        "Select this option if your theme already displays each post's featured image.",
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'featured_image_fallback' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        'Use featured image fallbacks if no featured image is set in event',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Select if you want an event without featured image to use its category image (or content
                         image) as its WordPress featured image, e.g. where your theme shows featured images. The
                         calendar views show the category image either way. Fallbacks can be influenced by the hooks
                         <code>osec_avatar_fallback_order</code>, <code>osec_avatar_valid_media_callbacks</code>
                         and <code>osec_avatar_valid_url_callbacks</code>.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'featured_image_fallback_to_default' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        'Fall back to default image',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Use osec-fallback-image.png, provided by OSEC_DEFAULT_IMAGE constant
                         or osec-fallback-image.[png|jpg] from upload directory. Delete Item in
                         media gallery to pick up new image from upload dir. Only applied if "Use
                          featured image fallbacks" is active.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'input_date_format' => [
                'type'     => 'string',
                'renderer' => [
                    'class'   => 'Osec\Settings\Elements\SettingsSelect',
                    'tab'     => 'editing-events',
                    'label'   => __('Input date format', 'open-source-event-calendar'),
                    'options' => [
                        [
                            'text'  => __('Default (d/m/yyyy)', 'open-source-event-calendar'),
                            'value' => 'def',
                        ],
                        [
                            'text'  => __('US (m/d/yyyy)', 'open-source-event-calendar'),
                            'value' => 'us',
                        ],
                        [
                            'text'  => __('ISO 8601 (yyyy-m-d)', 'open-source-event-calendar'),
                            'value' => 'iso',
                        ],
                        [
                            'text'  => __('Dotted (d.m.yyyy)', 'open-source-event-calendar'),
                            'value' => 'dot',
                        ],
                    ],
                ],
                'default'  => 'def',
            ],
            'input_24h_time' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'editing-events',
                    'label' => __(
                        ' Use 24h time in time pickers',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],

            'strict_compatibility_content_filtering' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'advanced',
                    'label' => __(
                        'Strict compatibility content filtering',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'skip_in_the_loop_check' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'advanced',
                    'label' => __(
                        'Skip in_the_loop() check
                            that protects against multiple calendar output',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Try enabling this option if your calendar does not appear on the calendar page,
                            or the event details do not appear on event pages.
                            It is needed for compatibility with a small number of themes that call
                            <code>the_content()</code> from outside of The Loop. Leave disabled otherwise,
                            and always with page builders such as Avada: with this option on, event details
                            can appear several times on event pages.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'osec_use_frontend_rendering' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'advanced',
                    'label' => __('Use frontend rendering.', 'open-source-event-calendar'),
                    'help'  => __(
                        'Renders calendar views on the client rather than the server;
                            significantly improves performance.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'render_css_as_link' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'advanced',
                    'label' => __(
                        'Link CSS in <code>&lt;head&gt;</code>
                            section when file cache is unavailable.',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Serve CSS as a link if file cache is not enabled rather than have
                            it output inline (recommended).',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'feeds_trust_server_ca' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'advanced',
                    'label' => __("Trust this server's CA certificates for feeds", 'open-source-event-calendar'),
                    'help'  => __(
                        'Feeds are fetched with certificate verification against the list of certificate
                            authorities that comes with WordPress. Enable to also accept certificates issued by
                            authorities installed on this server, such as a company or local certificate authority
                            ("cURL error 60: unable to get local issuer certificate").
                            Certificates are still verified.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'calendar_css_selector' => [
                'type'     => 'string',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsInput',
                    'tab'   => 'advanced',
                    'label' => __('Move calendar into this DOM element', 'open-source-event-calendar'),
                    'type'  => 'normal',
                    'help'  => __(
                        'Optional. Use this JavaScript-based shortcut to place the
                            calendar a DOM element other than the usual page content container
                            if you are unable to create an appropriate page template
                            for the calendar page. To use, enter a CSS selcctor that evaluates to a single DOM element.
                            Any existing markup found within the target will be replaced by the
                            calendar. Will only work if selector is outside the page content loop.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => '',
            ],
            'edit_robots_txt' => [
                'type'     => 'string',
                'renderer' => [
                    'class'    => 'Osec\Settings\Elements\SettingsTextarea',
                    'tab'      => 'advanced',
                    'label'    => __('What Osec adds to your robots.txt file', 'open-source-event-calendar'),
                    'type'     => 'normal',
                    'rows'     => 6,
                    'readonly' => 'readonly',
                    'help'     => __(
                        'The Robot Exclusion Standard, also known as the Robots Exclusion Protocol or
                        <code><a href="https://en.wikipedia.org/wiki/Robots.txt" target="_blank">robots.txt</a></code>
                        protocol, is a convention for cooperating web crawlers and other web robots
                        about accessing all or part of a website that is otherwise publicly viewable.<br />
                        The file is dynamically created using <a href="/?robots=1" target="_blank">/?robots=1</a>
                        and should map to <a href="/robots.txt" target="_blank">/robots.txt</a>
                        If you maintain a static robots.txt you should copy over above directives.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => __('Save settings and reload page to generate.', 'open-source-event-calendar'),
            ],
            'ics_cron_freq' => [
                'type'    => 'string',
                'default' => 'hourly',
            ],
            'display_print_button' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        'Display print icon',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Display print icon to print calendar without site header or footer.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'always_use_calendar_timezone' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'viewing-events',
                    'label' => __(
                        'Display events in calendar time zone',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'If this box is checked events will appear in the calendar time zone with time zone
                            information displayed on the event details page.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'feature_event_location' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'features',
                    'label' => __(
                        'Enable event location',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Add and display event location information.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'feature_use_excerpt' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'features',
                    'label' => __(
                        'Enable excerpt',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Allow custom excerpts and use them where appropriate. Falling back to autogenerated excerpts.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'show_location_in_title' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckboxFeatureEventLocation',
                    'tab'   => 'location',
                    'label' => __(
                        'Show location in event titles in calendar views',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'feature_event_location_maps' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckboxFeatureEventLocation',
                    'tab'   => 'location',
                    'label' => __(
                        'Enable maps for event location',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Add and display event location maps. Requires event locations.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'hide_maps_until_clicked' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckboxFeatureEventLocationMaps',
                    'tab'   => 'location',
                    'label' => __(
                        ' Hide Maps until clicked',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'geocoder_service_url' => [
                'type'     => 'string',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsInput',
                    'tab'   => 'location',
                    'label' => __('Address search service (Nominatim API URL)', 'open-source-event-calendar'),
                    'type'  => 'url',
                    'pattern' => 'https://.+',
                    'pattern_hint' => __(
                        'Enter the https URL of a Nominatim-compatible address search service,
                            e.g. https://nominatim.example.org/. Other services and http URLs are not accepted.',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Leave empty to use the public OpenStreetMap Nominatim service
                            (https://nominatim.openstreetmap.org/). Enter the https URL of your own
                            Nominatim-compatible service to use that instead. Searches go from the editor\'s
                            browser directly to this service.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => '',
            ],
            'geocoder_search_as_you_type' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'location',
                    'label' => __(
                        'Search addresses while typing',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Off: the address search runs when you press Enter. The usage policy of the public
                            Nominatim service forbids searching while typing, so enable this only with your own
                            address search service.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'display_gmap_link' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'location',
                    'label' => __(
                        'Display link to google maps',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'display_osm_link' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'location',
                    'label' => __(
                        'Display link to OpenStreetMaps',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'location_maps_zoom' => [
                'type'     => 'int',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsInput',
                    'tab'   => 'location',
                    'label' => __('Map zoom level', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append'   => '[0-28]',
                ],
                'default'  => 15,
            ],
            'location_maps_max_zoom' => [
                'type'     => 'int',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsInput',
                    'tab'   => 'location',
                    'label' => __('Map max zoom level', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append'   => '[0-28]',
                ],
                'default'  => 20,
            ],
            'location_maps_map_height' => [
                'type'     => 'string',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsInput',
                    'tab'   => 'location',
                    'label' => __('Map height (frontend)', 'open-source-event-calendar'),
                    'type'   => 'append',
                    'append'   => '[CSS length units]',
                    'help'  => __(
                        'It is recommended to use absolute values like rem or px.
                        Leaflet sets its own font-size, placeholder- and map-height may vary using em.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => '20rem',
            ],
            'geo_region_biasing' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'location',
                    'label' => __(
                        'Limit the address search to the country of the site language
                            (e.g. en_US: USA only)',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'feature_organizer_contact' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'features',
                    'label' => __(
                        'Enable organizer contact',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Add and display organizer contact information for events.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'feature_allow_coast' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'features',
                    'label' => __(
                        'Enable Event cost and Tickets ',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Add and display event coast and buy tickets url.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'feature_allow_comments' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'features',
                    'label' => __(
                        'Enable comments on events',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Enables comments on events post type.',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => false,
            ],
            'feature_shortcodes' => [
                'type'     => 'bool',
                'renderer' => [
                    'class' => 'Osec\Settings\Elements\SettingsCheckbox',
                    'tab'   => 'features',
                    'label' => __(
                        'Enable Shortcodes',
                        'open-source-event-calendar'
                    ),
                    'help'  => __(
                        'Enables Osec shortcodes. Disabling will not remove any shortcodes from content, but hide them',
                        'open-source-event-calendar'
                    ),
                ],
                'default'  => true,
            ],
            'twig_cache'                             => [
                'type'     => 'string',
                'default'  => '',
            ],
        ];
    }

    /**
     * Register the standard setting values.
     *
     * @return void Method doesn't return.
     */
    protected function registerDefaultValues()
    {
        foreach ($this->defaultOptions as $key => $option) {
            $renderer = null;
            $value    = $option['default'];
            if (isset($option['renderer'])) {
                $renderer = $option['renderer'];
            }
            $this->register(
                $key,
                $value,
                $option['type'],
                $renderer,
                OSEC_VERSION
            );
        }
    }

    /**
     * Register new option to be used.
     *
     * @param  string  $option  Name of option.
     * @param  mixed  $value  The value.
     * @param  string  $type  Option type to be used for validation.
     * @param  array  $renderer  Name of class to render the option.
     *
     * @return Settings Instance of self for chaining.
     */
    public function register(
        $option,
        mixed $value,
        $type,
        $renderer,
        $version = '2.0.0'
    ) {
        if ('deprecated' === $type) {
            unset($this->options[$option]);
        } elseif (
            ! isset($this->options[$option]) ||
            ! isset($this->options[$option]['version']) ||
            (string)$this->options[$option]['version'] !== (string)$version ||
            (
                isset($renderer['label']) &&
                isset($this->options[$option]['renderer']) &&
                (string)$this->options[$option]['renderer']['label'] !== (string)$renderer['label']
            ) ||
            (
                isset($renderer['help']) &&
                (! isset($this->options[$option]['renderer']['help']) || // handle the case when you are adding help
                 (string)$this->options[$option]['renderer']['help'] !== (string)$renderer['help'])
            )
        ) {
            $this->options[$option] = [
                'value'   => (isset($this->options[$option]))
                    ? $this->options[$option]['value']
                    : $value,
                'type'    => $type,
                'version' => $version,
            ];
            if (null !== $renderer) {
                $this->options[$option]['renderer'] = $renderer;
            }
        }

        return $this;
    }

    /**
     * Update translated strings, after introduction of `_noop` functions.
     *
     * @return void
     */
    protected function updateNameTranslations()
    {
        $translations = $this->defaultOptions['enabled_views']['default'];
        $current      = $this->get('enabled_views');
        foreach ($current as $key => $view) {
            if (isset($translations[$key])) {
                $current[$key]['longname'] = $translations[$key]['longname'];
            }
        }
        $this->set('enabled_views', $current);
    }

    /*
     * Remove any (temp) content created by this class.
     */

    /**
     * Do things required on plugin updates.
     *
     * Runs if OSEC_VERSION does not match $options['calendar_page_id']['version'].
     */
    public function perform_upgrade_actions($stored_options)
    {
        // Remove deprecated settings if necessary.
        if (is_array($stored_options)) {
            foreach ($stored_options as $id => $data) {
                if (!isset($this->defaultOptions[$id])) {
                    unset($this->options[$id]);
                }
            }
        }
        $options = $this->app->options;
        $options->set('osec_force_flush_rewrite_rules', true, true);
        FrontendCssController::factory($this->app)->request_compile();
        $options->set(ThemeLoader::OPTION_FORCE_CLEAN, true, true);
        // Rows now (pages without CSS state link the compiling route), the 1.1.x CSS files in a week (cached pages).
        FrontendCssController::factory($this->app)->migrate_legacy();
    }
}
