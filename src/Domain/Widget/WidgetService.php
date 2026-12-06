<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Domain\Widget;

use Middag\WpBoilerplate\Domain\Widget\Contract\WidgetRepositoryInterface;
use Middag\WpBoilerplate\Domain\Widget\Event\WidgetCreated;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Application service for widgets — pure orchestration over the repository
 * abstraction, the PSR-20 clock and the PSR-14 event dispatcher the framework
 * binds by default. Creating a widget dispatches {@see WidgetCreated}.
 *
 * Constructor injection, no static calls, no WordPress. A discovered service;
 * its {@see WidgetRepositoryInterface} argument resolves to the WordPress-layer
 * repository, the interface's only implementation.
 */
final readonly class WidgetService
{
    public function __construct(
        private WidgetRepositoryInterface $repository,
        private ClockInterface $clock,
        private EventDispatcherInterface $events,
    ) {}

    /**
     * @return list<Widget>
     */
    public function listActive(): array
    {
        return $this->repository->allActive();
    }

    public function create(WidgetData $data): Widget
    {
        $widget = new Widget(
            null,
            $data->name,
            $data->status,
            $this->clock->now()->format('Y-m-d H:i:s'),
        );

        $this->repository->store($widget);

        $this->events->dispatch(new WidgetCreated($widget));

        return $widget;
    }
}
