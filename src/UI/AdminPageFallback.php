<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\UI;

use Middag\WordPress\Admin\AdminPageFallbackInterface;
use Middag\WordPress\Http\Contract\RouterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the admin page renders for a path of its own that no route answers.
 *
 * The library's admin entry calls it only for a safe request (GET or HEAD),
 * after the kernel's access gate granted the page's capability. It only
 * renders: a 404 with a link back to the widget list, the page URL whose
 * `route` is the path of the `widget_index` route. A path that a route
 * declares for other methods never reaches it: the entry answers that 405,
 * with `Allow`, itself.
 *
 * `Kernel::services()` binds it as the library's
 * {@see AdminPageFallbackInterface}; without the binding the entry answers a
 * plain 404.
 */
final readonly class AdminPageFallback implements AdminPageFallbackInterface
{
    public function __construct(private RouterInterface $router) {}

    public function render(string $pageSlug, string $path, Request $request): Response
    {
        $body = \sprintf(
            '<div class="wrap"><h1>%s</h1><p><a href="%s">%s</a></p></div>',
            esc_html__('This page does not exist.', 'middag-boilerplate'),
            esc_url(admin_url('admin.php?page=' . $pageSlug . '&route=' . rawurlencode($this->router->generateUrl('widget_index')))),
            esc_html__('Back to the widgets', 'middag-boilerplate'),
        );

        return new Response($body, Response::HTTP_NOT_FOUND, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
