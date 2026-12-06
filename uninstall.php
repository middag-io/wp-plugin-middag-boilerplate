<?php

/**
 * Uninstall entry: runs when the plugin is DELETED, not merely deactivated.
 * The cleanup lives in Kernel::uninstall() and Kernel::onUninstall().
 *
 * @package Middag\WpBoilerplate
 */

declare(strict_types=1);

use Middag\WpBoilerplate\Core\Kernel;

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require __DIR__ . '/vendor/autoload.php';

Kernel::uninstall();
