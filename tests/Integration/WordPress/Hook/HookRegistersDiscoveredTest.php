<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\WordPress\Hook;

use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Tests\Support\KernelHarness;
use Middag\WpBoilerplate\WordPress\Hook\DemoHooks;
use Middag\WpBoilerplate\WordPress\Hook\OptionalVendorHooks;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The hook classes implement the framework's HookRegisterInterface: service
 * discovery makes them services, the autoconfiguration tags them, and the
 * adapter's WpHookRegisters calls their register() at boot. The plugin calls
 * no registrar and names no hook directory.
 */
final class HookRegistersDiscoveredTest extends TestCase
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

    public function testEveryHookClassUnderSrcIsTaggedForTheHookRegisters(): void
    {
        KernelHarness::boot();

        $container = Kernel::container();
        self::assertInstanceOf(ContainerBuilder::class, $container);

        $classes = array_map(
            static fn (string $id): ?string => $container->findDefinition($id)->getClass(),
            array_keys($container->findTaggedServiceIds(KernelPasses::HOOK_REGISTER_TAG)),
        );
        sort($classes);

        self::assertSame([DemoHooks::class, OptionalVendorHooks::class], $classes);
    }

    public function testTheBootRegistersTheDiscoveredHooks(): void
    {
        KernelHarness::boot();

        // DemoHooks::register() ran during the boot, with no call by the plugin.
        $callbacks = KernelHarness::filterCallbacks('middag_boilerplate/active_widget_count');
        self::assertCount(1, $callbacks);
        self::assertIsArray($callbacks[0]);
        self::assertInstanceOf(DemoHooks::class, $callbacks[0][0]);
        self::assertSame('activeWidgetCount', $callbacks[0][1]);
    }

    public function testAFailedBootLeavesNoHookOfTheProduct(): void
    {
        // A broken database version option makes the schema upgrade throw
        // before the hook classes run: the kernel stays inert.
        KernelHarness::$options['mdgbp_schema_version'] = 0;
        unset($GLOBALS['wpdb']);

        Kernel::init();

        self::assertSame([], KernelHarness::filterCallbacks('middag_boilerplate/active_widget_count'));
        self::assertStringContainsString('failed to boot', KernelHarness::log());
    }
}
