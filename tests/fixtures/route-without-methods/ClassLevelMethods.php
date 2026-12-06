<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Fixture\Routing;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Methods declared once on the class apply to every route of the class.
 */
#[Route('/grouped', methods: ['POST'])]
final class ClassLevelMethods
{
    #[Route('/item', name: 'fixture_grouped_item')]
    public function item(): Response
    {
        return new Response();
    }
}
