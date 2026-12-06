<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\UI;

use Middag\Framework\Http\HttpKernelFactory;
use Middag\WordPress\Admin\AdminRouteRegistrar;
use Middag\WordPress\Http\Routing\WpRouter;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Tests\Support\KernelHarness;
use Middag\WpBoilerplate\UI\AdminPageFallback;
use Middag\WpBoilerplate\UI\WidgetPageController;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;

use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The admin page's route table, as the kernel and the admin registrar see it:
 * exactly the controller's #[Route] actions (no default or catch-all route),
 * matched by path and method. A known path with another method answers 405
 * with `Allow` from the kernel (the library's admin entry answers the same);
 * an unknown path of the page renders the plugin's fallback, a 404.
 */
final class RouteTableAndMethodNotAllowedTest extends TestCase
{
    private WpRouter $router;

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        KernelHarness::setUp();
        KernelHarness::boot();

        $router = Kernel::get(WpRouter::class);
        self::assertInstanceOf(WpRouter::class, $router);
        $router->scanAnnotations(Kernel::container(), WidgetPageController::class);
        $this->router = $router;
    }

    protected function tearDown(): void
    {
        KernelHarness::tearDown();
        tearDown();
        parent::tearDown();
    }

    public function testTheTableHoldsExactlyTheControllerRoutes(): void
    {
        $table = [];
        foreach ($this->router->getRoutes()->all() as $name => $route) {
            $table[$name] = [$route->getPath(), $route->getMethods(), $route->getDefault('_controller')];
        }

        self::assertSame([
            'widget_index' => ['/', ['GET'], [WidgetPageController::class, 'index']],
            'widget_store' => ['/widgets', ['POST'], [WidgetPageController::class, 'store']],
        ], $table);
    }

    public function testPathAndMethodSelectTheRoute(): void
    {
        self::assertSame('widget_index', $this->match('/', 'GET')['_route']);
        self::assertSame('widget_store', $this->match('/widgets', 'POST')['_route']);
    }

    public function testAKnownPathWithAnotherMethodIsNotAllowed(): void
    {
        try {
            $this->match('/widgets', 'GET');
            self::fail('GET /widgets matched a route');
        } catch (MethodNotAllowedException $exception) {
            self::assertSame(['POST'], $exception->getAllowedMethods());
        }
    }

    public function testAnUnknownPathMatchesNothing(): void
    {
        $this->expectException(ResourceNotFoundException::class);
        $this->match('/404', 'GET');
    }

    public function testTheKernelAnswers405WithAllow(): void
    {
        $kernel = Kernel::get(HttpKernelFactory::KERNEL_ID);
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);

        $response = $kernel->handle(Request::create('/widgets', 'DELETE'));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('POST', $response->headers->get('Allow'));
    }

    public function testTheAdminEntryRendersThePluginFallback(): void
    {
        $admin = Kernel::get(AdminRouteRegistrar::class);
        self::assertInstanceOf(AdminRouteRegistrar::class, $admin);

        $fallback = (new ReflectionProperty(AdminRouteRegistrar::class, 'fallback'))->getValue($admin);

        self::assertInstanceOf(AdminPageFallback::class, $fallback);
    }

    public function testTheFallbackRendersA404WithALinkToTheWidgetList(): void
    {
        KernelHarness::$options['siteurl'] = 'https://example.test';
        stubs([
            'esc_html__' => static fn (string $text): string => $text,
            'esc_url' => static fn (string $url): string => htmlspecialchars($url, \ENT_QUOTES),
            'admin_url' => static fn (string $path = ''): string => 'https://example.test/wp-admin/' . $path,
        ]);

        $response = (new AdminPageFallback($this->router))->render(Kernel::COMPONENT, '/nothing-here', Request::create('/nothing-here'));

        self::assertSame(404, $response->getStatusCode());
        self::assertFalse($response->headers->has('Allow'));
        self::assertStringContainsString('This page does not exist.', (string) $response->getContent());
        self::assertStringContainsString('href="https://example.test/wp-admin/admin.php?page=middag-boilerplate&amp;route=%2F"', (string) $response->getContent());
    }

    /**
     * @return array<string, mixed>
     */
    private function match(string $path, string $method): array
    {
        $context = clone $this->router->getContext();
        $context->setMethod($method);

        return (new UrlMatcher($this->router->getRoutes(), $context))->match($path);
    }
}
