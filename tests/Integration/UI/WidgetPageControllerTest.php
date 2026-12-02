<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\UI;

use DateTimeImmutable;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\WordPress\Http\Contract\ResponseEmitterInterface;
use Middag\WordPress\Http\Inertia\InertiaAdapter;
use Middag\WpBoilerplate\Domain\Widget\Contract\WidgetRepositoryInterface;
use Middag\WpBoilerplate\Domain\Widget\Enum\WidgetStatus;
use Middag\WpBoilerplate\Domain\Widget\Widget;
use Middag\WpBoilerplate\Domain\Widget\WidgetService;
use Middag\WpBoilerplate\UI\WidgetPageController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * Drives the admin Inertia page controller end-to-end against a real
 * {@see InertiaAdapter} + {@see WidgetService}, swapping only the leaf seams:
 * a recording {@see ResponseEmitterInterface} captures the emitted response
 * (body/redirect/status) instead of touching PHP's SAPI, an in-memory repository
 * stands in for the DB, and brain/monkey stubs the WordPress runtime functions.
 *
 * Both actions are exercised: GET '/' renders the DenseTable PageContract, and
 * POST '/widgets' runs the CSRF guard, sanitises the name, conditionally creates
 * the widget, then issues the Inertia-aware redirect back to the list.
 */
#[CoversClass(WidgetPageController::class)]
final class WidgetPageControllerTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $serverBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();

        $this->serverBackup = $_SERVER;

        // Leaf WordPress seams. esc_* / sanitize_* pass the value through so the
        // emitted payload stays assertable; nonces are stubbed valid.
        when('esc_attr')->returnArg();
        when('esc_html')->returnArg();
        when('sanitize_text_field')->returnArg();
        when('wp_create_nonce')->justReturn('nonce-123');
        when('wp_verify_nonce')->justReturn(1);
        when('admin_url')->alias(static fn (string $path): string => 'https://site.test/wp-admin/' . $path);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;

        tearDown();
        parent::tearDown();
    }

    public function testIndexRendersTheWidgetListContract(): void
    {
        // A classic (non-Inertia) admin GET -> the adapter emits the HTML mount node.
        unset($_SERVER['HTTP_X_INERTIA']);

        $repository = $this->repositoryWith(
            new Widget(1, 'Sensor', WidgetStatus::Active, '2026-01-01 00:00:00'),
            new Widget(2, 'Gauge', WidgetStatus::Archived, '2026-02-02 00:00:00'),
        );
        $emitter = $this->recordingEmitter();

        $this->controller($emitter, $repository)->index();

        // The mount node was written and the request was NOT terminated (the HTML
        // path returns to WordPress rather than exiting).
        self::assertStringContainsString('middag-boilerplate-app', $emitter->body);
        self::assertFalse($emitter->terminated);

        // The page payload embedded in the mount node is the canonical Inertia envelope.
        $captured = $this->pagePayload($emitter->body);
        self::assertIsArray($captured);
        self::assertSame('Widgets/Index', $captured['component']);
        self::assertArrayHasKey('contract', $captured['props']);
        self::assertSame('nonce-123', $captured['props']['csrf_token']);

        // The DenseTable contract carries both active rows, the page id and title.
        $json = (string) json_encode($captured['props']['contract']);
        self::assertStringContainsString('widget.index', $json);
        self::assertStringContainsString('Widgets', $json);
        self::assertStringContainsString('Sensor', $json);
        self::assertStringContainsString('Gauge', $json);
    }

    public function testIndexBuildsAValidContractWithNoWidgets(): void
    {
        unset($_SERVER['HTTP_X_INERTIA']);

        $emitter = $this->recordingEmitter();

        // Empty list: exercises the max(1, $count) pagination guard.
        $this->controller($emitter, $this->repositoryWith())->index();

        $captured = $this->pagePayload($emitter->body);
        self::assertIsArray($captured);
        self::assertSame('Widgets/Index', $captured['component']);
        self::assertStringContainsString('widget.index', (string) json_encode($captured['props']['contract']));
    }

    public function testStoreCreatesWidgetAndRedirectsBackToTheList(): void
    {
        $repository = $this->repositoryWith();
        $emitter = $this->recordingEmitter();

        $response = $this->controller($emitter, $repository, new Request(request: ['name' => 'New Widget']))->store();

        self::assertCount(1, $repository->stored);
        self::assertSame('New Widget', $repository->stored[0]->name());
        self::assertSame(WidgetStatus::Active, $repository->stored[0]->status());

        // 303 so the Inertia client re-GETs the list after the POST.
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('https://site.test/wp-admin/admin.php?page=middag-boilerplate', $response->headers->get('Location'));
    }

    public function testStoreSkipsCreationWhenNameIsBlank(): void
    {
        // No 'name' key -> the default yields an empty, blank name.
        $repository = $this->repositoryWith();
        $emitter = $this->recordingEmitter();

        $response = $this->controller($emitter, $repository, new Request())->store();

        self::assertSame([], $repository->stored, 'a blank name must not create a widget');
        self::assertSame('https://site.test/wp-admin/admin.php?page=middag-boilerplate', $response->headers->get('Location'));
    }

    /**
     * Decode the Inertia page object from the `data-page` attribute of the mount node.
     *
     * @return null|array<string, mixed>
     */
    private function pagePayload(string $body): ?array
    {
        if (1 !== preg_match('/data-page="(.*)"><\/div>/s', $body, $matches)) {
            return null;
        }

        $page = json_decode(html_entity_decode($matches[1]), true);

        return is_array($page) ? $page : null;
    }

    private function controller(ResponseEmitterInterface $emitter, WidgetRepositoryInterface $repository, ?Request $request = null): WidgetPageController
    {
        $container = new ContainerBuilder();
        $container->set(InertiaAdapter::class, new InertiaAdapter($this->hostContext(), $emitter));

        $controller = new WidgetPageController(new WidgetService($repository, $this->fixedClock('2026-07-14 09:00:00')));
        // A synthetic request, set before the container so the base never reads the superglobals.
        $controller->setRequest($request ?? new Request());
        $controller->setContainer($container);

        return $controller;
    }

    private function hostContext(): HostComponentContextInterface
    {
        return new class implements HostComponentContextInterface {
            public function componentName(): string
            {
                return 'middag-boilerplate';
            }

            public function assetVersion(): string
            {
                return '0.1.0';
            }

            public function basePath(): ?string
            {
                return null;
            }
        };
    }

    private function fixedClock(string $moment): ClockInterface
    {
        return new readonly class($moment) implements ClockInterface {
            public function __construct(private string $moment) {}

            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable($this->moment);
            }
        };
    }

    private function repositoryWith(Widget ...$active): WidgetRepositoryInterface
    {
        return new class(array_values($active)) implements WidgetRepositoryInterface {
            /** @var list<Widget> */
            public array $stored = [];

            /** @param list<Widget> $active */
            public function __construct(private readonly array $active) {}

            public function store(Widget $widget): void
            {
                $this->stored[] = $widget;
            }

            public function ofId(int $id): ?Widget
            {
                return null;
            }

            public function allActive(): array
            {
                return $this->active;
            }
        };
    }

    private function recordingEmitter(): ResponseEmitterInterface
    {
        return new class implements ResponseEmitterInterface {
            public ?int $status = null;

            /** @var array<string, string> */
            public array $headers = [];

            public ?string $redirect = null;

            public string $body = '';

            public bool $terminated = false;

            public function status(int $code): void
            {
                $this->status = $code;
            }

            public function header(string $name, string $value): void
            {
                $this->headers[$name] = $value;
            }

            public function redirect(string $url): void
            {
                $this->redirect = $url;
            }

            public function write(string $body): void
            {
                $this->body .= $body;
            }

            public function terminate(): never
            {
                $this->terminated = true;

                throw new RuntimeException('emitter.terminate');
            }
        };
    }
}
