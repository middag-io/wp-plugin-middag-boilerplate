<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Domain\Widget;

use Middag\WpBoilerplate\Domain\Widget\Command\SyncWidgets;
use Middag\WpBoilerplate\Domain\Widget\Contract\WidgetRepositoryInterface;
use Middag\WpBoilerplate\WordPress\Message\SyncWidgetsHandler;

/**
 * The work of the widget sync. A real plugin would reconcile with an external
 * source here; the boilerplate counts the active widgets to prove the path
 * schedule → queue → handler → domain end to end.
 *
 * {@see SyncWidgetsHandler} runs it for the recurring {@see SyncWidgets}
 * command; it gets its repository by constructor injection and knows no
 * WordPress function.
 */
final readonly class SyncWidgetsService
{
    public function __construct(private WidgetRepositoryInterface $repository) {}

    public function run(): int
    {
        return count($this->repository->allActive());
    }
}
