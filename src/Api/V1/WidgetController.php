<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Api\V1;

use Middag\Framework\Http\Attribute\Auth;
use Middag\WordPress\Http\Contract\RestControllerInterface;
use Middag\WordPress\Http\Controller\AbstractWpRestController;
use Middag\WordPress\Http\Routing\RestRoute;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Domain\Widget\Enum\WidgetStatus;
use Middag\WpBoilerplate\Domain\Widget\Widget;
use Middag\WpBoilerplate\Domain\Widget\WidgetData;
use Middag\WpBoilerplate\Domain\Widget\WidgetService;
use Middag\WpBoilerplate\UI\Dto\StoreWidgetInput;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

/**
 * The REST controller for widgets, under the namespace `middag-boilerplate/v1`.
 *
 * The routes are listed in {@see routes()} and registered by the library's
 * `RestRouteRegistrar` on `rest_api_init`. Access is declared, not coded: the
 * library's permission callback is the framework gate, which reads the
 * class's `#[Auth]` and answers 401 to an anonymous caller, 403 to a user
 * without the `widgets.manage` capability and 403 to a cookie request
 * without the `wp_rest` nonce. Both routes need the capability: the widget
 * list is the plugin's data, not a public feed. A plugin that publishes a
 * route on purpose declares `#[Auth(login: false)]` on that action only.
 *
 * The actions read the request the library converted: the payload is mapped
 * by `#[MapRequestPayload]`, never read with `get_param()`.
 */
#[Auth(capabilities: [Kernel::MANAGE_KEY])]
final class WidgetController extends AbstractWpRestController implements RestControllerInterface
{
    public function __construct(private readonly WidgetService $widgets) {}

    public function routes(): array
    {
        return [
            new RestRoute('/widgets', 'GET', 'index'),
            new RestRoute('/widgets', 'POST', 'store'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function index(): array
    {
        return array_map(
            static fn (Widget $widget): array => $widget->toArray(),
            $this->widgets->listActive(),
        );
    }

    public function store(#[MapRequestPayload] StoreWidgetInput $input): JsonResponse
    {
        $widget = $this->widgets->create(new WidgetData(
            sanitize_text_field($input->name),
            WidgetStatus::Active,
        ));

        return new JsonResponse($widget->toArray(), Response::HTTP_CREATED);
    }
}
