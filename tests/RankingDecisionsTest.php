<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\French;
use Iliaal\NameParser\Language\Portuguese;
use Iliaal\NameParser\Language\Spanish;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins which reading wins and in which order the others follow, for names
 * where a small change of any ScoringWeights entry flips a decision.
 *
 * The fixture rows are the smallest set of inputs that distinguishes every
 * weight change that alters a decision on the evaluation corpus. Scores are not
 * pinned, only the ranked readings: convention, order, given and middle names,
 * surname prefix, surname and surname list, plus the ambiguity flag.
 *
 * When a change of weights moves one of these rows on purpose, check it with
 * the evaluator and regenerate the row.
 */
class RankingDecisionsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, list<list<mixed>>, bool}>
     */
    public static function decisions(): iterable
    {
        foreach (file(__DIR__ . '/Fixtures/ranking-decisions.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $row = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($row) || !is_string($row[0] ?? null) || !is_string($row[1] ?? null) || !is_array($row[2] ?? null) || !is_bool($row[3] ?? null)) {
                throw new \UnexpectedValueException('Malformed fixture row: ' . $line);
            }
            $readings = [];
            foreach ($row[2] as $reading) {
                if (!is_array($reading)) {
                    throw new \UnexpectedValueException('Malformed reading: ' . $line);
                }
                $readings[] = array_values($reading);
            }
            yield $row[0] . ': ' . $row[1] => [$row[0], $row[1], $readings, $row[3]];
        }
    }

    private static function parser(string $label): Parser
    {
        return match ($label) {
            'multi' => Parser::multilingual(),
            'multi-sf' => Parser::multilingual()->setSurnameFirst(true),
            'es' => new Parser([new Spanish()]),
            'pt' => new Parser([new Portuguese()]),
            'enfr' => new Parser([new English(), new French()]),
            default => throw new \UnexpectedValueException('Unknown parser: ' . $label),
        };
    }

    /**
     * @param list<list<mixed>> $expected
     */
    #[DataProvider('decisions')]
    public function testTheRankedReadingsDoNotMove(string $label, string $input, array $expected, bool $ambiguous): void
    {
        $analysis = self::parser($label)->analyze($input);

        $actual = [];
        foreach ([$analysis->best, ...$analysis->alternatives] as $reading) {
            $name = $reading->name;
            $actual[] = [
                $reading->convention->value,
                $reading->order->value,
                $name->getFirstname(),
                $name->getMiddlename(),
                $name->getLastnamePrefix(),
                $name->getLastname(),
                $reading->surnames,
            ];
        }

        $this->assertSame($expected, $actual, $label . ': ' . $input);
        $this->assertSame($ambiguous, $analysis->ambiguous, $label . ': ' . $input);
    }
}
