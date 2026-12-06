<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\UI;

use Middag\Framework\Http\Attribute\Csrf;
use Middag\Framework\Http\Inertia\SharedPropsProviderInterface;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shares the nonce the admin page's writes must send back, as the Inertia prop
 * `wpNonce`. The SPA echoes it in `X-WP-Nonce`, and the kernel's access gate
 * verifies it before a POST reaches a controller.
 *
 * The token is the one of the framework's default `#[Csrf]` id, built by the
 * adapter's verifier (the WordPress nonce of `middag-boilerplate:middag`).
 * Discovery makes this class a service and the autoconfiguration hands it to
 * the Inertia request listener.
 *
 * TODO(wordpress rc.5): part of the rc.4-only admin wiring of
 * Kernel::services(); revisit when the library wires the admin surface.
 */
final readonly class NonceSharedProps implements SharedPropsProviderInterface
{
    public const string PROP = 'wpNonce';

    public function __construct(private CsrfTokenVerifierInterface $verifier) {}

    public function provide(Request $request): array
    {
        $verifier = $this->verifier;

        return [self::PROP => static fn (): string => $verifier->getToken($request, Csrf::DEFAULT_ID)];
    }
}
