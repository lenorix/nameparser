<?php

namespace Iliaal\NameParser;

use Iliaal\NameParser\Mapper\SuffixMapper;

/**
 * Joins a two-word credential written with a space ("Ph. D.") into the form
 * written without one ("Ph.D."), before the name is split into words.
 *
 * @internal Shared by Parser and Confidence.
 */
final class CredentialJoiner
{
    /**
     * Table for callers that pass no memo of their own: the last suffix
     * dictionary seen, and its credential tables.
     *
     * @var array{array<int|string, string>, array{pairs: array<string, array<string, string>>, phrases: array<string, list<list<string>>>}}|null
     */
    private static ?array $shared = null;

    /**
     * Rewrites "Ph. D." to "Ph.D.", so a two-word abbreviation written with a
     * space is one token, as it is without one. Only dictionary credentials whose
     * rendered form shows two words, at least one of them longer than a letter,
     * qualify: PhD, RPh and LAc, but not MD, since "M. D." may be initials. A
     * word needs its period unless it is all consonants: "Ph" is no name, but the
     * "Ed" of a configured EdD is. The first word of the text is never rewritten.
     *
     * @param  array<int|string, string>  $suffixes
     */
    public static function join(string $text, array $suffixes): string
    {
        return self::joinCached($text, $suffixes, self::$shared);
    }

    /**
     * Like join(), keeping the credential table in the caller's $memo, so a
     * caller that owns one dictionary does not share a slot with others.
     *
     * @param  array<int|string, string>  $suffixes
     * @param  array{array<int|string, string>, array{pairs: array<string, array<string, string>>, phrases: array<string, list<list<string>>>}}|null  $memo
     */
    public static function joinCached(string $text, array $suffixes, ?array &$memo): string
    {
        // Skip names in which no word but the first could start one.
        if (preg_match('/[ ,](?:[^ ,]*\.|[^ ,aeiouy]+) /i', $text) !== 1) {
            return $text;
        }

        if ($memo === null || $memo[0] !== $suffixes) {
            $memo = [$suffixes, self::credentialTables($suffixes)];
        }

        ['pairs' => $pairs, 'phrases' => $phrases] = $memo[1];
        if ($pairs === [] && $phrases === []) {
            return $text;
        }

        $tokens = explode(' ', $text);
        if ($phrases !== []) {
            $tokens = self::joinTrailingPhrases($tokens, $phrases, $suffixes);
        }
        if ($pairs === []) {
            return implode(' ', $tokens);
        }

        // Work backwards: in "R. Ph. D." the "Ph." belongs to the credential after it.
        for ($i = count($tokens) - 2; $i >= 0; $i--) {
            $comma = strrpos($tokens[$i], ',');
            if ($i === 0 && $comma === false) {
                break;
            }

            $first = $comma === false ? $tokens[$i] : substr($tokens[$i], $comma + 1);
            $seconds = $pairs[Text::key($first)] ?? null;
            if ($seconds === null) {
                continue;
            }

            // Punctuation after the credential stays where it is.
            $second = substr($tokens[$i + 1], 0, strcspn($tokens[$i + 1], ',;:'));
            $pattern = $seconds[Text::key($second)] ?? null;
            if ($pattern === null || preg_match($pattern, $first . ' ' . $second) !== 1) {
                continue;
            }

            $key = Text::key($first . $second);
            if (isset(SuffixMapper::AMBIGUOUS_KEYS[$key])
                && ! Text::matchesCredentialCase($first . $second, $suffixes[$key])) {
                continue;
            }

            $tokens[$i] .= $tokens[$i + 1];
            unset($tokens[$i + 1]);
        }

        return implode(' ', $tokens);
    }

    /**
     * Joins a credential of two or more spaced words, each ending in a period, at the end of the name
     * ("Dr. rer. nat." to "Dr.rer.nat."). It must close the text or be followed
     * by a comma, so a title such as "Prof. Dr. med. Hans Müller" stays apart.
     *
     * @param  list<string>  $tokens
     * @param  array<string, list<list<string>>>  $phrases
     * @param  array<int|string, string>  $suffixes
     * @return list<string>
     */
    private static function joinTrailingPhrases(array $tokens, array $phrases, array $suffixes): array
    {
        $count = count($tokens);
        for ($i = $count - 2; $i >= 1; $i--) {
            $comma = strrpos($tokens[$i], ',');
            $first = $comma === false ? $tokens[$i] : substr($tokens[$i], $comma + 1);
            foreach ($phrases[Text::key($first)] ?? [] as $words) {
                $length = count($words);
                if ($i + $length > $count) {
                    continue;
                }
                $last = $i + $length - 1;
                $matches = true;
                foreach ($words as $offset => $word) {
                    $token = $offset === 0 ? $first : $tokens[$i + $offset];
                    $closing = $i + $offset === $last;
                    $token = $closing ? substr($token, 0, strcspn($token, ',;:')) : $token;
                    if (Text::key($token) !== $word || ! str_ends_with($token, '.')) {
                        $matches = false;
                        break;
                    }
                }
                $closesText = $last === $count - 1 || str_contains($tokens[$last], ',');
                if (! $matches || ! $closesText || ! isset($suffixes[implode('', $words)])) {
                    continue;
                }
                for ($j = 1; $j < $length; $j++) {
                    $tokens[$i] .= $tokens[$i + $j];
                    unset($tokens[$i + $j]);
                }
                $tokens = array_values($tokens);
                $count = count($tokens);
                break;
            }
        }

        return $tokens;
    }

    /**
     * @param  array<int|string, string>  $suffixes
     * @return array{pairs: array<string, array<string, string>>, phrases: array<string, list<list<string>>>}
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
                $phrases[$keys[0]][] = $keys;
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
