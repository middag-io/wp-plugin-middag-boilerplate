<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\Core;

use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\WordPress\Admin\AdminRouteRegistrar;
use Middag\WordPress\Http\Routing\RestRouteRegistrar;
use Middag\WordPress\Http\Routing\WpRouter;
use Middag\WordPress\Runtime\WpKernel;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Core\ProductHookFacade;
use Middag\WpBoilerplate\Domain\Widget\SyncWidgetsService;
use Middag\WpBoilerplate\Integration\OptionalVendor\WidgetPanelRegistrar;
use Middag\WpBoilerplate\Tests\Support\KernelHarness;
use Middag\WpBoilerplate\UI\WidgetPageController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\HttpKernelInterface;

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

        // Discovered services resolve with their whole graph (repository,
        // connection, clock) through autowiring.
        self::assertInstanceOf(SyncWidgetsService::class, Kernel::get(SyncWidgetsService::class));
        self::assertInstanceOf(WidgetPageController::class, Kernel::get(WidgetPageController::class));

        // The explicit definitions of services() and the framework's kernel.
        self::assertInstanceOf(AdminRouteRegistrar::class, Kernel::get(AdminRouteRegistrar::class));
        self::assertInstanceOf(RestRouteRegistrar::class, Kernel::get(RestRouteRegistrar::class));
        self::assertInstanceOf(HttpKernelInterface::class, Kernel::get(HttpKernelFactory::KERNEL_ID));

        // The plugin's facade slot is bound to this container: the hook
        // facade resolves the plugin's own hook manager.
        self::assertSame(Kernel::get(HookManagerInterface::class), ProductHookFacade::getFacadeRoot());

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

        foreach (['init', 'rest_api_init', 'admin_menu', 'admin_init', 'admin_enqueue_scripts'] as $hook) {
            self::assertCount(1, KernelHarness::actionCallbacks($hook), $hook);
        }
    }

    public function testTheOptionalVendorGlueIsNotAService(): void
    {
        KernelHarness::boot();

        $this->expectExceptionMessageMatches('/WidgetPanelRegistrar/');
        Kernel::get(WidgetPanelRegistrar::class);
    }
}
