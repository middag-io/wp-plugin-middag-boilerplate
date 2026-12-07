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
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use wpdb;

use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The admin "create widget" action receives its input through Symfony's
 * #[MapRequestPayload], over the request the adapter's factory builds once
 * from WordPress's slashed superglobals. A form-urlencoded `O'Brien` is
 * stored as `O'Brien` (not `O\'Brien`), a JSON body is mapped the same way,
 * and a blank name answers 422 without storing anything.
 */
final class WidgetStoreMapRequestPayloadTest extends TestCase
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

        // A logged-in user who holds the plugin capability, with a valid nonce.
        stubs([
            'did_action' => 1,
            'is_user_logged_in' => true,
            'get_current_user_id' => 1,
            'current_user_can' => static fn (string $capability): bool => $capability === Kernel::MANAGE_CAPABILITY,
            'wp_verify_nonce' => static fn (string $nonce, string $action): int => $nonce === 'valid-nonce' && $action === 'middag-boilerplate:middag_boilerplate' ? 1 : 0,
            // The framework shares the token of the route on every main request.
            'wp_create_nonce' => 'valid-nonce',
            'wp_is_serving_rest_request' => false,
            'wp_unslash' => static fn (mixed $value): mixed => self::unslash($value),
            'sanitize_text_field' => static fn (string $value): string => trim($value),
            // No catalogue for the plugin's text domain: messages stay in English.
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
        $_POST = [];
        $_GET = [];
        KernelHarness::tearDown();
        tearDown();
        parent::tearDown();
    }

    public function testAFormPostWithAnApostropheStoresTheUnslashedName(): void
    {
        // WordPress slashes the superglobals after plugins_loaded.
        $_POST = ['name' => "O\\'Brien"];
        $_GET = ['page' => Kernel::COMPONENT, 'route' => '/widgets'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        $_SERVER['HTTP_X_WP_NONCE'] = 'valid-nonce';

        $factory = new WpRequestFactory();
        $request = $factory->forRoute($factory->fromGlobals(WpSurface::Admin), '/widgets', 'POST');

        $response = $this->handle($request);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame(["O'Brien"], $this->storedNames());

        // The redirect target is generated from the widget_index route.
        self::assertSame(
            'https://example.test/wp-admin/admin.php?page=middag-boilerplate&route=%2F',
            $response->headers->get('Location'),
        );
    }

    public function testTheRedirectIsGeneratedFromTheWidgetIndexRoute(): void
    {
        // Move widget_index: a redirect built by generateUrl() follows it, a
        // hard-coded path would not.
        $router = Kernel::get(WpRouter::class);
        self::assertInstanceOf(WpRouter::class, $router);
        $index = $router->getRoutes()->get('widget_index');
        self::assertNotNull($index);
        $index->setPath('/moved-index');

        $_POST = ['name' => 'Alpha'];
        $_GET = ['page' => Kernel::COMPONENT, 'route' => '/widgets'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        $_SERVER['HTTP_X_WP_NONCE'] = 'valid-nonce';

        $factory = new WpRequestFactory();
        $response = $this->handle($factory->forRoute($factory->fromGlobals(WpSurface::Admin), '/widgets', 'POST'));

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame(
            'https://example.test/wp-admin/admin.php?page=middag-boilerplate&route=%2Fmoved-index',
            $response->headers->get('Location'),
        );
    }

    public function testAJsonPostIsMappedTheSameWay(): void
    {
        $request = Request::create('/widgets', 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WP_NONCE' => 'valid-nonce',
        ], content: '{"name":"O\'Brien"}');

        $response = $this->handle($request);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame(["O'Brien"], $this->storedNames());
    }

    public function testABlankNameIsRefusedWith422(): void
    {
        $request = Request::create('/widgets', 'POST', ['name' => '   '], server: ['HTTP_X_WP_NONCE' => 'valid-nonce']);

        $response = $this->handle($request);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame([], $this->storedNames());
    }

    public function testAPostWithoutTheNonceIsRefusedBeforeTheAction(): void
    {
        $request = Request::create('/widgets', 'POST', ['name' => 'No nonce']);

        $response = $this->handle($request);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame([], $this->storedNames());
    }

    public function testAUserWithoutThePluginCapabilityIsRefused(): void
    {
        stubs(['current_user_can' => false]);
        $request = Request::create('/widgets', 'POST', ['name' => 'Not mine'], server: ['HTTP_X_WP_NONCE' => 'valid-nonce']);

        $response = $this->handle($request);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame([], $this->storedNames());
    }

    /**
     * WordPress's wp_unslash(): stripslashes over every string, deep.
     */
    private static function unslash(mixed $value): mixed
    {
        if (\is_array($value)) {
            return array_map(self::unslash(...), $value);
        }

        return \is_string($value) ? stripslashes($value) : $value;
    }

    private function handle(Request $request): Response
    {
        $kernel = Kernel::get(HttpKernelFactory::KERNEL_ID);
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);

        return $kernel->handle($request);
    }

    /**
     * @return list<mixed>
     */
    private function storedNames(): array
    {
        $wpdb = $GLOBALS['wpdb'];
        self::assertInstanceOf(wpdb::class, $wpdb);

        return array_map(static fn (array $row): mixed => $row['data']['name'] ?? null, $wpdb->inserted);
    }
}
