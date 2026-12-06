<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\WordPress\Listener;

use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Domain\Widget\Enum\WidgetStatus;
use Middag\WpBoilerplate\Domain\Widget\Event\WidgetCreated;
use Middag\WpBoilerplate\Domain\Widget\Widget;
use Middag\WpBoilerplate\Tests\Support\KernelHarness;
use Middag\WpBoilerplate\WordPress\Listener\AnnounceWidgetCreated;
use PHPUnit\Framework\TestCase;
use stdClass;

use function Brain\Monkey\Actions\expectDone;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The `#[AsEventListener]` example: an event object dispatched with
 * `Kernel::dispatch()` reaches the discovered listener through the plugin's
 * Symfony EventDispatcher, and the listener passes it on as a string hook of
 * the HookManager and as a WordPress action.
 */
final class EventListenerExampleTest extends TestCase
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

    public function testTheListenerReceivesTheEventOfKernelDispatch(): void
    {
        KernelHarness::boot();

        $widget = new Widget(7, "O'Brien", WidgetStatus::Active, '2026-12-06 10:00:00');

        /** @var list<Widget> $heardByName */
        $heardByName = [];
        $hooks = Kernel::get(HookManagerInterface::class);
        self::assertInstanceOf(HookManagerInterface::class, $hooks);
        $hooks->addAction(AnnounceWidgetCreated::STRING_HOOK, static function (Widget $created) use (&$heardByName): void {
            $heardByName[] = $created;
        });

        expectDone(AnnounceWidgetCreated::WORDPRESS_HOOK)->once()->with($widget->toArray());

        $event = new WidgetCreated($widget);
        self::assertSame($event, Kernel::dispatch($event));

        self::assertSame([$widget], $heardByName);
    }

    public function testNoListenerRunsForAnEventNobodyListensTo(): void
    {
        KernelHarness::boot();

        expectDone(AnnounceWidgetCreated::WORDPRESS_HOOK)->never();

        $event = new stdClass();
        self::assertSame($event, Kernel::dispatch($event));
    }
}
