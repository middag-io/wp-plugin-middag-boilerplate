<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Unit\Architecture;

use Middag\WordPress\Http\PhpSapiEmitter;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * The plugin names only the public API of the libraries. A class the library
 * marks `@internal` may change or disappear in any release, and a developer
 * copying this boilerplate would learn to depend on it.
 *
 * The check reads the `use` imports of every file under src/ and fails on any
 * library class whose docblock carries `@internal`, except the ones listed in
 * {@see ALLOWED}, each with the reason it is still named.
 */
final class NoInternalLibraryApiTest extends TestCase
{
    /**
     * @var array<class-string, string> class => why it is still named
     */
    private const array ALLOWED = [
        // middag-io/wordpress 2.0.0-rc.4 binds no ResponseEmitterInterface,
        // so the hand-wired admin surface of Kernel::services() needs one.
        // The library binds it from rc.5 on; remove the binding and this line then.
        PhpSapiEmitter::class => 'rc.4 gap, removed at rc.5',
    ];

    public function testSrcNamesNoInternalClassOfTheLibraries(): void
    {
        $imports = $this->libraryImports(\dirname(__DIR__, 3) . '/src');

        self::assertNotSame([], $imports, 'src/ imports library classes, so the check reads something');

        $internal = [];
        foreach ($imports as $class => $files) {
            if (isset(self::ALLOWED[$class]) || !$this->isInternal($class)) {
                continue;
            }

            foreach ($files as $file) {
                $internal[] = $class . ' in ' . $file;
            }
        }

        self::assertSame([], $internal);
    }

    public function testEveryAllowedClassIsStillInternalAndStillNamed(): void
    {
        $imports = $this->libraryImports(\dirname(__DIR__, 3) . '/src');

        foreach (array_keys(self::ALLOWED) as $class) {
            self::assertArrayHasKey($class, $imports, $class . ' is no longer named; drop it from ALLOWED');
            self::assertTrue($this->isInternal($class), $class . ' is no longer @internal; drop it from ALLOWED');
        }
    }

    private function isInternal(string $class): bool
    {
        if (!class_exists($class) && !interface_exists($class) && !trait_exists($class) && !enum_exists($class)) {
            return false;
        }

        $doc = (new ReflectionClass($class))->getDocComment();

        return \is_string($doc) && preg_match('/@internal\b/', $doc) === 1;
    }

    /**
     * @return array<string, list<string>> imported library class => files (relative to src/)
     */
    private function libraryImports(string $dir): array
    {
        $imports = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $code = (string) file_get_contents($file->getPathname());
            preg_match_all('/^use\s+(Middag\\\(?:WordPress|Framework)\\\[A-Za-z0-9_\\\]+)\s*;/m', $code, $matches);

            foreach ($matches[1] as $class) {
                $imports[$class][] = substr($file->getPathname(), \strlen($dir) + 1);
            }
        }

        ksort($imports);

        return $imports;
    }
}
