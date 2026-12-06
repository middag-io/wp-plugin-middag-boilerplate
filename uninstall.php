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
// file tolerates it, so deleting the plugin must too. Clear the derived state
// that needs no library (the scheduled sync) and stop: the opt-in purge needs
// the kernel.
$middagBoilerplateAutoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($middagBoilerplateAutoload)) {
    wp_clear_scheduled_hook('mdgbp_sync');

    return;
}

require $middagBoilerplateAutoload;

Kernel::uninstall();
