<?php

namespace Tests\Iliaal\NameParser;

use Eris\Generators;
use Eris\TestTrait;
use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\French;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Language\Italian;
use Iliaal\NameParser\Language\Portuguese;
use Iliaal\NameParser\Language\Spanish;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

class GeneratedNameTest extends TestCase
{
    use TestTrait;

    private static ?int $runSeed = null;

    // Eris builds a filter from PHPUnit's full data-set description, which
    // includes quoted arrays. Replay the suite with its shared seed instead.
    #[\Override]
    protected function onNotSuccessfulTest(Throwable $t): never
    {
        if (self::$runSeed !== null) {
            echo "\nERIS_SEED=" . self::$runSeed . " vendor/bin/phpunit tests/GeneratedNameTest.php\n";
        }

        parent::onNotSuccessfulTest($t);
    }

    /**
     * @return array<string, list<string>>
     */
    private static function validatedLists(mixed $lists): array
    {
        self::assertIsArray($lists);
        self::assertEqualsCanonicalizing(
            ['firstnames', 'lastnames'],
            array_keys($lists),
        );
        $result = [];
        foreach ($lists as $key => $list) {
            self::assertIsString($key);
            self::assertIsArray($list);
            self::assertIsList($list);
            $result[$key] = [];
            foreach ($list as $value) {
                self::assertIsString($value, $key);
                self::assertNotSame('', trim($value), $key);
                $result[$key][] = $value;
            }
        }

        return $result;
    }

    /**
     * @return iterable<string, array{}|array{list<string>, bool, string}>
     */
    public static function cases(): iterable
    {
        yield 'global fixture format' => [];
        $lists = self::validatedLists(require __DIR__ . '/Fixtures/NameParts.php');
        if ($lists['firstnames'] === []) {
            return;
        }

        yield 'given name only' => [['firstnames'], false, ' '];
        if ($lists['lastnames'] === []) {
            return;
        }

        foreach ([false, true] as $inverted) {
            $order = $inverted ? 'inverted' : 'natural';
            yield "one surname $order" => [['firstnames', 'lastnames'], $inverted, ' '];
            yield "two surnames $order" => [['firstnames', 'lastnames', 'lastnames'], $inverted, ' '];
            yield "two surnames joined by y $order" => [['firstnames', 'lastnames', 'lastnames'], $inverted, ' y '];
        }
    }

    /**
     * @param list<string> $pattern
     */
    #[DataProvider('cases')]
    public function testComponents(array $pattern = [], bool $inverted = false, string $separator = ' '): void
    {
        $lists = self::validatedLists(require __DIR__ . '/Fixtures/NameParts.php');
        if ($pattern === []) {
            return;
        }

        // Reuse a single seed so both orders exercise the same identities.
        $this->seed = self::$runSeed ??= (int) (getenv('ERIS_SEED') ?: getenv('NAMEPARSER_SEED') ?: random_int(1, 0x7fffffff));
        $generators = [];
        foreach ($pattern as $key) {
            $generators[] = Generators::elements($lists[$key]);
        }

        $parser = new Parser([new English(), new German(), new Spanish(), new French(), new Italian(), new Portuguese()]);
        $this->forAll(...$generators)->then(function (string $first, string ...$surnames) use ($parser, $inverted, $separator): void {
            $family = implode($separator, $surnames);
            $input = match (true) {
                $surnames === [] => $first,
                $inverted => "$family, $first",
                default => "$first $family",
            };
            $name = $parser->parse($input);
            $this->assertSame(
                ['firstname' => $first, 'middlename' => '', 'lastname' => $family],
                ['firstname' => $name->getFirstname(), 'middlename' => $name->getMiddlename(), 'lastname' => $name->getLastname()],
                $input,
            );
        });
    }
}
