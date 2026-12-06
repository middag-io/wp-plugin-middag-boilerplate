<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\UI;

use Middag\Framework\Http\HttpKernelFactory;
use Middag\WordPress\Http\Routing\WpRouter;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Tests\Support\KernelHarness;
use Middag\WpBoilerplate\Tests\Support\RecordingEmitter;
use Middag\WpBoilerplate\UI\AdminPageFallback;
use Middag\WpBoilerplate\UI\WidgetPageController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The admin page's route table, as the kernel and the admin registrar see it:
 * exactly the controller's #[Route] actions (no default or catch-all route),
 * matched by path and method. A known path with another method answers 405
 * with `Allow`, from the kernel and from the admin fallback; an unknown path
 * answers 404.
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
        unset($_SERVER['REQUEST_METHOD']);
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

    public function testTheAdminFallbackAnswers405ForAKnownPath(): void
    {
        $emitter = $this->fallbackFor('DELETE', '/widgets');

        self::assertSame(405, $emitter->status);
        self::assertSame(['POST'], $emitter->headers['Allow'] ?? null);
        self::assertNotSame('', $emitter->body);
    }

    public function testTheAdminFallbackAnswers404ForAnUnknownPath(): void
    {
        $emitter = $this->fallbackFor('GET', '/nothing-here');

        self::assertSame(404, $emitter->status);
        self::assertArrayNotHasKey('Allow', $emitter->headers);
        self::assertNotSame('', $emitter->body);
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

    private function fallbackFor(string $method, string $path): RecordingEmitter
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        when('did_action')->justReturn(1);
        KernelHarness::$options['siteurl'] = 'https://example.test';

        $emitter = new RecordingEmitter();
        (new AdminPageFallback($this->router, $emitter))(Kernel::COMPONENT, $path);

        return $emitter;
    }
}
