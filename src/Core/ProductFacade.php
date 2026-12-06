<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Core;

use Middag\Framework\Kernel\Facade\AbstractFacade;

/**
 * The plugin's facade base: its own facade slot, bound by {@see Kernel} at boot
 * to this plugin's container only. Every facade of the plugin extends it, so a
 * second plugin on the same site never reads this plugin's services.
 */
abstract class ProductFacade extends AbstractFacade
{
    protected static function facadeSlot(): string
    {
        return self::class;
    }
}
