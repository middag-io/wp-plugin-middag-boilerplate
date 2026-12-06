<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Fixture\Routing;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Red fixture of RoutesDeclareMethodsTest: one route declares its methods,
 * one inherits them from the class-level #[Route] of another fixture, and one
 * declares none. Only the last must be reported.
 */
final class RouteWithoutMethods
{
    #[Route('/declared', name: 'fixture_declared', methods: ['GET'])]
    public function declared(): Response
    {
        return new Response();
    }

    #[Route('/any-method', name: 'fixture_any_method')]
    public function anyMethod(): Response
    {
        return new Response();
    }
}
