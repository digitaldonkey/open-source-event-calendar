<?php

namespace Osec\App\Controller;

use Osec\App\Model\DatabaseCharset;
use Osec\App\Model\DatabaseSchema;
use Osec\App\Model\Date\DateFormatsFrontend;
use Osec\App\Model\Date\DT;
use Osec\App\Model\Date\Timezones;
use Osec\App\Model\Notifications\NotificationAdmin;
use Osec\App\Model\PostTypeEvent\ContentNotEmptyCheck;
use Osec\App\Model\PostTypeEvent\EditPostActions;
use Osec\App\Model\PostTypeEvent\EventEditing;
use Osec\App\Model\PostTypeEvent\EventParent;
use Osec\App\Model\PostTypeEvent\EventType;
use Osec\App\Model\PostTypeEvent\RobotsTxt;
use Osec\App\Model\Settings;
use Osec\App\View\Admin\AdminDateRepeatBox;
use Osec\App\View\Admin\AdminEventCategoryHooks;
use Osec\App\View\Admin\AdminPageAddEvent;
use Osec\App\View\Admin\AdminPageAllEvents;
use Osec\App\View\Admin\AdminPageDebugCapabilities;
use Osec\App\View\Admin\AdminPageDebugOptions;
use Osec\App\View\Admin\AdminPageManageFeeds;
use Osec\App\View\Admin\AdminPageManageTaxonomies;
use Osec\App\View\Admin\AdminPageManageThemes;
use Osec\App\View\Admin\AdminPageSettings;
use Osec\App\View\Admin\AdminPageThemeOptions;
use Osec\App\View\Calendar\CalendarPageView;
use Osec\App\View\Calendar\CalendarShortcodeView;
use Osec\App\View\Event\EventAvatarView;
use Osec\App\View\Event\EventContentView;
use Osec\App\View\Event\EventPostView;
use Osec\App\View\Event\EventSingleView;
use Osec\App\View\WpPluginActonLinks;
use Osec\App\WpmlHelper;
use Osec\Bootstrap\App;
use Osec\Bootstrap\EnvironmentCheck;
use Osec\Cache\CacheMemory;
use Osec\Command\CommandResolver;
use Osec\Exception\ConstantsNotSetException;
use Osec\Exception\DatabaseErrorException;
use Osec\Exception\Exception;
use Osec\Exception\ScheduleException;
use Osec\Exception\TimezoneException;
use Osec\Http\Request\Request;
use Osec\Http\Request\RequestParser;
use Osec\Http\Request\RequestRedirect;
use Osec\Theme\ThemeFinder;
use Osec\Theme\ThemeLoader;
use ErrorException;
use WP_Post;

/**
 * The front controller of the plugin.
 *
 * @since      2.0
 * @author     Time.ly Network Inc.
 * @package App
 *
 * @replaces Ai1ec_Front_Controller
 */
class BootstrapController
{
    /**
     * @var App The Object registry.
     */
    protected App $app;

    /**
     * @var bool Whether the domain has allredy been loaded or not.
     */
    protected bool $isTextdomainLoaded = false;

    /**
     * @var RequestParser Instance of the request pa
     */
    protected RequestParser $request;

    /**
     * @var array
     */
    protected ?array $defaultTheme;

    /**
     * Initializes Osec App.
     */
    public function __construct(App $app)
    {
        // Initialize default theme.
        $this->defaultTheme = [
            'theme_dir'  => OSEC_DEFAULT_THEME_PATH,
            'theme_root' => OSEC_DEFAULT_THEME_ROOT,
            'theme_url'  => OSEC_THEMES_URL . '/' . OSEC_DEFAULT_THEME_NAME,
            'stylesheet' => OSEC_DEFAULT_THEME_NAME,
        ];
        ob_start();

        $this->doBootstrap($app);
        $this->createWpActions();

        ShutdownController::factory($this->app)->register('ob_get_clean');
        add_action('init', $this->register_extensions(...), 1);
        add_action('init', [$this, 'verifyCache'], 1);
    }

    /**
     * Initialize the system.
     *
     * Perform all the inizialization needed for the system.
     * Throws some uncatched exception for critical failures.
     * Plugin will be disabled by the exception handler on those failures.
     *
     * @return void Method does not return
     *
     * @throws ConstantsNotSetException
     */
    protected function doBootstrap(App $app): void
    {
        $this->app = $app;
        $exception = null;

        // phpcs:disable Generic.CodeAnalysis.EmptyStatement.DetectedCatch
        try {
            DT::require_php_timezone_utc();

            $this->request = RequestParser::factory($this->app);

            // Load the css if needed
            // ==================================
            // = Add the hook to render the css =
            // ==================================
            if (RequestParser::has_param(FrontendCssController::REQUEST_CSS_PARAM)) {
                // We need to wait for the extension to be registered if the css
                // needs to be compiled. Will find a better way when compiling css.
                $css_controller = FrontendCssController::factory($this->app);
                add_action('init', [$css_controller, 'render_css'], 2);
            }

            // Initialize the crons
            Scheduler::factory($this->app)->delete('osec_n_cron');
            // set the default theme if not set
            $this->verifyTheme();
        } catch (ConstantsNotSetException | TimezoneException $error) {
            // This is blocking, throw it and disable the plugin
            $exception = $error;
        } catch (ScheduleException) {
            // not blocking
        }
        // phpcs:enable

        if (null !== $exception) {
            throw $exception;
        }
    }

    /**
     * Keeps the option osec_current_theme usable: sets the default theme if none is set or the value is invalid,
     * and finds the theme again by name when its folder is no longer at the stored path.
     *
     * @uses apply_filters() Calls 'osec_pre_save_current_theme' hook to allow
     *       overwriting of theme information before being stored.
     */
    protected function verifyTheme(): void
    {
        $theme = $this->app->options->get('osec_current_theme', []);
        $valid = ! empty($theme) && self::is_valid_theme($theme);
        if ($valid && is_dir($theme['theme_dir'])) {
            return;
        }

        // The stored paths are absolute, so a site moved to another path or a renamed plugin folder leaves them
        // stale (T11): the same theme by name, Theme Options kept.
        if ($valid) {
            $found = ThemeFinder::factory($this->app)->find_theme($theme['stylesheet']);
            if (null !== $found) {
                $found = $this->pre_save_theme($found);
                $this->app->options->set('osec_current_theme', $found);
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a stale setting repaired.
                error_log(
                    sprintf(
                        'osec: calendar theme folder %s not found, theme "%s" now read from %s.',
                        $theme['theme_dir'],
                        $found['stylesheet'],
                        $found['theme_dir']
                    )
                );
                FrontendCssController::factory($this->app)->request_compile();

                return;
            }
        }

        // Undefined, a value the theme loader cannot use (T5: a fatal error on every request) or a theme that no
        // longer exists: the default theme.
        $default = $this->pre_save_theme($this->defaultTheme);
        $this->app->options->set('osec_current_theme', $default);
        if (empty($theme)) {
            return;
        }

        if ($valid) {
            $log_message = sprintf('osec: calendar theme "%s" not found', $theme['stylesheet']);
            /* translators: 1: calendar theme name that was not found, 2: calendar theme name now used, e.g. plana */
            $notice = __(
                'The calendar theme "%1$s" was not found and has been replaced by the theme "%2$s".',
                'open-source-event-calendar'
            );
        } else {
            $log_message = sprintf(
                'osec: option osec_current_theme was %s',
                is_array($theme) ? 'an array without stylesheet, theme_dir or theme_url' : gettype($theme)
            );
            /* translators: %s: calendar theme name, e.g. plana */
            $notice = __(
                'The calendar theme setting was invalid and has been reset to the theme "%s".',
                'open-source-event-calendar'
            );
        }
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a broken setting repaired, for the admin.
        error_log(sprintf('%s, reset to the calendar theme "%s".', $log_message, $default['stylesheet']));
        NotificationAdmin::factory($this->app)->store(
            esc_html(
                ($valid
                    ? sprintf($notice, $theme['stylesheet'], $default['stylesheet'])
                    : sprintf($notice, $default['stylesheet'])
                ) . ' ' . __(
                    'Choose your calendar theme again under Events > Calendar Themes.',
                    'open-source-event-calendar'
                )
            ),
            'error',
            2,
            [NotificationAdmin::RCPT_ADMIN],
            true
        );
        // Theme Options stay (decision F4); the CSS is compiled for the new theme.
        FrontendCssController::factory($this->app)->request_compile();
    }

    /**
     * Runs a theme the bootstrap is about to store through the filter osec_pre_save_current_theme.
     *
     * @param  array  $theme  Value for the option osec_current_theme.
     *
     * @return array The filtered value if the theme loader can use it and its folder exists, else $theme.
     */
    private function pre_save_theme(array $theme): array
    {
        /**
         * Alter the calendar theme before the plugin stores it by itself: the default theme when none is set or the
         * setting is invalid, or the active theme found again by name when its folder moved (e.g. a site moved to
         * another path). Not called when an admin activates a theme.
         *
         * A value without stylesheet, theme_dir and theme_url, or whose theme_dir is not a folder, is ignored.
         *
         * @since 1.0
         *
         * @param  array  $theme  Keys theme_root, theme_dir, theme_url, stylesheet.
         */
        $filtered = apply_filters('osec_pre_save_current_theme', $theme);

        return self::is_valid_theme($filtered) && is_dir($filtered['theme_dir']) ? $filtered : $theme;
    }

    /**
     * Whether a value of the option osec_current_theme can be used by the theme loader.
     *
     * @param  mixed  $theme
     *
     * @return bool An array with non-empty strings in stylesheet, theme_dir and theme_url.
     */
    private static function is_valid_theme($theme): bool
    {
        if ( ! is_array($theme)) {
            return false;
        }
        foreach (['stylesheet', 'theme_dir', 'theme_url'] as $key) {
            if (empty($theme[$key]) || ! is_string($theme[$key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Initialize the dispatcher.
     *
     * TODO
     *   Maybe it makes sense to separate out admin/frontend actions
     *   to have a smaller footprint if not logged in?
     *
     * Complete this when writing the dispatcher.
     *
     * @return void
     */
    protected function createWpActions()
    {
        $app = $this->app;

        /**
         * Register a shortcode based block.
         */
        add_action('init', function () use ($app) {
            BlockController::factory($app)->registerCalendarBlock();
        });

        /**
         * Register Rest Endpoint.
         */
        add_action('init', function () use ($app) {
            RestController::factory($app)->registerApi();
        });

        /**
         * Add date formats on Settings-general.php
         */
        add_action('admin_init', function () use ($app) {
            EnvironmentCheck::factory($app);
            // Add taxonomies.
            AdminPageManageTaxonomies::factory($app)->add_taxonomy_actions();
            DateFormatsFrontend::factory($app);
        });

        add_action('init', function () use ($app) {
            EventType::factory($app)->register();
        }, 10, 1);

        add_filter('use_block_editor_for_post_type', function ($current_status, $post_type) {
            if ($post_type === OSEC_POST_TYPE) {
                return false;
            }
            return $current_status;
        }, 10, 2);

        // Initialize router
        add_action('init', $this->initialize_router(...), PHP_INT_MAX - 1);

        // Route the request.
        if (is_admin()) {
            add_action('init', $this->route_request(...));
        } else {
            add_action('template_redirect', $this->route_request(...));
        }

        ScriptsFrontendController::add_actions($app, is_admin());
        TrashController::add_actions($app, is_admin());
        FrontendCssController::add_actions($app, is_admin());
        EscapingRepairController::add_actions($app, is_admin());
        ExclusionRepairController::add_actions($app, is_admin());
        ThemeOverrideCheckController::add_actions($app, is_admin());

        add_action('pre_http_request', function ($status, $output, $url) use ($app) {
                Request::factory($app)->pre_http_request($status, $output, $url);
                return $status;
        }, 10, 3);

        add_action('init', function () use ($app) {
            ThemeLoader::factory($app)->clean_cache_on_upgrade();
        }, PHP_INT_MAX);

        add_action('wp_uninitialize_site', function (\WP_Site $site) use ($app) {
            ThemeLoader::factory($app)->delete_site_cache((int) $site->blog_id);
        });

        add_filter('get_the_excerpt', function (string $post_excerpt) use ($app) {
            return EventContentView::factory($app)->get_the_excerpt($post_excerpt);
        });

        add_filter('robots_txt', function (string $output, bool $is_public) use ($app) {
             return RobotsTxt::factory($app)->rules($output, $is_public);
        }, 10, 2);

        add_filter('wp_robots', function (array $robots) use ($app) {
            return RobotsTxt::factory($app)->meta_robots($robots);
        });

        add_filter('osec_dbi_debug', function ($do_debug) use ($app) {
            return Request::factory($app)->debug_filter($do_debug);
        });

        // Child events are instances of a repeating Event.
        // They may be edited per instance, but are only
        // in the event_instance table by default.
        EventParent::add_actions($app, is_admin());

        // Category colors
        AdminEventCategoryHooks::add_actions($app, is_admin());
        // Image fallbacks
        EventAvatarView::add_actions($app, is_admin());


        add_shortcode(
            OSEC_SHORTCODE,
            function ($atts) use ($app) {
                if (EventContentView::factory($app)->is_filtering_content()) {
                    // No calendars inside event content, see EventContentView::is_filtering_content().
                    return '';
                }
                if (CalendarPageView::factory($app)->is_calendar_page_request()) {
                    // The calendar page shows its own calendar only.
                    return '';
                }
                if ($this->app->settings->get('feature_shortcodes')) {
                    $this->request::set_current_page(get_queried_object_id());
                    return wp_kses(
                        CalendarShortcodeView::factory($app)->shortcode($atts),
                        $this->app->kses->allowed_html_frontend()
                    );
                }
                // If disabled we will still replace any osec shortcodes
                // to avoid them being printed as content.
                return '';
            }
        );


        add_action(
            'updated_option',
            function ($option, $old_value, $value) use ($app) {
                Settings::factory($app)->wp_options_observer($option, $old_value, $value);
            },
            PHP_INT_MAX - 1,
            3
        );

        $pluginfile = OSEC_PLUGIN_NAME . '/' . OSEC_PLUGIN_NAME . '.php';
        add_filter(
            'plugin_action_links_' . $pluginfile,
            function ($actions) use ($app) {
                return WpPluginActonLinks::factory($app)->plugin_action_links($actions);
            }
        );

        if (is_admin()) {
            /**
             * Gets Ui Element Repeatbox
             *
             * On Event editing you may add a recurring event.
             * Ui is loaded via admin-ajax.php... action=osec_get_repeat_box&repeat=1&post_id=1295
             */
            add_action(
                'wp_ajax_osec_get_repeat_box',
                function () use ($app) {
                    AdminDateRepeatBox::factory($app)->get_repeat_box();
                }
            );

            /**
             * Dismiss notice handler
             *
             * Ui is loaded via admin-ajax.php... action=osec_dismiss_notice ...
             */
            add_action(
                'wp_ajax_osec_dismiss_notice',
                function () use ($app) {
                    NotificationAdmin::factory($app)->dismiss_notice();
                }
            );

            /**
             * save rrurle and convert it to text
             *
             * On Event editing you may add a recurring event.
             * Ui is loaded via admin-ajax.php... action=osec_get_repeat_box&repeat=1&post_id=1295
             */
            add_action(
                'wp_ajax_osec_rrule_to_text',
                function () use ($app) {
                    AdminDateRepeatBox::factory($app)->convert_rrule_to_text();
                }
            );

            add_filter(
                'site_status_tests',
                fn(array $tests) => DatabaseCharset::factory($app)->add_site_health_test($tests)
            );

            add_action('current_screen', function (\WP_Screen $current_screen) use ($app) {
                if (OSEC_POST_TYPE === $current_screen->post_type) {
                    DatabaseCharset::factory($app)->notify();
                }
                // Menu page Meta boxes.
                if (str_starts_with($current_screen->id, 'osec_event_page_')) {
                    $menu_slug = substr($current_screen->id, 16);
                    if (AdminPageThemeOptions::MENU_SLUG === $menu_slug) {
                        AdminPageThemeOptions::factory($app)->add_meta_box();
                    }
                    if (AdminPageManageFeeds::MENU_SLUG === $menu_slug) {
                        AdminPageManageFeeds::factory($app)->add_meta_box();
                    }
                    if (AdminPageSettings::MENU_SLUG === $menu_slug) {
                        AdminPageSettings::factory($app)->add_meta_box();
                    }
                }
                if ($current_screen->id === 'edit-osec_event') {
                    EditPostActions::factory($app)->add_bulk_action_duplicate_event($current_screen);
                }
            });

            add_action('admin_menu', function () use ($app) {
                AdminPageManageFeeds::factory($app)->add_page();
                AdminPageManageThemes::factory($app)->add_page();
                AdminPageThemeOptions::factory($app)->add_page();
                AdminPageSettings::factory($app)->add_page();

                if (OSEC_DEBUG) {
                    AdminPageDebugOptions::factory($app)->add_page();
                    AdminPageDebugCapabilities::factory($app)->add_page();
                }
            });

            add_action(
                'network_admin_notices',
                function () use ($app) {
                    NotificationAdmin::factory($app)->send();
                }
            );

            // Before send(): the notice must match the setting of this request, not of the settings save before it.
            add_action(
                'admin_notices',
                function () use ($app) {
                    Timezones::factory($app)->notify_fixed_offset();
                },
                9
            );

            add_action(
                'admin_notices',
                function () use ($app) {
                    NotificationAdmin::factory($app)->send();
                }
            );

            add_filter('post_row_actions', function ($actions, $post) use ($app) {
                return EditPostActions::factory($app)->duplicate_post_make_duplicate_link_row($actions, $post);
            }, 10, 2);

            add_action('add_meta_boxes', function () use ($app) {
                AdminPageAddEvent::factory($app)->event_meta_box_container();
            });

            // TODO
            // Quickedit
            // Populate Values via Js:
            // @see https://rudrastyh.com/wordpress/quick-edit-tutorial.html#populate-columns
            // Add Js for fields
            // Move somehow more up before Post Date?
            // We should have configurable fields Like Config Quickedit-field
            // });

            add_action(
                'edit_form_after_title',
                function (WP_Post $post) use ($app) {
                    AdminPageAddEvent::factory($app)->event_inline_alert($post);
                }
            );

            add_action(
                'save_post_' . OSEC_POST_TYPE,
                function (int $post_id, WP_Post $post, bool $isNew) use ($app) {
                    EventEditing::factory($app)->save_post($post_id, $post, $isNew);
                },
                10,
                3
            );

            add_filter(
                'wp_insert_post_data',
                function (array $data) use ($app) {
                    return EventEditing::factory($app)->wp_insert_post_data($data);
                },
                10,
                1
            );

            add_filter(
                'post_updated_messages',
                function ($messages) use ($app) {
                    return EventPostView::factory($this->app)->post_updated_messages($messages);
                }
            );

            /**
             * Rebuild cache
             *
             * You may also set wp_options osec_clean_twig_cache to "1" to enforce rescan.
             * Call with /wp-admin/admin-ajax.php?action=osec_rescan_cache.
             */
            add_action(
                'wp_ajax_osec_rescan_cache',
                function () use ($app) {
                    $loader = ThemeLoader::factory($this->app);
                    if ( ! $loader->is_rescan_allowed()) {
                        wp_send_json_error(null, 403);
                    }
                    $loader->ajax_clear_cache();
                }
            );

            add_action(
                'admin_enqueue_scripts',
                function ($hook_suffix) use ($app) {
                    ScriptsBackendController::factory($app)->admin_enqueue_scripts($hook_suffix);
                }
            );

            // If AdminPageAllEvents.
            AdminPageAllEvents::add_actions($app, is_admin());
        } else {
            // Is not "is_admin()"
            add_action(
                'the_post',
                function (WP_Post $post) use ($app) {
                    // Ensure that the Content area of Calendar page is not empty.
                    ContentNotEmptyCheck::factory($app)->check_content($post);
                },
                PHP_INT_MAX
            );

            add_action(
                'send_headers',
                function () use ($app) {
                    RequestRedirect::factory($app)->handle_categories_and_tags();
                }
            );
            EventSingleView::factory($app)->add_actions();
        }
        FeedsController::add_actions($app, is_admin());
    }

    /**
     * Initialize osec Environment
     *
     * @param  string  $osec_base_dir  Absolute path to this plugin root directory.
     *
     * @return static|null Null if the database schema is outdated and could not
     *                       be repaired in this request (failed or skipped) -
     *                       OSEC is not bootstrapped, but the rest of the site
     *                       is unaffected.
     */
    public static function createApp($osec_base_dir): ?self
    {
        /* @global $osec_base_url static Url pointing to plugin directory */
        global $osec_base_url;
        $osec_base_url = plugins_url(basename($osec_base_dir), basename($osec_base_dir));

        // Constants
        foreach (['constants-local.php', 'constants.php'] as $file) {
            if (is_file($osec_base_dir . '/' . $file)) {
                require_once $osec_base_dir . '/' . $file;
            }
        }
        if (! function_exists('osec_initiate_constants')) {
            throw new Exception(
                'No constant file was found.'
            );
        }
        if (function_exists('osec_initiate_constants_local')) {
            /** @noinspection PhpUndefinedFunctionInspection */
            osec_initiate_constants_local($osec_base_dir, $osec_base_url);
        }
        osec_initiate_constants($osec_base_dir, $osec_base_url);

        // Instantiate registry.
        /* @global $osec_app App Osec object Registry */
        global $osec_app;
        $osec_app = App::factory();

        try {
            if (! DatabaseSchema::factory($osec_app)->verifySqlSchema()) {
                // Outdated tables and no repair this request: don't run on them.
                return null;
            }
        } catch (DatabaseErrorException | ErrorException $error) {
            // This runs on every 'init' (not just activation), with no
            // caller-side try/catch - a genuine schema-repair failure must
            // not fatal every request. Skip bootstrapping OSEC for this
            // request (the rest of the site is unaffected) rather than
            // letting the exception propagate. Privileged requests retry
            // immediately, others after DatabaseSchema's failure backoff.
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate production logging of a rare schema-repair failure, not leftover debug code.
            error_log(
                'osec: schema verification failed, OSEC not bootstrapped for this request: ' . $error->getMessage()
            );

            return null;
        }

        return new self($osec_app);
    }

    /**
     * Compiles the CSS if FrontendCssController::COMPILED_CSS_CACHE_KEY is flagged.
     *
     * @see FrontendCssController::compile_flagged()
     */
    public function verifyCache()
    {
        FrontendCssController::factory($this->app)->compile_flagged();
    }

    /**
     * Let other objects access default theme
     *
     * @return array
     */
    public function get_default_theme()
    {
        return $this->defaultTheme;
    }

    /**
     * Notify extensions and pass them instance of objects registry.
     *
     * @return void
     */
    public function register_extensions()
    {
        /**
         * Do something after Osec App is loaded.
         *
         * @since 1.0
         *
         * @param  App  $app  Osec global app.
         */
        do_action('osec_loaded', $this->app);
    }

    /**
     * Execute commands if our plugin must handle the request.
     *
     * @wp_hook init
     *
     * @return void
     */
    public function route_request()
    {
        $this->processRequest();
        // get the resolver
        $resolver = new CommandResolver($this->app, $this->request);

        // get the command
        $commands = $resolver->get_commands();
        // if we have a command
        if (! empty($commands)) {
            foreach ($commands as $command) {
                $result = $command->execute();
                if ($command->stop_execution()) {
                    return $result;
                }
            }
        }
    }

    /**
     * Process_request function.
     *
     * Initialize/validate custom request array, based on contents of $_REQUEST,
     * to keep track of this component's request variables.
     *
     * @return void
     **/
    protected function processRequest()
    {
        $page_id = $this->app->settings->get('calendar_page_id');
        if (
            ! is_admin()
            && $page_id
            && is_page($page_id)
        ) {
            foreach (['cat', 'tag'] as $name) {
                $implosion = $this->addDefaults($name);
                if ($implosion) {
                    $this->request['osec_' . $name . '_ids'] = $implosion;
                    $_REQUEST['osec_' . $name . '_ids']      = $implosion;
                }
            }
        }
    }

    /**
     * addDefaults method
     *
     * Add (merge) default options to given query variable.
     *
     * @return string|NULL Modified variable values or NULL on failure
     *
     * @staticvar array          $mapper         Mapping of query names to
     *                                           default in settings
     */
    protected function addDefaults($name)
    {
        $settings = $this->app->settings;
        static $mapper = [
            'cat' => 'categories',
            'tag' => 'tags',
        ];
        $rq_name = 'osec_' . $name . '_ids';
        if (
            ! isset($mapper[$name]) ||
            ! property_exists($this->request, $rq_name)
        ) {
            return null;
        }
        $options  = explode(',', $this->request[$rq_name]);
        $property = 'default_' . $mapper[$name];
        $options  = array_merge(
            $options,
            $settings->get($property)
        );
        $filtered = [];
        foreach ($options as $item) { // avoid array_filter + is_numeric
            $item = (int)$item;
            if ($item > 0) {
                $filtered[] = $item;
            }
        }
        unset($options);
        if (empty($filtered)) {
            return null;
        }

        return implode(',', $filtered);
    }

    /**
     * Initializes the URL router used by our plugin.
     *
     * @wp_hook init
     *
     * @return void
     */
    public function initialize_router()
    {
        $settings = $this->app->settings;
        $cal_page = $settings->get('calendar_page_id');

        if (! $cal_page || $cal_page < 1) { // Routing may not be affected in any way if no calendar page exists.
            return null;
        }

        $wpml_helper = WpmlHelper::factory($this->app);
        $clang               = '';

        if ($wpml_helper->is_wpml_active()) {
            $trans = $wpml_helper
                ->get_wpml_translations_of_page(
                    $cal_page,
                    true
                );
            $clang = $wpml_helper->get_language();
            if (isset($trans[$clang])) {
                $cal_page = $trans[$clang];
            }
        }
        if (! get_post($cal_page)) {
            return null;
        }

        $page_link         = 'index.php?page_id=' . $cal_page;
        $pagebase_for_href = $wpml_helper::remove_language_from_url(
            get_page_link($cal_page),
            $clang
        );

        // save the page base to set up the factory later
        $cache = CacheMemory::factory($this->app);
        $cache->set('calendar_base_page', $pagebase_for_href);

        // If the calendar is set as the front page, disable permalinks.
        // They would not be legal under a Windows server. See:
        // https://issues.apache.org/bugzilla/show_bug.cgi?id=41441
        if (
            $this->app->options->get('permalink_structure')
            && (int)get_option('page_on_front') !== (int)$cal_page
        ) {
            $cache->set('permalinks_enabled', true);
        }
        $post = get_post($cal_page);
        Router::factory($this->app)->asset_base($post->post_name)->register_rewrite($page_link);
    }
}
