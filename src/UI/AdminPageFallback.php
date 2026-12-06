<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\UI;

use Middag\WordPress\Http\Contract\ResponseEmitterInterface;
use Middag\WordPress\Http\Contract\RouterInterface;
use Middag\WordPress\Http\WpRequestFactory;
use Middag\WordPress\Http\WpSurface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;

/**
 * What the admin page answers when no route matches the request.
 *
 * The admin registrar calls it with the page slug and the route path. A path
 * that a route declares for other methods answers 405 with `Allow`; any other
 * path answers 404. Never a 200 with an empty body. On the Inertia XHR the
 * status reaches the client; inside the admin shell, where WordPress already
 * sent its headers, only the message is printed.
 *
 * TODO(wordpress rc.5): part of the rc.4-only admin wiring of
 * Kernel::services(); revisit when the library wires the admin surface.
 */
final readonly class AdminPageFallback
{
    public function __construct(
        private RouterInterface $router,
        private ResponseEmitterInterface $emitter,
        private WpRequestFactory $requests = new WpRequestFactory(),
    ) {}

    public function __invoke(string $page, string $path): void
    {
        $allowed = $this->allowedMethods($path, $this->requests->fromGlobals(WpSurface::Admin)->getMethod());

        if ($allowed !== []) {
            $this->emitter->status(Response::HTTP_METHOD_NOT_ALLOWED);
            $this->emitter->header('Allow', implode(', ', $allowed));
            $this->emitter->write(esc_html__('This method is not allowed on this page.', 'middag-boilerplate'));

            return;
        }

        $this->emitter->status(Response::HTTP_NOT_FOUND);
        $this->emitter->write(esc_html__('This page does not exist.', 'middag-boilerplate'));
    }

    /**
     * The methods the routes of `$path` accept, when `$method` is not one of
     * them; empty when the path matches nothing at all.
     *
     * @return list<string>
     */
    private function allowedMethods(string $path, string $method): array
    {
        $context = clone $this->router->getContext();
        $context->setMethod($method);

        try {
            (new UrlMatcher($this->router->getRoutes(), $context))->match($path);
        } catch (MethodNotAllowedException $exception) {
            return array_values($exception->getAllowedMethods());
        } catch (ResourceNotFoundException) {
            return [];
        }

        return [];
    }
}
