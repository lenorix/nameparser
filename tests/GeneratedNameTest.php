<?php

namespace Tests\Iliaal\NameParser;

use Eris\Generators;
use Eris\TestTrait;
use Iliaal\NameParser\Name;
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
     * Unrestricted draws include conflicting labels for identical text.
     * Keep them available for measurement and opt-in strict replay.
     *
     * @return iterable<string, array{}|array{list<string>, bool, string}>
     */
    public static function regressionCases(): iterable
    {
        foreach (self::cases() as $label => $case) {
            if ($case === [] || $case[1] || getenv('NAMEPARSER_EXPLORATORY') === '1') {
                yield $label => $case;
            } elseif (count($case[0]) === 1) {
                yield 'explicit given only' => [$case[0], true, ' '];
            }
        }
    }

    /**
     * @return array<string,NamePatterns>
     */
    private static function patterns(): array
    {
        $patterns = NamePatterns::regressions();
        return getenv('NAMEPARSER_EXPLORATORY') === '1' ? $patterns + NamePatterns::all() + NamePatterns::unlinked() : $patterns;
    }

    /**
     * @return iterable<string,array{string}>
     */
    public static function structures(): iterable
    {
        foreach (self::patterns() as $label => $pattern) {
            yield $label => [$label];
        }
    }

    private function useRunSeed(): void
    {
        $this->seed = self::$runSeed ??= (int) (getenv('ERIS_SEED') ?: getenv('NAMEPARSER_SEED') ?: random_int(1, 0x7fffffff));
    }

    public function testGeneratedRenderingsPreserveBoundaries(): void
    {
        $this->useRunSeed();
        $parser = Parser::multilingual();
        $this->limitTo(200);
        foreach (['Latin compatible', 'single + leading', 'Han + Hiragana spaced', 'Han + Katakana spaced'] as $label) {
            $pattern = NamePatterns::all()[$label];
            $this->forAll(Generators::elements($pattern->pools[0]), Generators::elements($pattern->pools[1]))
                ->then(function (string $given, string $surname) use ($parser, $pattern, $label): void {
                    [$input] = $pattern->render($given, $surname);
                    $variant = str_starts_with($label, 'Han') ? $surname . $given : "$surname, $given";
                    foreach ([$input, '  ' . str_replace(' ', "\t  ", $input), $variant] as $source) {
                        $best = $parser->analyze($source)->best;
                        $this->assertSame([$given, '', [$surname]], [$best->name->getFirstname(), $best->name->getMiddlename(), $best->surnames], $source);
                    }
                });
        }
    }

    public function testGeneratedParticlePhrasesIgnoreCase(): void
    {
        $parser = Parser::multilingual();
        $this->useRunSeed();
        $this->limitTo(100);
        $fold = static fn(string $text): string => mb_convert_case($text, MB_CASE_FOLD);
        foreach (NamePatterns::regressions() as $label => $pattern) {
            if (!str_starts_with($label, 'given phrase + ')) {
                continue;
            }
            $generators = array_map(static fn(array $pool) => Generators::elements($pool), $pattern->pools);
            $this->forAll(...$generators)->then(function (string ...$parts) use ($pattern, $fold, $parser): void {
                [$input, $first, $middle, $family, $surnames] = $pattern->render(...$parts);
                foreach ([mb_strtoupper($input), mb_strtolower($input), mb_convert_case($input, MB_CASE_TITLE)] as $source) {
                    $r = $parser->analyze($source)->best;
                    $name = $r->name;
                    $this->assertSame(
                        [$fold($first), $middle, $fold($family), array_map($fold, $surnames)],
                        [$fold($name->getFirstname()), $name->getMiddlename(), $fold($name->getLastname()), array_map($fold, $r->surnames)],
                        $source
                    );
                }
            });
        }
    }

    public function testUnmarkedLatinFallback(): void
    {
        $parser = Parser::multilingual();
        $plain = NamePatterns::all()['Latin compatible']->pools[0];
        $this->useRunSeed();
        $this->limitTo(200);
        $this->forAll(Generators::elements($plain))->then(function (string $word) use ($parser): void {
            foreach ([$word => [], "$word $word" => [$word]] as $input => $family) {
                $best = $parser->analyze($input)->best;
                $this->assertSame([$word, '', $family], [$best->name->getFirstname(), $best->name->getMiddlename(), $best->surnames], $input);
            }
        });
    }

    #[DataProvider('structures')]
    public function testStructure(string $label): void
    {
        $this->useRunSeed();
        $pattern = self::patterns()[$label];
        $parser = Parser::multilingual();
        $generators = array_map(static fn(array $pool) => Generators::elements($pool), $pattern->pools);
        $this->limitTo(1000);
        $this->forAll(...$generators)->then(function (string ...$parts) use ($pattern, $parser): void {
            [$input, $first, $middle, $family] = $pattern->render(...$parts);
            $result = $parser->analyze($input);
            $d = new RankingDiagnostic($result, $first, $middle, $family);
            $name = $result->best->name;
            $this->assertSame(
                [$first, $middle, $family],
                [$name->getFirstname(), $name->getMiddlename(), $name->getLastname()],
                "$input — $d->failure / $d->component, rank $d->rank, gap $d->gap"
            );
            $this->assertSame($name->toArray(), $parser->parse($input)->toArray(), $input);
            $expected = array_slice($parts, 1);
            if ($pattern->linked()) {
                $this->assertSame(['y'], $result->best->connectors, $input);
            }
            $detail = 'No candidate recovers all surname boundaries.';
            if ($result->best->surnames !== $expected) {
                foreach ($result->alternatives as $index => $candidate) {
                    if ($candidate->surnames === $expected && $candidate->name->getFirstname() === $first
                        && $candidate->name->getMiddlename() === $middle) {
                        $detail = sprintf(
                            'Surname boundaries at #%d. Winner minus expected (%+d): %s',
                            $index + 2,
                            $result->best->score - $candidate->score,
                            json_encode($result->best->difference($candidate), JSON_THROW_ON_ERROR)
                        );
                        break;
                    }
                }
            }
            $this->assertSame($expected, $result->best->surnames, "$input — $detail");
        });
    }

    /**
     * @param list<string> $pattern
     */
    #[DataProvider('regressionCases')]
    public function testComponents(array $pattern = [], bool $inverted = false, string $separator = ' '): void
    {
        $lists = self::validatedLists(require __DIR__ . '/Fixtures/NameParts.php');
        if ($pattern === []) {
            return;
        }

        // Reuse a single seed so both orders exercise the same identities.
        $this->useRunSeed();
        $generators = [];
        foreach ($pattern as $key) {
            $generators[] = Generators::elements($lists[$key]);
        }

        $parser = Parser::multilingual();
        $this->limitTo(1000);
        $this->forAll(...$generators)->then(function (string $first, string ...$surnames) use ($parser, $inverted, $separator): void {
            $family = implode($separator, $surnames);
            $input = match (true) {
                $inverted => "$family, $first",
                $surnames === [] => $first,
                default => "$first $family",
            };
            $expected = ['firstname' => $first, 'middlename' => '', 'lastname' => $family];
            $analysis = $parser->analyze($input);
            $fields = static fn(Name $name): array => [
                'firstname' => $name->getFirstname(),
                'middlename' => $name->getMiddlename(),
                'lastname' => $name->getLastname(),
            ];
            $best = $fields($analysis->best->name);
            $this->assertSame($best, $fields($parser->parse($input)), $input);
            $diagnostic = [$input];
            if ($best !== $expected) {
                $d = new RankingDiagnostic($analysis, $first, '', $family);
                $diagnostic[] = "$d->failure / $d->component";
                $matched = false;
                foreach ([$analysis->best, ...$analysis->alternatives] as $index => $reading) {
                    if (!$matched && $fields($reading->name) === $expected) {
                        $matched = true;
                        $diagnostic[] = sprintf(
                            'Expected fields at #%d. Winner minus expected (%+d): %s',
                            $index + 1,
                            $analysis->best->score - $reading->score,
                            json_encode($analysis->best->difference($reading), JSON_THROW_ON_ERROR),
                        );
                    }
                    $diagnostic[] = sprintf(
                        '#%d (%d) %s | %s | %s — %s',
                        $index + 1,
                        $reading->score,
                        $reading->name->getFirstname(),
                        $reading->name->getMiddlename(),
                        $reading->name->getLastname(),
                        implode(' ', array_map(
                            static fn(string $reason, int $points): string => sprintf('%+d %s', $points, $reason),
                            array_keys($reading->contributions),
                            array_values($reading->contributions),
                        )),
                    );
                }
                if (!$matched) {
                    $diagnostic[] = 'No candidate contains the expected fields.';
                }
            }
            $this->assertSame($expected, $best, implode("\n", $diagnostic));
            if ($separator === ' y ') {
                $this->assertSame(['y'], $analysis->best->connectors, $input);
                $this->assertSame($surnames, $analysis->best->surnames, $input);
            }
            if ($surnames === []) {
                $this->assertSame([], $analysis->best->surnames, $input);
            }
        });
    }
}
