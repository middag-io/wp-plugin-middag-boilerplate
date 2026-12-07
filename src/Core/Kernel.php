<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Core;

use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\WordPress\Admin\AdminPageFallbackInterface;
use Middag\WordPress\Admin\AdminRouteRegistrar;
use Middag\WordPress\Admin\MenuPage;
use Middag\WordPress\Bus\MessengerCommandRegistrar;
use Middag\WordPress\Bus\MessengerConsole;
use Middag\WordPress\Definition\DefinitionRegistrar;
use Middag\WordPress\Definition\PostTypeDefinition;
use Middag\WordPress\Http\Routing\RestRouteRegistrar;
use Middag\WordPress\Http\Routing\WpRouter;
use Middag\WordPress\Runtime\WpKernel;
use Middag\WordPress\Runtime\WpPluginOptions;
use Middag\WordPress\Security\CapabilityRegistrar;
use Middag\WordPress\Security\WpCapabilityMap;
use Middag\WpBoilerplate\Api\V1\WidgetController;
use Middag\WpBoilerplate\Domain\Widget\Command\SyncWidgets;
use Middag\WpBoilerplate\Domain\Widget\WidgetSchema;
use Middag\WpBoilerplate\UI\AdminPageFallback;
use Middag\WpBoilerplate\UI\WidgetPageController;
use Middag\WpBoilerplate\WordPress\Message\SyncWidgetsHandler;
use Middag\WpBoilerplate\WordPress\Settings\WidgetSettings;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use wpdb;

/**
 * The plugin's kernel: the one class that boots the plugin.
 *
 * The adapter's {@see WpKernel} owns the boot sequence, the container, the
 * failure boundary and the lifecycle; this class only supplies the plugin's
 * values. Services are found by the framework's {@see ServiceDiscovery} over
 * `src/` (see {@see moduleDirectories()}), hook classes implement the
 * framework's `HookRegisterInterface` and are registered by the adapter at
 * boot, and {@see wire()} adds the entry hooks (CPT, REST, admin, WP-CLI).
 * The hourly widget sync is a recurring command on the bus
 * ({@see SyncWidgets}), queued and retried by the adapter's transport.
 *
 * The main file calls {@see init()} on `plugins_loaded`, {@see activate()} and
 * {@see deactivatePlugin()} as the lifecycle hooks; `uninstall.php` calls
 * {@see uninstall()}.
 */
final class Kernel extends WpKernel
{
    /** The component name: menu slug, REST namespace, nonce actions, mount id. */
    public const string COMPONENT = 'middag-boilerplate';

    /** The WordPress capability that manages widgets and the settings, granted to administrators on activation. */
    public const string MANAGE_CAPABILITY = 'mdgbp_manage';

    /** The domain key an `#[Auth]` names; the capability map turns it into {@see MANAGE_CAPABILITY}. */
    public const string MANAGE_KEY = 'widgets.manage';

    /** The WP-CLI root of the plugin's operator commands: `wp mdgbp failed ...`, `wp mdgbp recurring run ...`. */
    public const string CLI_ROOT = 'mdgbp';

    /** The prefix of the plugin's tables, after the site's `$wpdb->prefix`. */
    public const string TABLE_PREFIX = 'mdgbp_';

    /**
     * The schema version of the plugin's tables; raise it with every schema
     * change. 2 adds the messenger failure table.
     */
    private const int SCHEMA_VERSION = 2;

    /**
     * Capabilities granted per role on activation and revoked on deactivation.
     * A role absent on a site is skipped.
     *
     * @var array<string, list<string>>
     */
    private const array CAPABILITIES_BY_ROLE = [
        'administrator' => [self::MANAGE_CAPABILITY],
    ];

    /**
     * The deactivation hook. The adapter's {@see WpKernel::deactivate()}
     * clears its own state (container dump, rewrite rules, the recurring
     * schedule, parked messages) and has no hook for the plugin's, so this
     * wrapper adds it: the capabilities the plugin granted. The container is
     * not read.
     *
     * WordPress passes `$networkWide` for a network deactivation on
     * multisite; every site of the network is then cleaned, not only the
     * current one.
     */
    public static function deactivatePlugin(bool $networkWide = false): void
    {
        if (!$networkWide || !is_multisite()) {
            self::deactivateSite();

            return;
        }

        foreach (self::siteIds() as $blogId) {
            switch_to_blog($blogId);
            self::deactivateSite();
            restore_current_blog();
        }
    }

    protected static function plugin(): WpPluginOptions
    {
        return new WpPluginOptions(
            pluginFile: \dirname(__DIR__, 2) . '/middag-boilerplate.php',
            componentName: self::COMPONENT,
            tablePrefix: self::TABLE_PREFIX,
            schemaVersion: self::SCHEMA_VERSION,
            // The map's own capabilities are the ones the registrar grants,
            // so the two cannot drift.
            capabilities: new WpCapabilityMap([self::MANAGE_KEY => self::MANAGE_CAPABILITY], self::capabilities()->declared()),
            failureTable: true,
        );
    }

    protected static function facadeBase(): string
    {
        return PluginFacade::class;
    }

    protected static function hookFacade(): string
    {
        return PluginHookFacade::class;
    }

    protected static function modelBase(): string
    {
        return PluginModel::class;
    }

    /**
     * The bus: one async transport and the durable failure transport on the
     * plugin's failure table. The async transport queues on Action Scheduler
     * when a plugin of the site ships it, and on WP-Cron single events
     * otherwise. The widget sync is routed to it: its recurring schedule only
     * enqueues it, a failed run is retried, and a run that keeps failing
     * stays in the failure table for `wp mdgbp failed show|retry|remove`.
     */
    protected static function messengerOptions(): MessengerOptions
    {
        return new MessengerOptions(
            transports: [
                'async' => new TransportOptions('wp-action-scheduler://default'),
                'failed' => new TransportOptions('wp-failure://default?table=' . self::TABLE_PREFIX . 'messenger_failures'),
            ],
            failureTransport: 'failed',
            routing: [SyncWidgets::class => ['async']],
        );
    }

    /**
     * One module row: every class under `src/` is a service, except:
     *
     * - the framework's default exclusions (`Entity`, `Dto`, `Domain/Model`);
     * - `Core/`, the composition root, which is not a service;
     * - `Event/` directories, which hold event objects, not services;
     * - `Integration/OptionalVendor/`, whose classes extend a base that only
     *   exists when a third-party plugin is active; discovering them would
     *   fail the build on a site without it. `OptionalVendorHooks` builds them
     *   by hand behind a guard.
     *
     * A command under `Command/` is discovered too: its `#[RecurringCommand]`
     * puts it on the schedule, and Symfony keeps it out of the container.
     */
    protected static function moduleDirectories(): array
    {
        return [[
            \dirname(__DIR__, 2),
            'Middag\WpBoilerplate\\',
            'exclude' => [
                ...ServiceDiscovery::DEFAULT_EXCLUDE,
                'Core',
                '**/Event',
                'Integration/OptionalVendor',
            ],
        ]];
    }

    protected static function schemaClasses(): array
    {
        return [WidgetSchema::class];
    }

    /**
     * The ids the WordPress callbacks of {@see wire()} read by id. The
     * library already lists its own (the REST and admin registrars, the
     * router, the settings registrar, the messenger console).
     */
    protected static function hostEntries(): array
    {
        return [
            WidgetPageController::class,
            WidgetSettings::class,
        ];
    }

    /**
     * The plugin's explicit definitions; they win over discovery.
     */
    protected static function services(ContainerBuilder $builder): void
    {
        // Controllers generate URLs by route name through the library's
        // router, which holds the admin routes. The library registers the
        // router, its route collection and the admin entry
        // (AdminRouteRegistrar) itself; it binds no UrlGeneratorInterface.
        $builder->setAlias(UrlGeneratorInterface::class, WpRouter::class);

        // A safe admin request on a path of the page that no route answers
        // renders this fallback instead of the library's plain 404.
        $builder->setAlias(AdminPageFallbackInterface::class, AdminPageFallback::class);
    }

    /**
     * Activation runs without a container: the adapter has already brought
     * the schema up to date and restored the recurring schedule. Grant the
     * capabilities and let WordPress rebuild its rewrite rules (with the CPT)
     * on the next request.
     */
    protected static function onActivate(): void
    {
        self::capabilities()->register();

        delete_option('rewrite_rules');
    }

    /**
     * Uninstall, after the adapter removed what it owns on the current site:
     * the container dump, the queued messages, the recurring schedule and the
     * failure table. Preservation first: the widget table, the notes, the
     * settings and the capability are removed only when the site owner opts
     * in with `define('MDGBP_UNINSTALL_PURGE', true);` in wp-config.php. On
     * multisite this purge cleans every site of the network; the adapter's
     * own cleanup covers the current site only.
     *
     * It needs no service, so it stays here, container-free. A plugin whose
     * uninstall needs its services (a remote API to tell, a repository with
     * its own cleanup) lists the adapter's `PluginUninstallInterface` in
     * {@see hostEntries()}: the kernel then boots on uninstall and runs that
     * entry first.
     */
    protected static function onUninstall(): void
    {
        if (!is_multisite()) {
            self::uninstallSite();

            return;
        }

        foreach (self::siteIds() as $blogId) {
            switch_to_blog($blogId);
            self::uninstallSite();
            restore_current_blog();
        }
    }

    protected function wire(): void
    {
        $this->on('init', static function (): void {
            // Native WordPress content beside the custom table: a CPT.
            (new DefinitionRegistrar())->register([
                new PostTypeDefinition('mdgbp_note', 'Note', 'Notes', args: [
                    'public' => true,
                    'show_in_rest' => true,
                    'supports' => ['title', 'editor'],
                    'menu_icon' => 'dashicons-sticky',
                ]),
            ]);
        });

        // REST: the controller lists its routes under middag-boilerplate/v1.
        $this->on('rest_api_init', static function (): void {
            $registrar = self::get(RestRouteRegistrar::class);
            if ($registrar instanceof RestRouteRegistrar) {
                $registrar->addController(WidgetController::class);
                $registrar->register();
            }
        });

        $this->on('admin_menu', static function (): void {
            $router = self::get(WpRouter::class);
            $admin = self::get(AdminRouteRegistrar::class);
            $settings = self::get(WidgetSettings::class);

            if (!$router instanceof WpRouter || !$admin instanceof AdminRouteRegistrar || !$settings instanceof WidgetSettings) {
                return;
            }

            $router->scanAnnotations(self::container(), WidgetPageController::class);
            $admin->register(new MenuPage('MIDDAG Boilerplate', 'MIDDAG Boilerplate', self::MANAGE_KEY, 'dashicons-screenoptions'), []);

            // A native Settings API page under the same menu: the plugin is
            // not only Inertia.
            $settings->addPage($admin->menuSlug());
        });

        $this->on('admin_init', static function (): void {
            $settings = self::get(WidgetSettings::class);
            if ($settings instanceof WidgetSettings) {
                $settings->register();
            }

            // The admin entry: on admin.php with this plugin's page, the
            // library matches the request, asks the kernel's access gate,
            // runs the route and emits its response before WordPress prints
            // the admin shell. On any other admin request it does nothing.
            self::handle();
        });

        $this->on('admin_enqueue_scripts', static function (string $hookSuffix): void {
            $admin = self::get(AdminRouteRegistrar::class);
            if (!$admin instanceof AdminRouteRegistrar || !\in_array($hookSuffix, $admin->pageHookSuffixes(), true)) {
                return;
            }

            // The SPA bundle, cache-busted by the plugin version. The page
            // object itself comes from the kernel's Inertia response.
            $assets = plugin_dir_url(self::plugin()->pluginFile) . 'assets/dist/';
            wp_enqueue_script(self::COMPONENT, $assets . 'app.js', [], \MIDDAG_BOILERPLATE_VERSION, true);
            wp_enqueue_style(self::COMPONENT, $assets . 'style.css', [], \MIDDAG_BOILERPLATE_VERSION);
        });

        // The operator commands of the bus: `wp mdgbp failed show|retry|remove`
        // over the failure table and `wp mdgbp recurring run SyncWidgets`.
        $this->on('cli_init', static function (): void {
            $console = self::get(MessengerConsole::class);
            if ($console instanceof MessengerConsole) {
                (new MessengerCommandRegistrar($console, self::CLI_ROOT))->register();
            }
        });
    }

    private static function capabilities(): CapabilityRegistrar
    {
        return new CapabilityRegistrar(self::CAPABILITIES_BY_ROLE);
    }

    /**
     * Every site of the network, with no page limit (`get_sites()` returns
     * 100 by default).
     *
     * @return list<int>
     */
    private static function siteIds(): array
    {
        return array_map(intval(...), get_sites(['fields' => 'ids', 'number' => 0]));
    }

    private static function deactivateSite(): void
    {
        self::deactivate();

        self::capabilities()->unregister();
    }

    private static function uninstallSite(): void
    {
        global $wpdb;

        if (!\defined('MDGBP_UNINSTALL_PURGE') || \MDGBP_UNINSTALL_PURGE !== true) {
            return;
        }

        $options = self::plugin();

        foreach ([...WidgetSettings::OPTIONS, SyncWidgetsHandler::LAST_RUN_OPTION, $options->versionOption()] as $option) {
            delete_option($option);
        }

        // The table name is built from the site prefix and constants, never
        // from input.
        if ($wpdb instanceof wpdb) {
            $wpdb->query('DROP TABLE IF EXISTS `' . $wpdb->prefix . $options->tablePrefix . 'widget`');
        }

        $noteIds = get_posts(['post_type' => 'mdgbp_note', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids']);
        foreach ($noteIds as $noteId) {
            wp_delete_post((int) $noteId, true);
        }

        self::capabilities()->unregister();
    }
}
