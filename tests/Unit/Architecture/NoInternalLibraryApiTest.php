<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Unit\Architecture;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Ui\Block\BlockBuilder;
use Middag\Ui\Page\PageBuilder;
use Middag\WordPress\Http\Routing\RestRoute;
use Middag\WordPress\Runtime\WpKernel;
use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * The plugin names only the public API of the libraries: every class of
 * middag-io/framework, middag-io/wordpress and middag-io/ui it names carries
 * `@api`. A class without the mark (an `@internal` one included) may change
 * or disappear in any release, and a developer copying this boilerplate
 * would learn to depend on it.
 *
 * The check reads the PHP tokens of every file under src/: imports (aliased
 * and grouped ones included) and names written in the code, qualified or
 * fully qualified. There is no exception list.
 */
final class NoInternalLibraryApiTest extends TestCase
{
    private const string LIBRARIES = '/^Middag\\\(?:Framework|WordPress|Ui)\\\/';

    public function testSrcNamesOnlyTheApiOfTheLibraries(): void
    {
        $src = \dirname(__DIR__, 3) . '/src';
        $names = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            foreach ($this->libraryNames((string) file_get_contents($file->getPathname())) as $name) {
                $names[$name][] = substr($file->getPathname(), \strlen($src) + 1);
            }
        }

        self::assertNotSame([], $names, 'src/ names library classes, so the check reads something');

        $outside = [];
        foreach ($names as $class => $files) {
            if (!$this->isApi($class)) {
                $outside[] = $class . ' in ' . implode(', ', array_unique($files));
            }
        }

        self::assertSame([], $outside, 'a library class without @api');
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('spellings')]
    public function testTheScanFindsEverySpellingOfALibraryName(string $code, array $expected): void
    {
        self::assertSame($expected, $this->libraryNames($code));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function spellings(): iterable
    {
        yield 'plain import' => ['<?php namespace A; use Middag\Framework\Http\Attribute\Auth;', [Auth::class]];

        yield 'aliased import' => ['<?php namespace A; use Middag\WordPress\Runtime\WpKernel as Base;', [WpKernel::class]];

        yield 'grouped import' => ['<?php namespace A; use Middag\Ui\{Block\BlockBuilder, Page\PageBuilder as Pages};', [BlockBuilder::class, PageBuilder::class]];

        yield 'fully qualified in code' => ['<?php namespace A; $x = new \Middag\WordPress\Http\Routing\RestRoute("/a", "GET", "a");', [RestRoute::class]];

        yield 'imported function and constant are not classes' => ['<?php namespace A; use function Middag\Framework\f; use const Middag\Framework\C;', []];

        yield 'the plugin itself' => ['<?php namespace A; use Middag\WpBoilerplate\Core\Kernel;', []];
    }

    /**
     * The library class names a file's code names, in order, each once.
     *
     * @return list<string>
     */
    private function libraryNames(string $code): array
    {
        $tokens = PhpToken::tokenize($code);
        $names = [];
        $depth = 0;
        $count = \count($tokens);

        for ($i = 0; $i < $count; ++$i) {
            $token = $tokens[$i];

            if ($token->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                ++$depth;
            } elseif ($token->is('}')) {
                --$depth;
            }

            // An import at file level: `use A\B;`, `use A\B as C;`,
            // `use A\{B, C as D};`. A `use` inside a body is a trait or a
            // closure's variables.
            if ($token->is(T_USE) && $depth === 0) {
                $i = $this->readImport($tokens, $i + 1, $names);

                continue;
            }

            if ($token->is([T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED])) {
                $names[] = ltrim($token->text, '\\');
            }
        }

        $library = array_filter($names, static fn (string $name): bool => preg_match(self::LIBRARIES, $name) === 1);

        return array_values(array_unique($library));
    }

    /**
     * @param list<PhpToken> $tokens
     * @param list<string>   $names
     *
     * @return int the index of the import's `;`
     */
    private function readImport(array $tokens, int $i, array &$names): int
    {
        $kind = null;
        $prefix = '';
        $inGroup = false;
        $afterAs = false;

        for ($count = \count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];

            if ($token->is(';')) {
                return $i;
            }

            if ($token->isIgnorable()) {
                continue;
            }

            if ($kind === null && $token->is([T_FUNCTION, T_CONST])) {
                $kind = 'skip';

                continue;
            }

            $kind ??= 'class';

            if ($token->is(T_AS)) {
                $afterAs = true;

                continue;
            }

            if ($token->is(',')) {
                $afterAs = false;

                continue;
            }

            if ($token->is(T_NS_SEPARATOR) || $token->is('{')) {
                $inGroup = true;

                continue;
            }

            if ($token->is('}')) {
                continue;
            }

            if ($afterAs || $kind === 'skip' || !$token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING])) {
                continue;
            }

            $name = ltrim($token->text, '\\');

            if (!$inGroup && $tokens[$i + 1]->is(T_NS_SEPARATOR)) {
                // `Prefix\{` of a group import.
                $prefix = $name . '\\';

                continue;
            }

            $names[] = $inGroup ? $prefix . $name : $name;
        }

        return $i;
    }

    private function isApi(string $class): bool
    {
        if (!class_exists($class) && !interface_exists($class) && !trait_exists($class) && !enum_exists($class)) {
            return false;
        }

        $doc = (new ReflectionClass($class))->getDocComment();

        return \is_string($doc) && preg_match('/@api\b/', $doc) === 1 && preg_match('/@internal\b/', $doc) !== 1;
    }
}
