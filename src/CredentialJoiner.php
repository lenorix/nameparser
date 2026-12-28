<?php

namespace Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\SuffixMapper;

/**
 * Joins spaced abbreviations and dotted academic degrees before tokenization.
 *
 * @internal Shared by Parser and Confidence.
 *
 * @phpstan-type CredentialTables array{pairs: array<string, array<string, string>>, phrases: array<string, list<list<string>>>}
 * @phpstan-type CredentialMemo array{array<int|string, string>, CredentialTables}|null
 */
final class CredentialJoiner
{
    private const int MAX_CACHED_SUFFIXES = 4096;
    private const int MAX_CACHED_SUFFIX_BYTES = 64;

    /**
     * @var CredentialTables|null
     */
    private static ?array $english = null;

    /**
     * Use the shared suffix cache when the caller has no per-parser memo.
     *
     * @param  array<int|string, string>  $suffixes
     */
    public static function join(string $text, array $suffixes): string
    {
        return SuffixMapper::joinSpacedCredentials($text, $suffixes);
    }

    /**
     * Like join(), keeping the credential table in the caller's $memo, so a
     * caller that owns one dictionary does not share a slot with others.
     *
     * @param  array<int|string, string>  $suffixes
     * @param  CredentialMemo  $memo
     */
    public static function joinCached(string $text, array $suffixes, ?array &$memo): string
    {
        // Skip names in which no word but the first could start one.
        if (preg_match('/[ ,](?:[^ ,]*\.|[^ ,aeiouy]+) /i', $text) !== 1) {
            return $text;
        }

        ['pairs' => $pairs, 'phrases' => $phrases] = self::tablesFor($suffixes, $memo);
        if ($pairs === [] && $phrases === []) {
            return $text;
        }

        $tokens = explode(' ', $text);
        $endsSegment = true;

        // Work backwards: in "R. Ph. D." the "Ph." belongs to the credential after it.
        for ($i = count($tokens) - 2; $i >= 0; $i--) {
            $comma = strrpos($tokens[$i], ',');
            if ($i === 0 && $comma === false) {
                break;
            }

            // Whether only credentials follow the next word in its segment.
            $next = $tokens[$i + 1];
            $endsSegment = $endsSegment || str_contains($next, ',');
            if (! $endsSegment) {
                continue;
            }

            // Punctuation after the credential stays where it is.
            $first = $comma === false ? $tokens[$i] : substr($tokens[$i], $comma + 1);
            $second = substr($next, 0, strcspn($next, ',;:'));
            $secondKey = Text::key($second);
            if (isset($phrases[$secondKey])) {
                $start = self::phraseStart($tokens, $i + 1, $second, $phrases[$secondKey]);
                if ($start !== null) {
                    for ($j = $start + 1; $j <= $i + 1; $j++) {
                        $tokens[$start] .= $tokens[$j];
                        unset($tokens[$j]);
                    }
                    $i = $start;

                    continue;
                }
            }

            $pattern = $pairs[Text::key($first)][$secondKey] ?? null;
            if ($pattern !== null
                && preg_match($pattern, $first . ' ' . $second) === 1
                && self::isCredential($first . $second, $suffixes)) {
                $tokens[$i] .= $next;
                unset($tokens[$i + 1]);

                continue;
            }

            $endsSegment = self::isCredential(substr($next, 0, strcspn($next, ',')), $suffixes);
        }

        return implode(' ', $tokens);
    }

    /**
     * Whether the dictionary reads the word as a credential in any position;
     * an ambiguous one such as "Do" needs its credential casing.
     *
     * @param  array<int|string, string>  $suffixes
     */
    private static function isCredential(string $word, array $suffixes): bool
    {
        $key = Text::key($word);
        if (! array_key_exists($key, $suffixes)) {
            return SuffixMapper::isJoinedCredential($word, $suffixes);
        }

        return ! isset(SuffixMapper::AMBIGUOUS_KEYS[$key]) || Text::matchesCredentialCase($word, $suffixes[$key]);
    }

    /**
     * Match dotted phrases such as "Dr. rer. nat." at the same right edge
     * as a two-word credential. A following name keeps a leading title intact.
     *
     * @param array<int, string> $tokens
     * @param list<list<string>> $phrases
     */
    private static function phraseStart(array $tokens, int $end, string $last, array $phrases): ?int
    {
        foreach ($phrases as $words) {
            $start = $end + 1 - count($words);
            if ($start < 0) {
                continue;
            }
            $comma = strrpos($tokens[$start], ',');
            if ($start === 0 && $comma === false) {
                continue;
            }
            foreach ($words as $offset => $word) {
                $index = $start + $offset;
                $token = $index === $end ? $last : $tokens[$index];
                if ($offset === 0 && $comma !== false) {
                    $token = substr($token, $comma + 1);
                }
                if (!str_ends_with($token, '.') || Text::key($token) !== $word) {
                    continue 2;
                }
            }

            return $start;
        }

        return null;
    }

    /**
     * @param array<int|string, string> $suffixes
     * @param CredentialMemo $memo
     * @return CredentialTables
     */
    private static function tablesFor(array $suffixes, ?array &$memo): array
    {
        if ($suffixes === English::SUFFIXES) {
            return self::$english ??= self::credentialTables(English::SUFFIXES);
        }
        if ($memo !== null && $memo[0] === $suffixes) {
            return $memo[1];
        }

        $tables = self::credentialTables($suffixes);
        if (count($suffixes) > self::MAX_CACHED_SUFFIXES) {
            return $tables;
        }

        // Copy values so references in custom dictionaries cannot mutate the cache key.
        $copy = [];
        foreach ($suffixes as $key => $rendered) {
            if (strlen((string) $key) > self::MAX_CACHED_SUFFIX_BYTES || strlen($rendered) > self::MAX_CACHED_SUFFIX_BYTES) {
                return $tables;
            }
            $copy[$key] = $rendered;
        }
        $memo = [$copy, $tables];

        return $tables;
    }

    /**
     * @param  array<int|string, string>  $suffixes
     * @return CredentialTables
     */
    private static function credentialTables(array $suffixes): array
    {
        $phrases = [];
        foreach ($suffixes as $key => $rendered) {
            $words = explode(' ', $rendered);
            if (count($words) < 2 || array_filter($words, static fn(string $w): bool => ! str_ends_with($w, '.')) !== []) {
                continue;
            }
            $keys = array_map(Text::key(...), $words);
            if (implode('', $keys) === (string) $key) {
                $phrases[$keys[array_key_last($keys)]][] = $keys;
            }
        }

        return ['pairs' => self::credentialPairs($suffixes), 'phrases' => $phrases];
    }

    /**
     * @param  array<int|string, string>  $suffixes
     * @return array<string, array<string, string>>
     */
    private static function credentialPairs(array $suffixes): array
    {
        $pairs = [];
        foreach ($suffixes as $key => $rendered) {
            if (mb_strlen($rendered, 'UTF-8') < 3
                || Text::key($rendered) !== (string) $key
                || preg_match('/\A(\p{Lu}\p{Ll}*)(\p{Lu}\p{Ll}*)\z/u', $rendered, $words) !== 1) {
                continue;
            }

            $pattern = [];
            foreach ([$words[1], $words[2]] as $word) {
                $optional = preg_match('/\A[b-df-hj-np-tv-xz]+\z/i', $word) === 1;
                $pattern[] = $word . ($optional ? '\.?' : '\.');
            }

            $pairs[Text::key($words[1])][Text::key($words[2])] = '/\A' . implode(' ', $pattern) . '\z/iu';
        }

        return $pairs;
    }
}
