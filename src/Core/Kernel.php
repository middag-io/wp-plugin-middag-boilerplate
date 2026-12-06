<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Core;

use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\WordPress\Admin\AdminRouteRegistrar;
use Middag\WordPress\Admin\MenuPage;
use Middag\WordPress\Cron\CronRegistrar;
use Middag\WordPress\Cron\Enum\CronInterval;
use Middag\WordPress\Definition\DefinitionRegistrar;
use Middag\WordPress\Definition\PostTypeDefinition;
use Middag\WordPress\Http\Auth\WpSessionAuthenticator;
use Middag\WordPress\Http\Contract\RequestAuthenticatorInterface;
use Middag\WordPress\Http\Contract\ResponseEmitterInterface;
use Middag\WordPress\Http\Contract\RouterInterface;
use Middag\WordPress\Http\PhpSapiEmitter;
use Middag\WordPress\Http\Routing\RestRouteRegistrar;
use Middag\WordPress\Http\Routing\WpRouter;
use Middag\WordPress\Runtime\WpKernel;
use Middag\WordPress\Runtime\WpProductOptions;
use Middag\WordPress\Security\CapabilityRegistrar;
use Middag\WordPress\Security\Enum\WpCapability;
use Middag\WordPress\Security\WpCapabilityMap;
use Middag\WpBoilerplate\Api\V1\WidgetController;
use Middag\WpBoilerplate\Domain\Widget\SyncWidgetsService;
use Middag\WpBoilerplate\Domain\Widget\WidgetSchema;
use Middag\WpBoilerplate\UI\AdminPageFallback;
use Middag\WpBoilerplate\UI\WidgetPageController;
use Middag\WpBoilerplate\WordPress\Settings\WidgetSettings;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouteCollection;
use wpdb;

/**
 * The plugin's kernel: the one class that boots the plugin.
 *
 * The adapter's {@see WpKernel} owns the boot sequence, the container, the
 * failure boundary and the lifecycle; this class only supplies the plugin's
 * values. Services are found by the framework's {@see ServiceDiscovery} over
 * `src/` (see {@see moduleDirectories()}), hook classes implement the
 * framework's `HookRegisterInterface` and are registered by the adapter at
 * boot, and {@see wire()} adds the entry hooks (CPT, cron, REST, admin).
 *
 * The main file calls {@see init()} on `plugins_loaded`, {@see activate()} and
 * {@see deactivatePlugin()} as the lifecycle hooks; `uninstall.php` calls
 * {@see uninstall()}.
 */
final class Kernel extends WpKernel
{
    /** The component name: menu slug, REST namespace, nonce actions, mount id. */
    public const string COMPONENT = 'middag-boilerplate';

    /** The WordPress capability that manages widgets, granted to administrators on activation. */
    public const string MANAGE_CAPABILITY = 'mdgbp_manage';

    /** The domain key an `#[Auth]` names; the capability map turns it into {@see MANAGE_CAPABILITY}. */
    public const string MANAGE_KEY = 'widgets.manage';

    /** The WP-Cron hook of the widget sync. */
    public const string SYNC_HOOK = 'mdgbp_sync';

    /** The schema version of the plugin's tables; raise it with every schema change. */
    private const int SCHEMA_VERSION = 1;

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
     * Deactivation: the adapter's cleanup (container dump, rewrite rules),
     * then the plugin's own: the scheduled sync and the granted capabilities.
     * The container is not read.
     */
    public static function deactivatePlugin(): void
    {
        self::deactivate();

        wp_clear_scheduled_hook(self::SYNC_HOOK);
        (new CapabilityRegistrar(self::CAPABILITIES_BY_ROLE))->unregister();
    }

    protected static function product(): WpProductOptions
    {
        return new WpProductOptions(
            pluginFile: \dirname(__DIR__, 2) . '/middag-boilerplate.php',
            componentName: self::COMPONENT,
            tablePrefix: 'mdgbp_',
            schemaVersion: self::SCHEMA_VERSION,
            capabilities: new WpCapabilityMap([self::MANAGE_KEY => self::MANAGE_CAPABILITY], [self::MANAGE_CAPABILITY]),
        );
    }

    protected static function facadeBase(): string
    {
        return ProductFacade::class;
    }

    protected static function hookFacade(): string
    {
        return ProductHookFacade::class;
    }

    protected static function modelBase(): string
    {
        return ProductModel::class;
    }

    protected static function messengerOptions(): MessengerOptions
    {
        return new MessengerOptions();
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
     * The ids the WordPress callbacks of {@see wire()} read by id.
     */
    protected static function hostEntries(): array
    {
        return [
            AdminRouteRegistrar::class,
            CronRegistrar::class,
            RestRouteRegistrar::class,
            SyncWidgetsService::class,
            WidgetPageController::class,
            WidgetSettings::class,
            WpRouter::class,
        ];
    }

    /**
     * The plugin's explicit definitions; they win over discovery.
     */
    protected static function services(ContainerBuilder $builder): void
    {
        // REST and admin authentication seam: the WordPress session. A product
        // that accepts tokens binds its own RequestAuthenticatorInterface here.
        $builder->register(RequestAuthenticatorInterface::class, WpSessionAuthenticator::class)
            ->setAutowired(true)
        ;

        // TODO(wordpress rc.5): the admin wiring below (router, route
        // collection, emitter, AdminRouteRegistrar) and the admin_init call
        // of handleInertiaRequest() in wire() are an rc.4-only workaround:
        // rc.4 does not wire the admin surface itself. From rc.5 on the
        // library registers AdminRouteRegistrar with its own arguments and
        // refuses a product definition of it, so this block is removed, and
        // AdminPageFallback and NonceSharedProps are revisited, when the
        // plugin moves to rc.5. composer.lock pins rc.4 until then.
        //
        // One route collection for the admin surface: the router's. The
        // kernel's RouterListener reads RouteCollection, so it is bound to the
        // collection the router fills, and the admin registrar matches the
        // same object.
        $builder->register(WpRouter::class, WpRouter::class);
        $builder->setAlias(RouterInterface::class, WpRouter::class);
        // Controllers generate URLs by route name through the same router.
        $builder->setAlias(UrlGeneratorInterface::class, WpRouter::class);
        $builder->register(RouteCollection::class, RouteCollection::class)
            ->setFactory([new Reference(WpRouter::class), 'getRoutes'])
        ;

        // TODO(wordpress rc.5): delete this binding. middag-io/wordpress
        // 2.0.0-rc.4 binds no ResponseEmitterInterface, so the plugin names
        // the library's @internal PhpSapiEmitter here as a stopgap; rc.5 binds
        // it itself. Do not copy this line into a product.
        $builder->register(ResponseEmitterInterface::class, PhpSapiEmitter::class);

        // The admin surface dispatches through the product's HTTP kernel; a
        // path or method no route answers goes to the fallback.
        $builder->register(AdminRouteRegistrar::class, AdminRouteRegistrar::class)
            ->setArguments([
                new Reference(HostComponentContextInterface::class),
                new Reference(WpRouter::class),
                new Reference(HttpKernelFactory::KERNEL_ID),
                new Reference(ResponseEmitterInterface::class),
                new Reference(AdminPageFallback::class),
            ])
        ;

        $builder->register(RestRouteRegistrar::class, RestRouteRegistrar::class)->setAutowired(true);
        $builder->register(CronRegistrar::class, CronRegistrar::class)->setAutowired(true);
    }

    /**
     * Activation runs without a container: the adapter has already brought
     * the schema up to date. Grant the capabilities and let WordPress rebuild
     * its rewrite rules (with the CPT) on the next request.
     */
    protected static function onActivate(): void
    {
        (new CapabilityRegistrar(self::CAPABILITIES_BY_ROLE))->register();

        delete_option('rewrite_rules');
    }

    /**
     * Uninstall, after the adapter removed the container dump. Preservation
     * first: by default only derived state (the scheduled sync) goes. The
     * widget table, the notes, the settings and the capability are removed
     * only when the site owner opts in with
     * `define('MDGBP_UNINSTALL_PURGE', true);` in wp-config.php. On multisite
     * every site of the network is cleaned.
     */
    protected static function onUninstall(): void
    {
        if (!is_multisite()) {
            self::uninstallSite();

            return;
        }

        foreach (get_sites(['fields' => 'ids']) as $blogId) {
            switch_to_blog((int) $blogId);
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

            $cron = self::get(CronRegistrar::class);
            if ($cron instanceof CronRegistrar) {
                $cron->addEvent(self::SYNC_HOOK, CronInterval::Hourly, static function (): void {
                    $sync = self::get(SyncWidgetsService::class);
                    if ($sync instanceof SyncWidgetsService) {
                        $sync->run();
                    }
                });
                $cron->register();
            }
        });

        // REST: classic controllers under the namespace middag-boilerplate/v1.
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
            $admin->register(new MenuPage('MIDDAG Boilerplate', 'MIDDAG Boilerplate', self::MANAGE_CAPABILITY, 'dashicons-screenoptions'), []);

            // A native Settings API page under the same menu: the plugin is
            // not only Inertia.
            add_submenu_page(
                $admin->menuSlug(),
                __('MIDDAG Boilerplate Settings', 'middag-boilerplate'),
                __('Settings', 'middag-boilerplate'),
                WpCapability::ManageOptions->value,
                WidgetSettings::PAGE,
                [$settings, 'renderPage'],
            );
        });

        // The Inertia XHR of the admin page is answered on admin_init, before
        // WordPress prints the admin shell. TODO(wordpress rc.5): rc.4-only,
        // see services(); rc.5 answers it inside the library.
        $this->on('admin_init', static function (): void {
            $settings = self::get(WidgetSettings::class);
            if ($settings instanceof WidgetSettings) {
                $settings->register();
            }

            $admin = self::get(AdminRouteRegistrar::class);
            if ($admin instanceof AdminRouteRegistrar) {
                $admin->handleInertiaRequest();
            }
        });

        $this->on('admin_enqueue_scripts', static function (string $hookSuffix): void {
            $admin = self::get(AdminRouteRegistrar::class);
            if (!$admin instanceof AdminRouteRegistrar || !\in_array($hookSuffix, $admin->pageHookSuffixes(), true)) {
                return;
            }

            // The SPA bundle, cache-busted by the plugin version. The page
            // object itself comes from the kernel's Inertia response.
            $assets = plugin_dir_url(self::product()->pluginFile) . 'assets/dist/';
            wp_enqueue_script(self::COMPONENT, $assets . 'app.js', [], \MIDDAG_BOILERPLATE_VERSION, true);
            wp_enqueue_style(self::COMPONENT, $assets . 'style.css', [], \MIDDAG_BOILERPLATE_VERSION);
        });
    }

    private static function uninstallSite(): void
    {
        global $wpdb;

        wp_clear_scheduled_hook(self::SYNC_HOOK);

        if (!\defined('MDGBP_UNINSTALL_PURGE') || \MDGBP_UNINSTALL_PURGE !== true) {
            return;
        }

        $options = self::product();

        foreach (['mdgbp_enabled', 'mdgbp_api_key', 'mdgbp_sync_interval', $options->versionOption()] as $option) {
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

        (new CapabilityRegistrar(self::CAPABILITIES_BY_ROLE))->unregister();
    }
}
