<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Unit\WordPress\Message;

use DateTimeImmutable;
use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\WpBoilerplate\Domain\Widget\Command\SyncWidgets;
use Middag\WpBoilerplate\Domain\Widget\Contract\WidgetRepositoryInterface;
use Middag\WpBoilerplate\Domain\Widget\Enum\WidgetStatus;
use Middag\WpBoilerplate\Domain\Widget\SyncWidgetsService;
use Middag\WpBoilerplate\Domain\Widget\Widget;
use Middag\WpBoilerplate\WordPress\Message\SyncWidgetsHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use ReflectionClass;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The recurring widget sync: its schedule, its payload round trip through
 * the queue, and what its handler records. bin/wp-smoke.sh runs it from the
 * queue on a real WordPress.
 */
#[CoversClass(SyncWidgetsHandler::class)]
#[CoversClass(SyncWidgets::class)]
final class SyncWidgetsHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public function testTheCommandRecursHourlyOnWpCron(): void
    {
        $declarations = (new ReflectionClass(SyncWidgets::class))->getAttributes(RecurringCommand::class);

        self::assertCount(1, $declarations);
        $recurring = $declarations[0]->newInstance();
        // A fixed frequency of 60 seconds or more runs on WP-Cron, with no
        // Action Scheduler needed.
        self::assertSame(3600, $recurring->every);
        self::assertNull($recurring->cron);
    }

    public function testThePayloadRoundTripsThroughTheQueue(): void
    {
        $command = new SyncWidgets();

        self::assertSame([], $command->toPayload());
        self::assertEquals($command, SyncWidgets::fromPayload($command->toPayload()));
    }

    #[DoesNotPerformAssertions]
    public function testTheHandlerRecordsTheActiveCountAndWhenItRan(): void
    {
        expect('update_option')
            ->once()
            ->with(SyncWidgetsHandler::LAST_RUN_OPTION, ['active' => 2, 'at' => '2026-12-07 10:00:00'], false)
            ->andReturn(true)
        ;

        $handler = new SyncWidgetsHandler(new SyncWidgetsService($this->repository()), new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-07 10:00:00');
            }
        });

        $handler(new SyncWidgets());
    }

    private function repository(): WidgetRepositoryInterface
    {
        return new class implements WidgetRepositoryInterface {
            public function store(Widget $widget): void {}

            public function ofId(int $id): ?Widget
            {
                return null;
            }

            public function allActive(): array
            {
                return [
                    new Widget(1, 'A', WidgetStatus::Active, '2026-01-01 00:00:00'),
                    new Widget(2, 'B', WidgetStatus::Active, '2026-01-01 00:00:00'),
                ];
            }
        };
    }
}
