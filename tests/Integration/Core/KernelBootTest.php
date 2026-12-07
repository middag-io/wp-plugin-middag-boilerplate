<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\Core;

use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\WordPress\Admin\AdminRouteRegistrar;
use Middag\WordPress\Bus\MessengerConsole;
use Middag\WordPress\Http\Routing\RestRouteRegistrar;
use Middag\WordPress\Http\Routing\WpRouter;
use Middag\WordPress\Runtime\WpKernel;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Core\PluginHookFacade;
use Middag\WpBoilerplate\Integration\OptionalVendor\WidgetPanelRegistrar;
use Middag\WpBoilerplate\Tests\Support\KernelHarness;
use Middag\WpBoilerplate\UI\WidgetPageController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * Boots the plugin's real kernel (WordPress functions stubbed) and checks the
 * canonical boot: the adapter's WpKernel builds the container from service
 * discovery, binds the plugin's slots and runs wire().
 */
final class KernelBootTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        KernelHarness::setUp();
    }

    protected function tearDown(): void
    {
        KernelHarness::tearDown();
        tearDown();
        parent::tearDown();
    }

    public function testTheKernelBootsAndBuildsTheContainerByDiscovery(): void
    {
        KernelHarness::boot();

        self::assertSame('middag-boilerplate', Kernel::get(WpKernel::class)->component()->componentName());

        // A discovered host entry resolves with its whole graph (service,
        // repository, connection, clock) through autowiring.
        self::assertInstanceOf(WidgetPageController::class, Kernel::get(WidgetPageController::class));

        // The library's admin entry, the explicit definitions of services()
        // and the framework's kernel.
        self::assertInstanceOf(AdminRouteRegistrar::class, Kernel::get(AdminRouteRegistrar::class));
        self::assertInstanceOf(RestRouteRegistrar::class, Kernel::get(RestRouteRegistrar::class));
        self::assertInstanceOf(HttpKernelInterface::class, Kernel::get(HttpKernelFactory::KERNEL_ID));
        self::assertInstanceOf(MessengerConsole::class, Kernel::get(MessengerConsole::class));

        // The plugin's facade slot is bound to this container: the hook
        // facade resolves the plugin's own hook manager.
        self::assertSame(Kernel::get(HookManagerInterface::class), PluginHookFacade::getFacadeRoot());

        self::assertStringNotContainsString('failed to boot', KernelHarness::log());
    }

    public function testTheAdminRouterSharesTheKernelsRouteCollection(): void
    {
        KernelHarness::boot();

        $router = Kernel::get(WpRouter::class);
        self::assertInstanceOf(WpRouter::class, $router);

        $router->scanAnnotations(Kernel::container(), WidgetPageController::class);

        // The kernel's RouterListener matches against the same object the
        // router filled, so a route the admin registrar matched also runs.
        self::assertNotNull($router->getRoutes()->get('widget_index'));
        self::assertSame($router->getRoutes(), Kernel::container()->get(WpRouter::class)->getRoutes());
    }

    public function testWireAddsTheEntryHooks(): void
    {
        KernelHarness::boot();

        foreach (['init', 'rest_api_init', 'admin_menu', 'admin_init', 'admin_enqueue_scripts', 'cli_init'] as $hook) {
            self::assertCount(1, KernelHarness::actionCallbacks($hook), $hook);
        }
    }

    public function testTheAdminMenuCarriesTheMappedCapabilityOfTheManageKey(): void
    {
        /** @var list<string> $capabilities */
        $capabilities = [];
        stubs([
            '__' => static fn (string $text): string => $text,
            'add_menu_page' => static function (string $pageTitle, string $menuTitle, string $capability, string $slug) use (&$capabilities): string {
                $capabilities[$slug] = $capability;

                return 'toplevel_page_' . $slug;
            },
            'add_submenu_page' => static function (string $parent, string $pageTitle, string $menuTitle, string $capability, string $slug) use (&$capabilities): string {
                $capabilities[$slug] = $capability;

                return $parent . '_page_' . $slug;
            },
        ]);

        KernelHarness::boot();

        foreach (KernelHarness::actionCallbacks('admin_menu') as $callback) {
            $callback();
        }

        // The page names the domain key; the library's admin entry gives the
        // menu the WordPress capability the kernel's capability map maps it to.
        self::assertSame(Kernel::MANAGE_CAPABILITY, $capabilities[Kernel::COMPONENT] ?? null);

        $admin = Kernel::get(AdminRouteRegistrar::class);
        self::assertInstanceOf(AdminRouteRegistrar::class, $admin);
        self::assertSame(['toplevel_page_' . Kernel::COMPONENT], $admin->pageHookSuffixes());
    }

    public function testTheOptionalVendorGlueIsNotAService(): void
    {
        KernelHarness::boot();

        $this->expectExceptionMessageMatches('/WidgetPanelRegistrar/');
        Kernel::get(WidgetPanelRegistrar::class);
    }
}
