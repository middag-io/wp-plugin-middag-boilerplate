<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Api\V1;

use Middag\WordPress\Http\Contract\RequestAuthenticatorInterface;
use Middag\WordPress\Http\Controller\AbstractWpRestController;
use Middag\WordPress\Http\Response\RestResponse;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Domain\Widget\Enum\WidgetStatus;
use Middag\WpBoilerplate\Domain\Widget\Widget;
use Middag\WpBoilerplate\Domain\Widget\WidgetData;
use Middag\WpBoilerplate\Domain\Widget\WidgetService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

/**
 * REST controller for widgets — extends the wp-adapter's base controller for
 * permission callbacks, sanitize seams and the response envelope.
 *
 * Routes register under the derived namespace `middag-boilerplate/v1` (no brand
 * literal): the RestRouteRegistrar resolves this controller from the container
 * and calls registerRoutes() on rest_api_init. GET is public; POST requires a
 * session holding the plugin capability — NEVER `__return_true` for a write.
 */
final class WidgetController extends AbstractWpRestController
{
    public function __construct(
        RequestAuthenticatorInterface $authenticator,
        private readonly WidgetService $widgets,
    ) {
        parent::__construct($authenticator);
    }

    public function registerRoutes(string $namespace): void
    {
        // Public read.
        $this->route($namespace, '/widgets', 'GET', [$this, 'index'], [$this, 'publicPermissionCheck']);

        // Write: an authenticated user who also holds the plugin capability. A
        // logged-in Subscriber is refused (403), not only an anonymous caller.
        $this->route($namespace, '/widgets', 'POST', [$this, 'store'], [$this, 'managePermissionCheck']);
    }

    /**
     * Permission callback for writes: authenticated (401 otherwise) and holding
     * the plugin capability (403 otherwise). The capability is checked against
     * the user the authenticator resolved, so a token user is judged too.
     */
    public function managePermissionCheck(WP_REST_Request $request): true|WP_Error
    {
        $authenticated = $this->permissionCheck($request);
        if ($authenticated instanceof WP_Error) {
            return $authenticated;
        }

        // CORS preflight carries no user; permissionCheck() already let it through.
        if ($request->get_method() === 'OPTIONS') {
            return true;
        }

        $user = $this->getUser($request);
        if ($user instanceof WP_User && user_can($user, Kernel::MANAGE_CAPABILITY)) {
            return true;
        }

        return new WP_Error('forbidden', 'You do not have permission to manage widgets.', ['status' => 403]);
    }

    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $widgets = array_map(
            static fn (Widget $widget): array => $widget->toArray(),
            $this->widgets->listActive(),
        );

        return RestResponse::success($widgets);
    }

    public function store(WP_REST_Request $request): WP_REST_Response
    {
        $invalid = $this->validateRequired($this->getBody($request), ['name']);
        if ($invalid instanceof WP_REST_Response) {
            return $invalid;
        }

        $widget = $this->widgets->create(new WidgetData(
            $this->sanitizedText($request, 'name'),
            WidgetStatus::Active,
        ));

        return RestResponse::created($widget->toArray());
    }
}
