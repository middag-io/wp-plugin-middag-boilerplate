<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\WordPress\Listener;

use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\WordPress\Support\HookSupport;
use Middag\WpBoilerplate\Domain\Widget\Event\WidgetCreated;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Listens to {@see WidgetCreated} and passes it on, showing the three ways
 * code talks in a plugin built on the libraries:
 *
 * - an EVENT (this listener): a typed object through the plugin's Symfony
 *   EventDispatcher, dispatched by the domain or by `Kernel::dispatch()`.
 *   Only this plugin's container hears it;
 * - a STRING HOOK (`widget.created`): the framework's HookManager, for
 *   extension points inside the plugin, by name, with no WordPress function;
 * - a WORDPRESS HOOK (`middag_boilerplate/widget_created`): `do_action`, for
 *   themes and other plugins of the site.
 *
 * Discovery makes this class a service; `#[AsEventListener]` registers it.
 */
final readonly class AnnounceWidgetCreated
{
    public const string STRING_HOOK = 'widget.created';

    public const string WORDPRESS_HOOK = 'middag_boilerplate/widget_created';

    public function __construct(private HookManagerInterface $hooks) {}

    #[AsEventListener]
    public function __invoke(WidgetCreated $event): void
    {
        $this->hooks->doAction(self::STRING_HOOK, $event->widget);

        HookSupport::doAction(self::WORDPRESS_HOOK, $event->widget->toArray());
    }
}
