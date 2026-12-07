<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Core;

use Middag\Framework\Kernel\Facade\HookFacade;

/**
 * The plugin's string-hook facade over the framework's HookManager, in the
 * plugin's own facade slot.
 */
final class PluginHookFacade extends HookFacade
{
    protected static function facadeSlot(): string
    {
        return PluginFacade::class;
    }
}
