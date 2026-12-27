<?php

namespace Tests\Iliaal\NameParser;

/**
 * Test-side sampling strata. These describe spelling, never nationality.
 * The oracle retains the original fields before any rendering.
 */
final readonly class NamePatterns
{
    /**
     * @param list<non-empty-list<string>> $pools
     */
    private function __construct(public array $pools, private string $format) {}

    /**
     * @return list<string>
     */
    private static function features(string $word): array
    {
        $parts = explode(' ', $word);
        $features = ['all', count($parts) === 1 ? 'single' : 'compound', 'words-' . count($parts), 'length-' . mb_strlen($word)];
        foreach (['Han', 'Hangul', 'Hiragana', 'Katakana', 'Latin', 'Cyrillic', 'Arabic', 'Devanagari', 'Hebrew', 'Greek'] as $script) {
            if (preg_match("/^\\p{{$script}}+$/u", $word)) {
                $features[] = $script;
            }
        }
        foreach ([
            'prepositional' => '/ (?:de|del|da|do|das|dos) /iu',
            'leading' => '/^(?:de|del|da|dos|van|von|di|du) /iu',
            'internal' => '/ (?:de|del|da|dos|van|von|di|du) /iu',
            'hyphen' => '/[-‐‑]/u',
            'apostrophe' => "/['’]/u",
            'diacritic' => '/[\\p{M}À-ÖØ-öø-ÿĀ-ž]/u',
            'ending' => '/(?:ez|es)$/iu',
            'transition' => '/^\\p{Han}+[\\p{Hiragana}\\p{Katakana}]+\\p{Han}+$/u',
        ] as $tag => $pattern) {
            if (preg_match($pattern, $word)) {
                $features[] = $tag;
            }
        }
        return $features;
    }

    /**
     * The name lists of Fixtures/NameParts.php, checked once.
     *
     * @return array<string, list<string>>
     */
    public static function lists(): array
    {
        /** @var array<string, list<string>>|null $cache */
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $raw = require __DIR__ . '/Fixtures/NameParts.php';
        if (!is_array($raw)) {
            throw new \UnexpectedValueException('The name fixture must return an array.');
        }
        $keys = array_keys($raw);
        sort($keys);
        if ($keys !== ['firstnames', 'lastnames']) {
            throw new \UnexpectedValueException('The name fixture needs exactly "firstnames" and "lastnames".');
        }

        $lists = [];
        foreach ($raw as $key => $list) {
            if (!is_string($key) || !is_array($list) || !array_is_list($list)) {
                throw new \UnexpectedValueException("The name fixture entry \"$key\" must be a list.");
            }
            $lists[$key] = [];
            foreach ($list as $value) {
                if (!is_string($value) || trim($value) === '') {
                    throw new \UnexpectedValueException("The name fixture entry \"$key\" has a blank or non-string name.");
                }
                $lists[$key][] = $value;
            }
        }

        return $cache = $lists;
    }

    /**
     * @return array<string,self>
     */
    public static function all(): array
    {
        /** @var array<string,self>|null $cache */
        static $cache = null;
        return $cache ??= self::build(false);
    }

    /**
     * Pick a grammar before sampling. The expected fields and shapes come
     * only from the fixture, independent of the parser and its confidence.
     *
     * @return array<string,self>
     */
    public static function regressions(): array
    {
        /** @var array<string,self>|null $cache */
        static $cache = null;
        return $cache ??= self::build(true);
    }

    /**
     * @return array<string,self>
     */
    private static function build(bool $regressions): array
    {
        $lists = self::lists();
        /** @var array<string, array<string, list<string>>> $index */
        $index = [];
        foreach ($lists as $role => $values) {
            foreach ($values as $value) {
                foreach (self::features($value) as $tag) {
                    $index[$role][$tag][] = $value;
                }
            }
        }
        $patterns = [];
        $add = static function (string $label, string $format, string $given, string ...$families) use ($index, &$patterns): void {
            $pools = [];
            foreach ([$index['firstnames'][$given] ?? [], ...array_map(static fn(string $tag): array => $index['lastnames'][$tag] ?? [], $families)] as $pool) {
                if ($pool === []) {
                    return;
                }
                $pools[] = $pool;
            }
            $patterns[$label] = new self($pools, $format);
        };
        foreach (['Han', 'Hangul', 'Hiragana', 'Katakana'] as $given) {
            $family = $given === 'Hangul' ? 'Hangul' : 'Han';
            // With a shared script there is no visible switch of role.
            if (!$regressions || $family !== $given) {
                $add("$family + $given spaced", 'leading', $given, $family);
                $add("$family + $given joined", 'joined', $given, $family);
            }
            $add("$given + Latin mixed", 'natural', $given, 'Latin');
        }
        foreach (['Latin', 'Cyrillic', 'Arabic', 'Devanagari', 'Hebrew', 'Greek'] as $script) {
            $add("$script compatible", 'natural', $script, $script);
        }
        if (!$regressions) {
            foreach (['single', 'compound'] as $given) {
                foreach (['single', 'compound', 'leading', 'internal', 'hyphen', 'apostrophe', 'ending'] as $family) {
                    $add("$given + $family", 'natural', $given, $family);
                }
            }
        }
        $add('mixed Han and kana surname', 'leading', 'Hiragana', 'transition');
        $add('diacritic given + Latin', 'natural', 'diacritic', 'Latin');
        $add('hyphenated given + Latin', 'natural', 'hyphen', 'Latin');
        if ($regressions) {
            // An unmarked middle word can belong on either side. Use
            // punctuation when the first boundary has no independent cue.
            $add('single + leading', 'natural', 'single', 'leading');
            $add('single + hyphen', 'natural', 'single', 'hyphen');
            $add('compound + leading inverted', 'inverted', 'compound', 'leading');
            foreach (['single', 'compound'] as $given) {
                $add("$given + internal", 'natural', $given, 'internal');
                $add("$given + apostrophe", 'natural', $given, 'apostrophe');
            }
            $shapes = ['single', 'leading', 'internal'];
            foreach ($shapes as $first) {
                $add("given phrase + $first", 'natural', 'prepositional', $first);
                foreach ($shapes as $second) {
                    // An unmarked head followed by a preposition can be
                    // one surname. A conjunction makes the split explicit.
                    if ($first === 'single' && $second === 'leading') {
                        $add('given phrase + single y leading', 'linked', 'prepositional', $first, $second);
                    } else {
                        $add("given phrase + $first + $second", 'natural', 'prepositional', $first, $second);
                    }
                }
            }
        } else {
            $add('internal given and two surnames', 'natural', 'internal', 'single', 'single');
            $add('two compound surnames', 'natural', 'single', 'compound', 'compound');
            $add('internal then leading particle', 'natural', 'single', 'internal', 'leading');
            $add('ambiguous three words', 'natural', 'words-2', 'single');
            $add('family only', 'family', 'all', 'all');
        }
        $add('explicit family only', 'explicit', 'all', 'all');
        $add('title and suffix', 'decorated', 'Latin', 'Latin');
        return $patterns;
    }

    /**
     * @return array<string,self>
     */
    public static function unlinked(): array
    {
        $patterns = [];
        foreach (self::regressions() as $label => $pattern) {
            if ($pattern->linked()) {
                $patterns[str_replace(' y ', ' + ', $label)] = new self($pattern->pools, 'natural');
            }
        }
        return $patterns;
    }

    public function linked(): bool
    {
        return $this->format === 'linked';
    }

    /**
     * @return array{string,string,string,string,list<string>}
     */
    public function render(string $given, string ...$surnames): array
    {
        $family = implode($this->linked() ? ' y ' : ' ', $surnames);
        $input = match ($this->format) {
            'inverted' => "$family, $given",
            'leading' => "$family $given",
            'joined' => $family . $given,
            'family' => $family,
            'explicit' => "$family,",
            'decorated' => "Dr. $given $family, PhD",
            default => "$given $family",
        };
        return [$input, in_array($this->format, ['family', 'explicit'], true) ? '' : $given, '', $family, array_values($surnames)];
    }

    /**
     * @return \Generator<int,array{string,string,string,string,list<string>}>
     */
    public function draw(int $seed, int $count): \Generator
    {
        $rng = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));
        for ($i = 0; $i < $count; ++$i) {
            $parts = [];
            foreach ($this->pools as $pool) {
                $parts[] = $pool[$rng->getInt(0, count($pool) - 1)];
            }
            yield $this->render(...$parts);
        }
    }
}
