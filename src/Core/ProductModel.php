<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Core;

use Middag\Framework\Persistence\Model;
use Middag\Framework\Persistence\OwnsModelSlot;

/**
 * The plugin's Model base, with its own Model slot (connection, casts and
 * event dispatcher), bound by {@see Kernel} at boot. A model of the plugin
 * extends this class, never the framework's Model directly.
 */
abstract class ProductModel extends Model
{
    use OwnsModelSlot;
}
