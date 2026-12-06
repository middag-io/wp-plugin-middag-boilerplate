<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\UI;

use Middag\WordPress\Admin\AdminRouteRegistrar;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Tests\Support\KernelHarness;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The admin entry runs from the plugin's own `admin_init` callback: the
 * callbacks `wire()` adds, run as WordPress runs them on `admin.php` with the
 * plugin's page, serve the page through the library's entry. A GET of the
 * page's route base is a 200 HTML render, the one response the entry splits
 * instead of emitting and ending the request: the body is kept for the admin
 * shell and the menu page callback prints it.
 *
 * Every other response of the entry is emitted and ends the request with
 * `exit`, so each test runs in its own process: a response that ends it
 * fails the test ("ended unexpectedly") instead of ending the whole run.
 */
final class AdminEntryTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        KernelHarness::setUp();
        KernelHarness::$options['siteurl'] = 'https://example.test';
        KernelHarness::$options['home'] = 'https://example.test';
        $this->server = $_SERVER;

        stubs([
            'did_action' => 1,
            'current_action' => 'admin_init',
            'is_admin' => true,
            'is_user_logged_in' => true,
            'get_current_user_id' => 1,
            'current_user_can' => static fn (string $capability): bool => $capability === Kernel::MANAGE_CAPABILITY,
            'wp_create_nonce' => 'nonce-123',
            'wp_is_serving_rest_request' => false,
            'get_translations_for_domain' => static fn (): object => new stdClass(),
            'translate' => static fn (string $text): string => $text,
            'get_locale' => 'en_US',
            'determine_locale' => 'en_US',
            'admin_url' => static fn (string $path = ''): string => 'https://example.test/wp-admin/' . $path,
            'add_menu_page' => static fn (string $pageTitle, string $menuTitle, string $capability, string $slug): string => 'toplevel_page_' . $slug,
            'add_submenu_page' => static fn (string $parent, string $pageTitle, string $menuTitle, string $capability, string $slug): string => $parent . '_page_' . $slug,
            'register_setting' => null,
            'add_settings_section' => null,
            'add_settings_field' => null,
        ]);

        KernelHarness::boot();
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_GET = [];
        unset($GLOBALS['pagenow']);
        KernelHarness::tearDown();
        tearDown();
        parent::tearDown();
    }

    #[RunInSeparateProcess]
    public function testAdminInitServesThePageThroughTheLibraryEntry(): void
    {
        $this->runAdminInit(['page' => Kernel::COMPONENT]);

        // The split render terminates the kernel on shutdown, after the shell.
        self::assertCount(1, KernelHarness::actionCallbacks('shutdown'));

        $admin = Kernel::get(AdminRouteRegistrar::class);
        self::assertInstanceOf(AdminRouteRegistrar::class, $admin);

        ob_start();
        $admin->renderApp();
        $body = (string) ob_get_clean();

        self::assertStringContainsString('data-page="', $body);
        self::assertStringContainsString('Widgets/Index', html_entity_decode($body));
    }

    /**
     * A GET of a path of the page that no route answers reaches the plugin's
     * AdminPageFallback after the gate. The fallback's 404 would be emitted
     * and end the request, so its first translated string throws instead:
     * the throw proves that the entry called the plugin's fallback, and stops
     * the request before the emission. Without the binding the entry emits
     * its own 404 and the process ends, which fails the test.
     */
    #[RunInSeparateProcess]
    public function testAnUnknownPathOfThePageRendersThePluginFallback(): void
    {
        stubs([
            'esc_html__' => static function (string $text): string {
                if ($text === 'This page does not exist.') {
                    throw new RuntimeException('the plugin fallback renders');
                }

                return $text;
            },
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('the plugin fallback renders');

        $this->runAdminInit(['page' => Kernel::COMPONENT, 'route' => '/nothing-here']);
    }

    /**
     * Run the plugin's admin_menu and admin_init callbacks for a GET of
     * admin.php with the given query.
     *
     * @param array<string, string> $query
     */
    private function runAdminInit(array $query): void
    {
        $GLOBALS['pagenow'] = 'admin.php';
        $_GET = $query;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTP_X_INERTIA']);

        foreach (KernelHarness::actionCallbacks('admin_menu') as $callback) {
            $callback();
        }

        foreach (KernelHarness::actionCallbacks('admin_init') as $callback) {
            $callback();
        }
    }
}
