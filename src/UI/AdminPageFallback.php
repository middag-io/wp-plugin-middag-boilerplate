<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\UI;

use Middag\WordPress\Admin\AdminPageFallbackInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the admin page renders for a path of its own that no route answers.
 *
 * The library's admin entry calls it only for a safe request (GET or HEAD),
 * after the kernel's access gate granted the page's capability. It only
 * renders: a 404 with a link back to the page itself (`admin.php?page=` and
 * the page slug, with no `route`), which the entry serves at the page's route
 * base. It names no route, so it keeps working when the example controller
 * and its routes are removed (`bin/init.php --minimal`). A path that a route
 * declares for other methods never reaches it: the entry answers that 405,
 * with `Allow`, itself.
 *
 * The 404 is not wrapped in the admin shell: the entry keeps only a 200 HTML
 * response for the shell, so it emits this one on its own and ends the
 * request. The browser receives just this fragment, without the wp-admin
 * menu, header or styles, and an Inertia request receives it as HTML, not as
 * a page object.
 *
 * `Kernel::services()` binds it as the library's
 * {@see AdminPageFallbackInterface}; without the binding the entry answers a
 * plain 404.
 */
final readonly class AdminPageFallback implements AdminPageFallbackInterface
{
    public function render(string $pageSlug, string $path, Request $request): Response
    {
        $body = \sprintf(
            '<div class="wrap"><h1>%s</h1><p><a href="%s">%s</a></p></div>',
            esc_html__('This page does not exist.', 'middag-boilerplate'),
            esc_url(admin_url('admin.php?page=' . rawurlencode($pageSlug))),
            esc_html__('Back to the page', 'middag-boilerplate'),
        );

        return new Response($body, Response::HTTP_NOT_FOUND, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
