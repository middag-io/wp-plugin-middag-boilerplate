<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Domain\Widget\Event;

use Middag\WpBoilerplate\Domain\Widget\Widget;

/**
 * An event object: a widget was created.
 *
 * The domain dispatches it through the PSR-14 dispatcher it receives, which is
 * the plugin's Symfony EventDispatcher, the same one `Kernel::dispatch()`
 * uses. Listeners subscribe by type with `#[AsEventListener]`. Event classes
 * are values, not services: the kernel's discovery excludes `Event/`.
 */
final readonly class WidgetCreated
{
    public function __construct(public Widget $widget) {}
}
