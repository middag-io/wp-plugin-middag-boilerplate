<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Unit\Routing;

use Middag\WpBoilerplate\Tests\Fixture\Routing\RouteWithoutMethods;
use PhpToken;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionAttribute;
use ReflectionClass;
use SplFileInfo;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Every #[Route] of the plugin declares its HTTP methods, on the action or on
 * the class. A route without methods answers every method, so a write action
 * would also run on GET, and the admin surface could not answer 405.
 *
 * The rule is checked over src/, and the same check is shown to fail on a red
 * fixture that holds a route without methods.
 */
final class RoutesDeclareMethodsTest extends TestCase
{
    public function testEveryRouteUnderSrcDeclaresItsMethods(): void
    {
        $routes = $this->routesIn(\dirname(__DIR__, 3) . '/src');

        self::assertNotSame([], $routes, 'src/ declares routes, so the check reads something');
        self::assertSame([], $this->withoutMethods($routes));
    }

    public function testTheCheckFailsOnARouteWithoutMethods(): void
    {
        $routes = $this->routesIn(\dirname(__DIR__, 2) . '/fixtures/route-without-methods');

        self::assertSame(
            [RouteWithoutMethods::class . '::anyMethod'],
            $this->withoutMethods($routes),
        );
    }

    /**
     * @param array<string, list<string>> $routes action => methods
     *
     * @return list<string> the actions whose route accepts any method
     */
    private function withoutMethods(array $routes): array
    {
        return array_keys(array_filter($routes, static fn (array $methods): bool => $methods === []));
    }

    /**
     * The effective methods of every #[Route] action declared under a
     * directory: the action's own methods, else the class-level ones.
     *
     * @return array<string, list<string>> `Class::method` => methods
     */
    private function routesIn(string $directory): array
    {
        $routes = [];

        foreach ($this->classesIn($directory) as $class) {
            $reflection = new ReflectionClass($class);
            $classMethods = [];

            foreach ($reflection->getAttributes(Route::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $classMethods = $attribute->newInstance()->methods;
            }

            foreach ($reflection->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() !== $reflection->getName()) {
                    continue;
                }

                foreach ($method->getAttributes(Route::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                    $methods = $attribute->newInstance()->methods;
                    $routes[$reflection->getName() . '::' . $method->getName()] = $methods !== [] ? $methods : $classMethods;
                }
            }
        }

        ksort($routes);

        return $routes;
    }

    /**
     * @return list<class-string>
     */
    private function classesIn(string $directory): array
    {
        $classes = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $class = $this->classOf((string) file_get_contents($file->getPathname()));
            if ($class === null) {
                continue;
            }

            // The optional vendor glue extends a class that does not exist here.
            if (!class_exists($class, false) && str_contains($file->getPathname(), '/OptionalVendor/')) {
                continue;
            }

            require_once $file->getPathname();

            if (class_exists($class, false)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * The fully qualified name of the class a file declares, read from its
     * tokens; null for a file without a class.
     */
    private function classOf(string $code): ?string
    {
        $tokens = PhpToken::tokenize($code);
        $namespace = '';

        foreach ($tokens as $index => $token) {
            if ($token->is(T_NAMESPACE)) {
                $namespace = '';
                for ($next = $index + 1; isset($tokens[$next]) && !$tokens[$next]->is([';', '{']); ++$next) {
                    if ($tokens[$next]->is([T_NAME_QUALIFIED, T_STRING])) {
                        $namespace .= $tokens[$next]->text;
                    }
                }
            }

            if ($token->is(T_CLASS)) {
                // Skip `::class` and anonymous classes.
                $previous = $tokens[$index - 1] ?? null;
                if ($previous !== null && $previous->is(T_DOUBLE_COLON)) {
                    continue;
                }

                for ($next = $index + 1; isset($tokens[$next]); ++$next) {
                    if ($tokens[$next]->is(T_WHITESPACE)) {
                        continue;
                    }

                    return $tokens[$next]->is(T_STRING) ? ltrim($namespace . '\\' . $tokens[$next]->text, '\\') : null;
                }
            }
        }

        return null;
    }
}
