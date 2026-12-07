<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\Api\V1;

use DateTimeImmutable;
use Middag\Framework\Http\Attribute\Auth;
use Middag\WordPress\Http\Contract\RestControllerInterface;
use Middag\WordPress\Http\Routing\RestRoute;
use Middag\WpBoilerplate\Api\V1\WidgetController;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Domain\Widget\Contract\WidgetRepositoryInterface;
use Middag\WpBoilerplate\Domain\Widget\Enum\WidgetStatus;
use Middag\WpBoilerplate\Domain\Widget\Widget;
use Middag\WpBoilerplate\Domain\Widget\WidgetService;
use Middag\WpBoilerplate\UI\Dto\StoreWidgetInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The REST controller's declaration and its actions.
 *
 * Access is declared, not coded: the library's permission callback is the
 * framework gate, which reads the class's `#[Auth]`. This test proves the
 * declaration (every route needs the `widgets.manage` capability; none is
 * public); bin/wp-smoke.sh proves the gate's answers on a real WordPress (401
 * for an anonymous read or write, 403 for a Subscriber, 403 without the
 * `wp_rest` nonce, 201 for an administrator).
 */
#[CoversClass(WidgetController::class)]
final class WidgetControllerTest extends TestCase
{
    /** @var object{stored: list<Widget>, active: list<Widget>}&WidgetRepositoryInterface */
    private object $repository;

    private WidgetController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        setUp();

        when('sanitize_text_field')->alias(static fn (string $value): string => trim(strip_tags($value)));

        $this->repository = $this->repository();
        $this->controller = new WidgetController(
            new WidgetService($this->repository, $this->fixedClock('2026-07-14 09:00:00'), new EventDispatcher()),
        );
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public function testTheControllerListsAReadAndAWriteOnWidgets(): void
    {
        self::assertInstanceOf(RestControllerInterface::class, $this->controller);

        self::assertEquals(
            [new RestRoute('/widgets', 'GET', 'index'), new RestRoute('/widgets', 'POST', 'store')],
            $this->controller->routes(),
        );
    }

    public function testEveryRouteNeedsTheManageCapability(): void
    {
        $class = new ReflectionClass(WidgetController::class);
        $declarations = $class->getAttributes(Auth::class);

        self::assertCount(1, $declarations);
        $auth = $declarations[0]->newInstance();
        self::assertTrue($auth->login);
        self::assertSame([Kernel::MANAGE_KEY], $auth->capabilities);

        // No action opens itself: a public route would declare
        // #[Auth(login: false)] on its method.
        foreach ($this->controller->routes() as $route) {
            self::assertSame([], (new ReflectionMethod(WidgetController::class, $route->action))->getAttributes(Auth::class), $route->action);
        }
    }

    public function testIndexListsTheActiveWidgets(): void
    {
        $this->repository->active = [
            new Widget(1, 'Alpha', WidgetStatus::Active, '2026-01-01 00:00:00'),
            new Widget(2, 'Beta', WidgetStatus::Active, '2026-02-02 00:00:00'),
        ];

        self::assertSame(
            [
                ['id' => 1, 'name' => 'Alpha', 'status' => 'active', 'created_at' => '2026-01-01 00:00:00'],
                ['id' => 2, 'name' => 'Beta', 'status' => 'active', 'created_at' => '2026-02-02 00:00:00'],
            ],
            $this->controller->index(),
        );
    }

    public function testIndexIsAnEmptyListWhenNoWidgetIsActive(): void
    {
        self::assertSame([], $this->controller->index());
    }

    public function testStorePersistsASanitizedWidgetAndAnswers201(): void
    {
        $response = $this->controller->store(new StoreWidgetInput('  <b>Sensor</b> '));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(
            ['id' => null, 'name' => 'Sensor', 'status' => 'active', 'created_at' => '2026-07-14 09:00:00'],
            json_decode((string) $response->getContent(), true),
        );

        self::assertCount(1, $this->repository->stored);
        self::assertSame('Sensor', $this->repository->stored[0]->name());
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

    /**
     * @return object{stored: list<Widget>, active: list<Widget>}&WidgetRepositoryInterface
     */
    private function repository(): object
    {
        return new class implements WidgetRepositoryInterface {
            /** @var list<Widget> */
            public array $stored = [];

            /** @var list<Widget> */
            public array $active = [];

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
}
