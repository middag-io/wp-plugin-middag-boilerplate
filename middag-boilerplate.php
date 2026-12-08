<?php

/**
 * Plugin Name:       MIDDAG Boilerplate
 * Plugin URI:        https://github.com/middag-io/wp-plugin-middag-boilerplate
 * Description:       MIDDAG's reference architecture for a WordPress plugin — composes the OSS framework, WordPress adapter, and UI libraries end to end.
 * x-release-please-start-version
 * Version:           2.0.0-rc.2
 * x-release-please-end
 * Requires at least: 7.0
 * Requires PHP:      8.3
 * Author:            MIDDAG
 * Author URI:        https://middag.io
 * License:           Apache-2.0
 * License URI:       https://www.apache.org/licenses/LICENSE-2.0
 * Text Domain:       middag-boilerplate
 * Domain Path:       /languages
 *
 * @package Middag\WpBoilerplate
 */

declare(strict_types=1);

use Middag\WpBoilerplate\Core\Kernel;

// Block direct file access — WordPress defines ABSPATH when it loads a plugin.
if (!defined('ABSPATH')) {
    exit;
}

const MIDDAG_BOILERPLATE_VERSION = '2.0.0-rc.2'; // x-release-please-version

// Composer autoloader. On a distributed build this is always present; guard it
// so a source checkout without `composer install` fails loud, not fatal-silent.
$middagBoilerplateAutoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($middagBoilerplateAutoload)) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__('MIDDAG Boilerplate: run "composer install" in the plugin directory.', 'middag-boilerplate');
        echo '</p></div>';
    });

    return;
}

require $middagBoilerplateAutoload;

// Lifecycle: activation brings the schema up to date and grants the
// capabilities; deactivation clears the container dump, the recurring schedule
// and the capabilities. Neither builds the container. WordPress passes
// $network_wide, and the adapter then acts on every site of the network.
register_activation_hook(__FILE__, [Kernel::class, 'activate']);
register_deactivation_hook(__FILE__, [Kernel::class, 'deactivate']);

// Boot on plugins_loaded, never at file scope, so the container is built after
// WordPress and every other plugin's classes are available. A failed boot
// leaves the plugin inert and shows an administrator notice.
add_action('plugins_loaded', [Kernel::class, 'init']);
