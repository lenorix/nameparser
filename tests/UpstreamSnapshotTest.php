<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Names that upstream parses correctly keep parsing the same way here. The
 * fixture freezes upstream iliaal/nameparser output for ASCII English names:
 * titles, credentials, commas, nicknames, initials, and the short words
 * (Do, Vi, Al, Le) that credentials and particles can be confused with.
 *
 * A row that changes is a regression until someone decides otherwise. Then
 * regenerate the fixture row with the new expected fields and say why in the
 * changelog.
 */
class UpstreamSnapshotTest extends TestCase
{
    private const FIELDS = ['salutation', 'firstname', 'middlename', 'lastname_prefix', 'lastname', 'suffix', 'nickname'];

    /**
     * @return array<string, list<array{string, array<string, string>}>>
     */
    private static function rows(): array
    {
        /** @var array<string, list<array{string, array<string, string>}>>|null $rows */
        static $rows = null;
        if ($rows === null) {
            $rows = ['default' => [], 'surnameFirst' => []];
            foreach (file(__DIR__ . '/Fixtures/upstream-english.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $row = json_decode($line, true, 4, JSON_THROW_ON_ERROR);
                if (!is_array($row) || count($row) !== count(self::FIELDS) + 2 || array_filter($row, 'is_string') !== $row) {
                    throw new \UnexpectedValueException('Malformed fixture row: ' . $line);
                }
                $row = array_map('strval', array_values($row));
                $set = $row[0];
                $input = $row[1];
                if (!isset($rows[$set])) {
                    throw new \UnexpectedValueException('Unknown fixture set: ' . $set);
                }
                $rows[$set][] = [$input, array_combine(self::FIELDS, array_slice($row, 2))];
            }
        }

        return $rows;
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function defaultRows(): iterable
    {
        foreach (self::rows()['default'] as [$input, $fields]) {
            yield $input => [$input, $fields];
        }
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function surnameFirstRows(): iterable
    {
        foreach (self::rows()['surnameFirst'] as [$input, $fields]) {
            yield $input => [$input, $fields];
        }
    }

    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('defaultRows')]
    public function testDefaultParserMatchesUpstream(string $input, array $expected): void
    {
        $this->assertFields(new Parser(), $input, $expected);
    }

    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('defaultRows')]
    public function testEnglishAndGermanParserMatchesUpstream(string $input, array $expected): void
    {
        $this->assertFields(new Parser([new English(), new German()]), $input, $expected);
    }

    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('surnameFirstRows')]
    public function testSurnameFirstParserMatchesUpstream(string $input, array $expected): void
    {
        $this->assertFields((new Parser())->setSurnameFirst(true), $input, $expected);
    }

    public function testTheFixtureIsLargeEnoughToCatchADrift(): void
    {
        $rows = self::rows();

        $this->assertGreaterThan(1000, count($rows['default']));
        $this->assertGreaterThan(300, count($rows['surnameFirst']));
        $this->assertGreaterThan(100, count(array_filter($rows['default'], static fn(array $r): bool => $r[1]['suffix'] !== '')));
        $this->assertGreaterThan(50, count(array_filter($rows['default'], static fn(array $r): bool => $r[1]['nickname'] !== '')));
    }

    /**
     * @param array<string, string> $expected
     */
    private function assertFields(Parser $parser, string $input, array $expected): void
    {
        $actual = $parser->parse($input)->toArray();

        $this->assertSame($expected, array_intersect_key($actual, $expected), $input);
    }
}
