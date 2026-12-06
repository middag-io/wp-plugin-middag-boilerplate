<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\WordPress\Hook;

use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\Framework\Kernel\Contract\HookRegisterInterface;
use Middag\WordPress\Support\HookSupport;
use Middag\WpBoilerplate\Domain\Widget\WidgetService;

/**
 * A hook class: WordPress filters and actions live in a class, not in
 * scattered add_action calls. It implements the framework's
 * {@see HookRegisterInterface}, so discovery makes it a service, the
 * autoconfiguration tags it and the kernel calls {@see register()} at boot.
 * Its collaborators come by constructor injection.
 *
 * Here it exposes the active-widget count as a WordPress filter backed by the
 * injected domain service.
 */
final readonly class DemoHooks implements HookRegisterInterface
{
    public function __construct(private WidgetService $widgets) {}

    public function register(HookManagerInterface $hooks): void
    {
        HookSupport::addFilter('middag_boilerplate/active_widget_count', [$this, 'activeWidgetCount']);
    }

    public function activeWidgetCount(mixed $value = 0): int
    {
        return count($this->widgets->listActive());
    }
}
