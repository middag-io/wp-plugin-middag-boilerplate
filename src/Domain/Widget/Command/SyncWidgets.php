<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Domain\Widget\Command;

use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Framework\Bus\Contract\CommandInterface;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\WordPress\Message\SyncWidgetsHandler;

/**
 * The hourly widget sync, as a command on the bus.
 *
 * `#[RecurringCommand]` puts it on the plugin's schedule: a fixed frequency
 * of 60 seconds or more runs on WP-Cron, so the boilerplate needs no Action
 * Scheduler for it. Each tick dispatches the command; {@see Kernel} routes it
 * to the async transport, so the tick only enqueues it and
 * {@see SyncWidgetsHandler} runs it from the queue, with Symfony's retries
 * and the failure table behind it.
 *
 * A queued command implements the framework's `CommandInterface`: the
 * transport stores {@see toPayload()} as JSON, with no PHP serialization,
 * and rebuilds the command with {@see fromPayload()}. It carries data only,
 * never a service, and stays small: a queued message is at most 7936
 * characters. This one needs no data.
 */
#[RecurringCommand(every: 3600)]
final readonly class SyncWidgets implements CommandInterface
{
    public function toPayload(): array
    {
        return [];
    }

    public static function fromPayload(array $payload): static
    {
        return new self();
    }
}
