<?php

namespace Iliaal\NameParser\Structure;

use Iliaal\NameParser\Name;
use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\FirstnamePrefix;
use Iliaal\NameParser\Part\GivenNamePart;
use Iliaal\NameParser\Part\Ignored;
use Iliaal\NameParser\Part\Initial;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\LastnameConnector;
use Iliaal\NameParser\Part\LastnamePrefix;
use Iliaal\NameParser\Part\Middlename;
use Iliaal\NameParser\Part\MiddlenamePrefix;
use Iliaal\NameParser\Part\Patronymic;
use Iliaal\NameParser\Text;

/**
 * Index the mapper output without retokenizing the source. A particle chain
 * and its head are a unit. Decorations stay at their original positions.
 *
 * @internal
 */
final class Sequence
{
    public const array PREPOSITIONS = ['de', 'del', 'da', 'do', 'dos', 'das', 'di', 'du'];

    /**
     * Particles after which a unit can also be read as starting a new surname.
     */
    private const array DETACHABLE_PARTICLES = ['ben', 'van', 'al', 'el', 'bar', 'בר', 'san'];

    /**
     * Alternative groupings generated per input, beyond the first reading.
     */
    private const int MAX_DETACHED_VARIANTS = 2;

    /**
     * Prepositions that can follow a family head as a complement.
     */
    private const array POSTMODIFIERS = ['de', 'del', 'da', 'do', 'dos', 'das'];

    /**
     * Forms that already contain an article.
     */
    private const array ARTICLE_FORMS = ['del', 'da', 'do', 'das', 'dos', 'du', 'des'];

    /**
     * Conjunction words that can link two surnames, besides the Catalan i.
     */
    private const array CONJUNCTIONS = ['y', 'e', 'Y', 'E'];

    /**
     * Decomposed accents folded to the precomposed letter, in the
     * comparison key only. The rendered name keeps the original graphemes.
     */
    private const array COMBINING_ACCENTS = [
        "a\u{0301}" => 'á', "e\u{0301}" => 'é', "i\u{0301}" => 'í',
        "o\u{0301}" => 'ó', "u\u{0301}" => 'ú', "n\u{0303}" => 'ñ',
    ];

    private const array FILIATION = ['ibn', 'bin', 'bint', 'binti', 'بن', 'ابن', 'بنت'];

    private const array FAMILY_PARTICLES = ['san', 'santa', 'santo', 'al', 'el', 'آل', 'ال', 'בן', 'בת', 'בר', 'ابو', 'أبو', 'abu', 'ben', 'bar', 'pour', 'auf'];

    /**
     * @var list<non-empty-list<int>>
     */
    public array $units = [];

    /**
     * @var list<string>
     */
    public array $heads = [];

    /**
     * @var array<int, string>
     */
    public array $particles = [];

    /**
     * @var array<int, int> Unit to the right of a conjunction => original part index.
     */
    public array $links = [];

    /**
     * @var array<int, AbstractPart>
     */
    private array $parts = [];

    public ?int $invertedAt = null;
    public ?int $naturalAt = null;
    public int $initialEnd = 0;
    public int $dottedInitialEnd = 0;
    public bool $restoredParticle = false;
    public bool $detached = false;

    /**
     * @var array<int, string|null>
     */
    private array $scripts = [];
    private bool $uniform;

    private function __construct(public readonly Name $base, private bool $global) {}

    /**
     * @param array<array-key, string> $prefixes
     * @return iterable<self>
     */
    public function alternatives(array $prefixes): iterable
    {
        if (!$this->global || $this->links !== []) {
            return;
        }
        // An initial capital can be sentence case on a family particle.
        // Generate a second grouping without losing the two-field reading.
        if ($this->invertedAt === null && count($this->units) === 2 && !$this->initialEnd && !$this->prefixed(0) && !$this->prefixed(1)
            && isset($prefixes[$this->heads[0]]) && !$this->changesScript(1)
            && $this->base->getSalutation() === '' && $this->base->getSuffix() === '') {
            $prefix = $this->uniform ? $prefixes[$this->heads[0]] : $this->head(0);
            $variant = self::read($this->base, true, initialPrefix: $prefix);
            if ($variant !== null) {
                yield $variant;
            }
        }
        $remaining = self::MAX_DETACHED_VARIANTS;
        foreach ($this->units as $index => $unit) {
            if (!$index || count($unit) < 2) {
                continue;
            }
            $key = Text::key($this->parts[$unit[0]]->getValue());
            // An agreeing adjective may belong to the preceding noun.
            // Keep the original grouping too, including in comma order.
            $adjective = WordShape::postposedAdjective($this->heads[$index - 1], $key)
                && ($this->invertedAt === null || $index < $this->invertedAt);
            if (!$adjective && ($this->invertedAt !== null || count($unit) !== 2 || !in_array($key, self::DETACHABLE_PARTICLES, true))) {
                continue;
            }
            $variant = self::read($this->base, true, $unit[0]);
            if ($variant !== null) {
                yield $variant;
                if (--$remaining === 0) {
                    break;
                }
            }
        }
    }

    public static function read(Name $base, bool $global, ?int $detach = null, ?string $initialPrefix = null): ?self
    {
        $seq = new self($base, $global);
        $parts = $base->getParts();
        $pending = [];
        $family = null;
        $first = null;
        $uniform = $seq->uniform = !preg_match('/\p{Ll}/u', $base->getSource() ?? '');
        foreach ($parts as $i => $part) {
            if (!$part instanceof AbstractPart) {
                return null;
            }
            $seq->parts[$i] = $part;
            if (!$part instanceof GivenNamePart && !$part instanceof Lastname && !$part instanceof Ignored) {
                continue;
            }

            $n = count($seq->units);
            $raw = $part->getValue();
            $key = Text::key($raw);
            if (self::isConjunction($part, $raw)) {
                if ($n === 0 || $pending !== [] || isset($seq->links[$n])) {
                    return null;
                }
                $seq->links[$n] = $i;

                continue;
            }
            // A conjunction between two particles continues the prefix.
            $next = $parts[$i + 1] ?? null;
            if ($key === 'und' && $pending !== [] && ($next instanceof LastnamePrefix || $next instanceof MiddlenamePrefix)) {
                $seq->restoredParticle = true;
                $seq->particles[$i] = $key;
                $pending[] = $i;

                continue;
            }
            if ($part instanceof Ignored) {
                return null;
            }
            if ($part instanceof Lastname) {
                $family ??= $n;
            } else {
                $first ??= $n;
            }
            $pending[] = $i;
            if ($initialPrefix !== null && $n === 0 && count($pending) === 1) {
                $seq->particles[$i] = $initialPrefix;
                $seq->restoredParticle = true;
                continue;
            }
            $hasComplement = $next instanceof Lastname || $next instanceof Middlename;
            if ($global && $n === 0 && $hasComplement && self::isLeadingParticle($key, $raw, $next, count($parts))) {
                $seq->particles[$i] = $uniform ? $key : $raw;
                $seq->restoredParticle = true;
                continue;
            }
            if ($key === 'von' && $next instanceof Ignored && Text::key($next->getValue()) === 'und'
                && ($parts[$i + 2] ?? null) instanceof LastnamePrefix) {
                $seq->particles[$i] = $global && !Text::isUpperCase($raw) ? $raw : $key;

                continue;
            }
            if ($i === $detach) {
                $seq->detached = $seq->restoredParticle = true;
            } elseif ($global && $hasComplement
                && in_array($key, self::FAMILY_PARTICLES, true) && ($part instanceof Lastname || $n > 0)
                && !$part instanceof Initial) {
                $seq->particles[$i] = $raw;

                continue;
            }
            if ($i !== $detach && ($part instanceof LastnamePrefix || $part instanceof MiddlenamePrefix)) {
                $seq->particles[$i] = $global && !Text::isUpperCase($raw) ? $raw : $part->normalize();

                continue;
            }
            // A bare letter following a chain of particles may head the
            // surname before a link. A dotted initial stays an initial.
            if ($part instanceof Initial && (count($pending) === 1 || str_contains($raw, '.'))) {
                $seq->initialEnd = $n + 1;
                if (str_contains($raw, '.')) {
                    $seq->dottedInitialEnd = $n + 1;
                }
            }
            if ($global && WordShape::deliberateCase($raw)) {
                $part->preserveCase();
            }
            // Fold combining acute accents only in the comparison key.
            // Keep the original graphemes when rendering the name.
            $seq->heads[] = strtr($key, self::COMBINING_ACCENTS);
            $seq->units[] = $pending;
            $pending = [];
        }
        if ($pending !== [] || isset($seq->links[count($seq->units)])) {
            return null;
        }
        // Family words first mean an inverted order. Given words first mean a
        // natural one, and the first family unit marks where the family begins.
        if ($family === 0 && $first !== null && $first > 0) {
            $seq->invertedAt = $first;
        } elseif ($first === 0) {
            $seq->naturalAt = $family;
        }

        return $seq;
    }

    /**
     * A word that links two surnames: y, e or i. A bare letter that is an
     * initial is not a conjunction, except for the lowercase i of Catalan.
     */
    private static function isConjunction(AbstractPart $part, string $raw): bool
    {
        return (in_array($raw, self::CONJUNCTIONS, true) && !$part instanceof Initial) || $raw === 'i';
    }

    /**
     * An opening preposition or particle that belongs to the surname after
     * it. Two short syllable-shaped words read more like a name than a
     * particle and its head, unless nothing else is present.
     */
    private static function isLeadingParticle(string $key, string $raw, AbstractPart $next, int $partCount): bool
    {
        return (in_array($key, self::PREPOSITIONS, true) || in_array($key, ['van', 'von', 'آل'], true))
            && ($partCount === 2 || !WordShape::syllable($raw) || !WordShape::syllable($next->getValue()));
    }

    public function isFiliation(int $unit): bool
    {
        return in_array($this->heads[$unit], self::FILIATION, true);
    }

    public function hasTerminalFiliationBlock(int $start): bool
    {
        if ($start < 1 || $start + 2 !== count($this->units) || !$this->isFiliation($start)
            || $this->prefixed($start) || $this->prefixed($start + 1)
            || $this->script($start) !== $this->script($start + 1)
            || (!$this->changesScript($start) && !WordShape::hyphenated($this->head($start - 1)))) {
            return false;
        }
        // A previous marker supports a chain of descent across scripts.
        for ($i = 1; $i < $start; ++$i) {
            if ($this->isFiliation($i)) {
                return false;
            }
        }
        return true;
    }

    /**
     * A preposition may attach to a family head or start the next surname.
     * Look for morphology on either side before using positional defaults.
     * With $boundaryOnly the question is only whether the head ends a family
     * block before the preposition, not whether the preposition joins it.
     */
    public function supportsModifier(int $unit, bool $boundaryOnly = false): bool
    {
        if ($unit < 1 || !$this->isPostmodifier($unit) || $this->prefixed($unit - 1)
            || $this->changesScript($unit) || WordShape::markedFamily($this->head($unit - 1))) {
            return false;
        }
        $head = $this->heads[$unit - 1];
        if ($boundaryOnly && $unit === 2 && count($this->units) === 3 && $this->hasArticle($unit)) {
            // A common vowel ending alone shouldn't absorb a second given
            // word into an otherwise complete article-bearing surname.
            if (WordShape::arabicConstruct($this->heads[0], $head)) {
                return false;
            }
            if (($this->givenPhraseOpening() || str_ends_with($this->heads[0], 'ão') || mb_strlen($head) <= 2)
                && !WordShape::iberianFamilyHead($head) && !$this->patronymicEnding($unit - 1)
                && !WordShape::derivedModifierHead($head)) {
                return false;
            }
        }
        // -z always carries the preposition. García and Mejía end a family block
        // before it, but only carry it with a stronger sign.
        if (WordShape::iberianFamilyHead($head) && (str_ends_with($head, 'z') || $boundaryOnly)) {
            return true;
        }
        if ($this->startsWith($unit, 'da', 'do', 'dos', 'das')) {
            return preg_match('/(?:eira|eiro|[áã]o|[aãe]s)\z/u', $head) === 1;
        }
        // "del" is "de el": only an inflected head, not a bare vowel ending, supports it.
        if ($this->startsWith($unit, 'del') && !WordShape::arabicArticle($head)) {
            return $boundaryOnly && preg_match('/(?:[ai]d[oa]|os[oa]|es)\z/u', $head) === 1;
        }
        if (!$this->startsWith($unit, 'de') || WordShape::arabicArticle($head)) {
            return false;
        }
        // A full prepositional phrase after an inflected head, a
        // participial or adjectival ending, or a stressed complement.
        $complement = $this->heads[$unit];
        if (WordShape::iberianFamilyHead($head)) {
            return $this->hasArticle($unit) || preg_match('/[áéíóú]|es\z/u', $complement) === 1;
        }
        // Before a conjunction the right edge is already fixed. A
        // common vowel ending alone cannot justify moving the left edge.
        $linked = isset($this->links[$unit + 1]);
        return ((!$linked || $this->modifierBeforePrefix($unit)) && $this->hasArticle($unit) && preg_match('/(?:[ao]s|[^aeiouáéíóú]o)\z/u', $head))
            || preg_match('/(?:[ai]d[oa]|os[oa]|es)\z/u', $head) === 1
            || (!$this->hasArticle($unit) && preg_match('/[áéíóú]/u', $complement) && mb_strlen($complement) > 2);
    }

    /**
     * The next prefix supplies a right edge. Require separate evidence on
     * the left as well: derivational morphology or a change from a romanized
     * block with vowel-length marks to an article-bearing Romance phrase.
     */
    public function modifierBeforePrefix(int $unit): bool
    {
        if ($unit < 2 || !$this->isPostmodifier($unit) || !$this->prefixed($unit + 1)
            || $this->prefixed($unit - 1) || $this->changesScript($unit)) {
            return false;
        }
        $head = $this->heads[$unit - 1];
        if ($this->startsWith($unit, 'da', 'do', 'dos', 'das')) {
            return preg_match('/eir[ao]\z/u', $head) === 1;
        }
        return $this->hasArticle($unit) && (WordShape::derivedModifierHead($head)
            || (preg_match('/[āēīōū]/u', $this->heads[$unit - 2]) && preg_match('/\A[a-z]+[ao]s?\z/u', $head)));
    }

    public function ambiguousFamilyStart(int $unit): bool
    {
        return $unit === 2 && $this->isPostmodifier($unit)
            && !$this->prefixed(0) && !$this->prefixed(1) && !$this->changesScript(1)
            && !WordShape::hyphenated($this->head(0))
            && (!WordShape::markedFamily($this->head(1)) || WordShape::arabicArticle($this->head(1)))
            && !$this->supportsModifier($unit, true);
    }

    public function givenPhraseOpening(): bool
    {
        return WordShape::givenPhraseOpening($this->heads[0]);
    }

    public function markedArticleSurname(int $unit): bool
    {
        return $this->isPostmodifier($unit) && $this->hasArticle($unit)
            && WordShape::markedFamily($this->head($unit));
    }

    public function patronymicEnding(int $unit): bool
    {
        return WordShape::patronymicEnding($this->heads[$unit]);
    }

    /**
     * One edge per adjacent pair of name tokens, excluding decorations.
     * Particle chains cannot be split by partition(). An unspaced name has
     * no inter-token edge, even when a character split is proposed.
     *
     * @param list<int> $breaks
     * @return list<Boundary>
     */
    public function boundaries(?int $cut, bool $reverse, array $breaks): array
    {
        $edges = [];
        foreach ($this->units as $i => $unit) {
            if (isset($this->links[$i])) {
                $edges[] = Boundary::BeforeConnector;
                $edges[] = Boundary::AfterConnector;
            } elseif ($i > 0) {
                $edges[] = match (true) {
                    $cut === $i => Boundary::GivenFamily,
                    in_array($i, $breaks, true) => Boundary::BetweenSurnames,
                    $cut !== null && ($i < $cut) === $reverse => Boundary::InsideSurname,
                    default => Boundary::GivenBlock,
                };
            }
            for ($k = 1; $k < count($unit); ++$k) {
                $edges[] = $k === count($unit) - 1 ? Boundary::ParticleHead : Boundary::ParticleChain;
            }
        }
        return $edges;
    }

    public function prefixed(int $unit): bool
    {
        return count($this->units[$unit] ?? []) > 1;
    }

    /**
     * "de Jesús" closes a religious given name such as "María Teresa de Jesús".
     * It is not a surname.
     */
    public function endsWithReligiousPhrase(): bool
    {
        return $this->isReligiousPhrase(count($this->units) - 1);
    }

    public function isReligiousPhrase(int $unit): bool
    {
        return $unit >= 1 && $this->startsWith($unit, 'de') && in_array($this->heads[$unit], ['jesus', 'jesús'], true);
    }

    public function head(int $unit): string
    {
        $indices = $this->units[$unit];

        return $this->parts[$indices[array_key_last($indices)]]->getValue();
    }

    public function changesScript(int $cut): bool
    {
        foreach ([$cut - 1, $cut] as $u) {
            $this->scripts[$u] ??= $this->script($u);
        }

        return isset($this->scripts[$cut - 1], $this->scripts[$cut]) && $this->scripts[$cut - 1] !== $this->scripts[$cut];
    }

    private function script(int $unit): ?string
    {
        return WordShape::script($this->head($unit));
    }

    public function isPostmodifier(int $unit): bool
    {
        return $this->startsWith($unit, ...self::POSTMODIFIERS);
    }

    public function hasArticle(int $unit): bool
    {
        return $this->startsWith($unit, ...self::ARTICLE_FORMS)
            || ($this->startsWith($unit, 'de') && count($this->units[$unit]) > 2);
    }

    public function startsWith(int $unit, string ...$keys): bool
    {
        return $this->prefixed($unit) && in_array(Text::key($this->particles[$this->units[$unit][0]]), $keys, true);
    }

    /**
     * Render one partition. The boundary and surname breaks are offsets in
     * source order. Never share mutable parts between competing readings.
     *
     * @param list<int> $breaks
     * @return array{Name, list<string>, list<string>}
     */
    public function partition(
        int $boundary,
        bool $inverted,
        array $breaks,
        ?int $lineageStart,
    ): array {
        $parts = array_map(static fn(AbstractPart $part) => clone $part, $this->parts);
        $families = [];
        $links = [];
        $group = 0;
        foreach ($this->units as $u => $indices) {
            $family = ($u < $boundary) === $inverted;
            if (isset($this->links[$u])) {
                $index = $this->links[$u];
                $word = $parts[$index]->getValue();
                $parts[$index] = new LastnameConnector($word, strtolower($word));
                $links[] = strtolower($word);
                ++$group;
            } elseif (in_array($u, $breaks, true)) {
                ++$group;
            }
            foreach ($indices as $index) {
                $part = $parts[$index];
                $raw = $part->getValue();
                $prefix = $this->particles[$index] ?? null;
                if ($family) {
                    $parts[$index] = $prefix === null ? new Lastname($raw) : new LastnamePrefix($raw, $prefix);
                } elseif ($part instanceof Initial && (!$this->prefixed($u) || str_contains($raw, '.'))) {
                    continue;
                } elseif ($lineageStart !== null && $u >= $lineageStart) {
                    $parts[$index] = new Patronymic($raw);
                } else {
                    $parts[$index] = $prefix === null ? new Firstname($raw) : new FirstnamePrefix($raw, $prefix);
                }
                if ($this->global && WordShape::deliberateCase($raw)) {
                    $parts[$index]->preserveCase();
                }
                if ($family) {
                    $families[$group][] = $parts[$index]->normalize();
                }
            }
        }

        $name = (clone $this->base)->setParts($parts);
        $surnames = [];
        foreach ($families as $words) {
            $surnames[] = implode(' ', $words);
        }

        return [$name, $surnames, $links];
    }
}
