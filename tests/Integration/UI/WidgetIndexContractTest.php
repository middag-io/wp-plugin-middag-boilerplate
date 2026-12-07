<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\UI;

use Middag\Framework\Http\HttpKernelFactory;
use Middag\WordPress\Http\Routing\WpRouter;
use Middag\WordPress\Http\WpRequestFactory;
use Middag\WordPress\Http\WpSurface;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Tests\Support\KernelHarness;
use Middag\WpBoilerplate\UI\WidgetPageController;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use wpdb;

use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The admin index answers the Inertia XHR with the `Widgets/Index` page: the
 * page contract the React page reads (a dense table of the active widgets)
 * and the nonce the page's writes send back.
 */
final class WidgetIndexContractTest extends TestCase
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
            'is_user_logged_in' => true,
            'get_current_user_id' => 1,
            'current_user_can' => static fn (string $capability): bool => $capability === Kernel::MANAGE_CAPABILITY,
            'wp_create_nonce' => static fn (string $action): string => $action === 'middag-boilerplate:middag_boilerplate' ? 'nonce-123' : 'other',
            'wp_is_serving_rest_request' => false,
            'get_translations_for_domain' => static fn (): object => new stdClass(),
            'translate' => static fn (string $text): string => $text,
            'get_locale' => 'en_US',
            'determine_locale' => 'en_US',
            'admin_url' => static fn (string $path = ''): string => 'https://example.test/wp-admin/' . $path,
        ]);

        KernelHarness::boot();

        $router = Kernel::get(WpRouter::class);
        self::assertInstanceOf(WpRouter::class, $router);
        $router->scanAnnotations(Kernel::container(), WidgetPageController::class);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_GET = [];
        KernelHarness::tearDown();
        tearDown();
        parent::tearDown();
    }

    public function testTheIndexRendersTheWidgetListContract(): void
    {
        $wpdb = $GLOBALS['wpdb'];
        self::assertInstanceOf(wpdb::class, $wpdb);
        $wpdb->results = [
            ['id' => 2, 'name' => 'Gauge', 'status' => 'active', 'created_at' => '2026-02-02 00:00:00'],
            ['id' => 1, 'name' => 'Sensor', 'status' => 'active', 'created_at' => '2026-01-01 00:00:00'],
        ];

        $_GET = ['page' => Kernel::COMPONENT, 'route' => '/'];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_X_INERTIA'] = 'true';

        $factory = new WpRequestFactory();
        $request = $factory->forRoute($factory->fromGlobals(WpSurface::Admin), '/', 'GET');

        $kernel = Kernel::get(HttpKernelFactory::KERNEL_ID);
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);
        $response = $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, false);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());

        /** @var array{component: string, props: array<string, mixed>} $page */
        $page = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('Widgets/Index', $page['component']);
        // The adapter shares the nonce the SPA echoes in X-WP-Nonce, once the
        // gate granted the page.
        self::assertSame('nonce-123', $page['props']['csrfToken']);

        $contract = (string) json_encode($page['props']['contract']);
        self::assertStringContainsString('widget.index', $contract);
        self::assertStringContainsString('Widgets', $contract);
        self::assertStringContainsString('Sensor', $contract);
        self::assertStringContainsString('Gauge', $contract);
    }
}
