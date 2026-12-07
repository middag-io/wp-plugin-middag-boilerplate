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

// A source checkout without `composer install` has no autoloader; the main
// file tolerates it, so deleting the plugin must too. The cleanup needs the
// kernel: without it, nothing is removed.
$middagBoilerplateAutoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($middagBoilerplateAutoload)) {
    return;
}

require $middagBoilerplateAutoload;

Kernel::uninstall();
