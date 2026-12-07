<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\WordPress\Message;

use Middag\WpBoilerplate\Domain\Widget\Command\SyncWidgets;
use Middag\WpBoilerplate\Domain\Widget\SyncWidgetsService;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Runs {@see SyncWidgets} from the queue: the domain service does the work,
 * and the handler records the outcome in an option the site can read.
 *
 * Discovery makes it a service and `#[AsMessageHandler]` binds it to the
 * command. It runs in a WP-Cron or Action Scheduler run, with no current
 * user: a handler that needs one gets its id from the message. Delivery is
 * at least once, so it stays idempotent: a second run only rewrites the same
 * record.
 */
#[AsMessageHandler]
final readonly class SyncWidgetsHandler
{
    /** The option that holds the last run: the active widget count and when it ran (UTC). */
    public const string LAST_RUN_OPTION = 'mdgbp_last_sync';

    public function __construct(
        private SyncWidgetsService $sync,
        private ClockInterface $clock,
    ) {}

    public function __invoke(SyncWidgets $command): void
    {
        update_option(self::LAST_RUN_OPTION, [
            'active' => $this->sync->run(),
            'at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ], false);
    }
}
