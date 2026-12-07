<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Support;

use Middag\Framework\Kernel\HostContext;
use Middag\WordPress\Runtime\WpKernel;
use Middag\WpBoilerplate\Core\Kernel;
use wpdb;

use function Brain\Monkey\Functions\stubs;

/**
 * Boots the plugin's real {@see Kernel} without WordPress: the WordPress
 * functions the boot calls are Brain Monkey stubs, the container compiles in
 * memory, and every hook the boot adds is recorded instead of registered.
 *
 * Call {@see setUp()} after Brain Monkey's own setUp() and {@see tearDown()}
 * before its tearDown().
 */
final class KernelHarness
{
    /** @var list<array{hook: string, callback: callable, priority: int}> */
    public static array $actions = [];

    /** @var list<array{hook: string, callback: callable, priority: int}> */
    public static array $filters = [];

    /** @var array<string, mixed> */
    public static array $options = [];

    private static false|string $errorLog = false;

    private static string $logFile = '';

    public static function setUp(): void
    {
        self::$actions = [];
        self::$filters = [];
        // The stored schema version equals the kernel's: the boot does not
        // touch the database.
        self::$options = ['mdgbp_schema_version' => 2];

        // The kernel's fallback logger writes to the PHP error log; keep it
        // out of the test output.
        self::$logFile = (string) tempnam(sys_get_temp_dir(), 'mdgbp-log');
        self::$errorLog = ini_set('error_log', self::$logFile);

        require_once __DIR__ . '/wpdb.php';
        $GLOBALS['wpdb'] = new wpdb();

        if (!\defined('MIDDAG_BOILERPLATE_VERSION')) {
            \define('MIDDAG_BOILERPLATE_VERSION', '1.0.0');
        }

        stubs([
            'wp_get_environment_type' => 'development',
            'get_file_data' => ['Version' => '1.0.0'],
            'wp_upload_dir' => ['basedir' => '', 'baseurl' => '', 'error' => 'uploads are not available in a unit test'],
            'is_admin' => false,
            'is_multisite' => false,
            'current_action' => false,
            'doing_action' => false,
            'did_action' => 0,
            'wp_unslash' => static fn (mixed $value): mixed => $value,
            'esc_html__' => static fn (string $text): string => $text,
            '__' => static fn (string $text): string => $text,
            'get_option' => static fn (string $name, mixed $default = false): mixed => self::$options[$name] ?? $default,
            'update_option' => static function (string $name, mixed $value): bool {
                self::$options[$name] = $value;

                return true;
            },
            'add_option' => static function (string $name, mixed $value): bool {
                self::$options[$name] = $value;

                return true;
            },
            'delete_option' => static function (string $name): bool {
                unset(self::$options[$name]);

                return true;
            },
            'add_action' => static function (string $hook, callable $callback, int $priority = 10): bool {
                self::$actions[] = ['hook' => $hook, 'callback' => $callback, 'priority' => $priority];

                return true;
            },
            'add_filter' => static function (string $hook, callable $callback, int $priority = 10): bool {
                self::$filters[] = ['hook' => $hook, 'callback' => $callback, 'priority' => $priority];

                return true;
            },
            'get_site_transient' => false,
            'wp_salt' => 'unit-test-salt',
            'has_action' => false,
            'has_filter' => false,
            'remove_action' => true,
            'remove_filter' => true,
            // The boot schedules the session sweep and reconciles the
            // recurring schedule on WP-Cron; nothing is scheduled yet.
            'wp_next_scheduled' => false,
            'wp_schedule_event' => true,
            'wp_schedule_single_event' => true,
            'wp_get_scheduled_event' => false,
            'wp_unschedule_event' => true,
            'wp_clear_scheduled_hook' => 0,
            'wp_get_schedules' => ['hourly' => ['interval' => 3600, 'display' => 'Once Hourly']],
            'wp_doing_cron' => false,
            '_get_cron_array' => [],
            // Activation ensures the messenger's failure table.
            'dbDelta' => [],
            'get_current_network_id' => 1,
            'plugin_basename' => static fn (string $file): string => basename(\dirname($file)) . '/' . basename($file),
            'wp_unschedule_hook' => 0,
            'sanitize_key' => static fn (string $key): string => (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower($key)),
        ]);
    }

    public static function tearDown(): void
    {
        WpKernel::resetAll();
        HostContext::reset();
        unset($GLOBALS['wpdb']);

        ini_set('error_log', (string) self::$errorLog);
        @unlink(self::$logFile);
    }

    public static function boot(): void
    {
        Kernel::init();
        // Kernel::container() rethrows a remembered boot failure with its cause.
        Kernel::container();
    }

    /**
     * What the kernel wrote to the PHP error log since setUp().
     */
    public static function log(): string
    {
        return (string) file_get_contents(self::$logFile);
    }

    /**
     * The callbacks recorded for an action, in registration order.
     *
     * @return list<callable>
     */
    public static function actionCallbacks(string $hook): array
    {
        return array_values(array_map(
            static fn (array $row): callable => $row['callback'],
            array_filter(self::$actions, static fn (array $row): bool => $row['hook'] === $hook),
        ));
    }

    /**
     * @return list<callable>
     */
    public static function filterCallbacks(string $hook): array
    {
        return array_values(array_map(
            static fn (array $row): callable => $row['callback'],
            array_filter(self::$filters, static fn (array $row): bool => $row['hook'] === $hook),
        ));
    }
}
