<?php

namespace Iliaal\NameParser\Structure;

use Iliaal\NameParser\Interpretation;
use Iliaal\NameParser\Name;
use Iliaal\NameParser\NameConvention;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\GivenNamePart;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Text;

/**
 * Rank a bounded number of divisions of the mapped name. Structural boundaries
 * outrank morphology, which in turn only breaks ties between plausible cuts.
 * No comparison of scores across inputs is meaningful.
 *
 * @internal
 */
final class Analyzer
{
    /**
     * A single word that may hide a family and a given name with no delimiter:
     * 2 to 6 Han characters, 2 to 5 Hangul syllables (precomposed, or written
     * as jamo), adjacent Han and Hangul blocks, or a Han family block
     * followed by up to 6 kana. The family block can embed a linking kana.
     */
    private const string UNSPACED_HAN = '\p{Han}{2,6}';
    private const string HANGUL = '(?:[\x{AC00}-\x{D7A3}]|[\x{1100}-\x{1112}][\x{1161}-\x{1175}][\x{11A8}-\x{11C2}]?)';
    private const string UNSPACED_HANGUL = self::HANGUL . '{2,5}|\p{Han}{1,2}' . self::HANGUL . '{1,3}|' . self::HANGUL . '{1,2}\p{Han}{1,3}';
    private const string UNSPACED_HAN_KANA = '(?:\p{Han}{1,3}|\p{Han}[ノのヶケ]\p{Han})[\p{Hiragana}\p{Katakana}]{1,6}';
    private const string UNSPACED_NAME = '/\A(?:' . self::UNSPACED_HAN . '|' . self::UNSPACED_HANGUL . '|' . self::UNSPACED_HAN_KANA . ')\z/u';

    /**
     * @var array<string, Interpretation>
     */
    private array $candidates = [];

    private int $n;
    private Scorer $scorer;

    private function __construct(
        private Sequence $seq,
        private Mode $mode,
        ScoringWeights $weights,
    ) {
        $this->n = count($seq->units);
        $this->scorer = new Scorer($seq, $mode, $weights);
    }

    /**
     * @param array<array-key, string> $prefixes
     * @return non-empty-list<Interpretation>
     */
    public static function rank(
        Name $base,
        Mode $mode,
        bool $specified,
        bool $custom,
        ScoringWeights $weights = new ScoringWeights(),
        array $prefixes = [],
    ): array {
        // Never expand a pathological input into a collection of copies.
        if ($custom || count($base->getParts()) > 24 || strlen($base->getSource() ?? '') > 1024) {
            return [self::unassessed($base)];
        }

        $prefix = !$mode->global && !$specified ? self::isolatedPrefix($base, $prefixes, $mode->upstream) : null;
        $seq = Sequence::read($base, $mode->global, initialPrefix: $prefix);
        if ($seq === null || $seq->units === []) {
            return [self::unassessed($base)];
        }

        $engine = new self($seq, $mode, $weights);
        $engine->generate($specified);
        if (!$specified) {
            foreach ($seq->alternatives($prefixes) as $variant) {
                $other = new self($variant, $mode, $weights);
                $other->generate(false);
                foreach ($other->candidates as $reading) {
                    $engine->add($reading);
                }
            }
        }
        $ranked = array_values($engine->candidates);
        if ($ranked === []) {
            return [self::unassessed($base)];
        }
        usort($ranked, self::compare(...));

        return $ranked;
    }

    /**
     * The surname prefix that opens a two-word name, when the first word is
     * one. With $upstream, a Capitalized first word ("Do Vi", "Da Silva") is a
     * given name, as upstream reads it; "de Barros" and "DE BARROS" still are not.
     *
     * @param array<array-key, string> $prefixes
     */
    public static function isolatedPrefix(Name $base, array $prefixes, bool $upstream = false): ?string
    {
        $parts = $base->getParts();
        if (count($parts) !== 2 || !(($parts[0] ?? null) instanceof Firstname)
            || !(($parts[1] ?? null) instanceof Lastname) || str_contains(rtrim($base->getSource() ?? '', ','), ',')) {
            return null;
        }
        $word = $parts[0]->getValue();
        if ($upstream && Text::isCased($word) && !Text::isUpperCase($word) && !Text::isLowerCase($word)) {
            return null;
        }
        $key = Text::key($word);
        return in_array($key, Sequence::PREPOSITIONS, true) ? ($prefixes[$key] ?? null) : null;
    }

    private static function compare(Interpretation $a, Interpretation $b): int
    {
        if ($a->score !== $b->score) {
            return $b->score <=> $a->score;
        }
        // At equal support prefer fewer contradictions, then avoid an
        // unsupported character split. Stable order resolves exact ties.
        $negative = static fn(Interpretation $r): int => count(array_filter(
            $r->contributions,
            static fn(int $points): bool => $points < 0
        ));
        $caseHint = static fn(Interpretation $r): bool => in_array(Evidence::LeadingCapitals, $r->evidence, true)
            || in_array(Evidence::Capitals, $r->evidence, true);
        $familyHint = static fn(Interpretation $r): bool => in_array(Evidence::CompactFamilyHead, $r->evidence, true)
            || in_array(Evidence::PairedZEndings, $r->evidence, true)
            || in_array(Evidence::UnaccentedPlural, $r->evidence, true);
        return ($negative($a) <=> $negative($b))
            ?: (($a->convention === NameConvention::Unspaced) <=> ($b->convention === NameConvention::Unspaced))
            ?: ($familyHint($b) <=> $familyHint($a))
            ?: ($caseHint($b) <=> $caseHint($a));
    }

    private static function unassessed(Name $base): Interpretation
    {
        $family = $base->getLastname();
        return new Interpretation($base, $family === '' ? [] : [$family], [], ReadingOrder::Undetermined, NameConvention::Unassessed, 0, ['Existing field assignments from the token mappers.']);
    }

    private function mapped(ReadingOrder $order, NameConvention $convention): void
    {
        $base = $this->seq->base;
        $family = $base->getLastname();
        $this->add($this->scorer->evaluate($base, $family === '' ? [] : [$family], [], $order, $convention));
    }

    private function add(Interpretation $reading): void
    {
        $name = $reading->name;
        $key = serialize([$name->getFirstname(), $name->getMiddlename(), $name->getPatronymic(),
            $name->getLastname(), $reading->surnames, $reading->connectors]);
        if (!isset($this->candidates[$key]) || self::compare($reading, $this->candidates[$key]) < 0) {
            $this->candidates[$key] = $reading;
        }
    }

    /**
     * @param list<int> $breaks
     */
    private function offer(
        int $boundary,
        ReadingOrder $order,
        NameConvention $convention,
        array $breaks = [],
        ?int $lineageStart = null,
    ): void {
        $inverted = $order->familyLeads();
        // "de Jesús" belongs to a given name, so it is never a family unit.
        if (!$inverted) {
            for ($i = max($boundary, 1); $i < $this->n; ++$i) {
                if ($this->seq->isReligiousPhrase($i)) {
                    return;
                }
            }
        }
        if (!$inverted && $this->seq->initialEnd > $boundary) {
            if (!$this->mode->global || $this->seq->dottedInitialEnd > $boundary) {
                return;
            }
        }
        [$name, $families, $links] = $this->seq->partition($boundary, $inverted, $breaks, $lineageStart);
        $this->add($this->scorer->evaluate($name, $families, $links, $order, $convention, $boundary, $breaks));
    }

    private function generate(bool $specified): void
    {
        $s = $this->seq;
        $n = $this->n;
        $source = $s->base->getSource() ?? '';
        // A single comma at either end marks a missing side. Only the
        // multilingual parser reads it, and a suffix makes the comma ambiguous.
        $edgeComma = $this->mode->global && substr_count($source, ',') === 1 && $s->base->getSuffix() === '';
        $trailingComma = $edgeComma && str_ends_with($source, ',');
        if ($trailingComma && !$specified && !$s->initialEnd) {
            $this->offer(0, ReadingOrder::Undetermined, NameConvention::Partial);
            return;
        }
        if ($s->invertedAt !== null) {
            $this->inverted($s->invertedAt, $specified);

            return;
        }
        if ($specified) {
            $this->mapped(ReadingOrder::Undetermined, NameConvention::Partial);

            return;
        }
        if ($edgeComma) {
            if (str_starts_with($source, ',') && $s->links === []) {
                $this->offer($n, ReadingOrder::Undetermined, NameConvention::Partial);
            } elseif ($trailingComma) {
                $this->offer(0, ReadingOrder::Undetermined, NameConvention::Partial);
            }
        }
        if ($s->links !== []) {
            $this->linked();

            return;
        }
        if ($n === 1) {
            $this->single();

            return;
        }
        if ($s->naturalAt === null) {
            $this->mapped(ReadingOrder::Undetermined, NameConvention::Partial);

            return;
        }

        $this->orderCues();
        $this->lineage();
        $this->natural();
        if ($this->mode->global && !$s->initialEnd && $n <= 4 && $s->base->getSalutation() === '') {
            $this->offer(0, ReadingOrder::Undetermined, NameConvention::Partial);
        }
    }

    private function inverted(int $cut, bool $specified): void
    {
        $s = $this->seq;
        $order = $specified ? ReadingOrder::Specified : ReadingOrder::Comma;
        if ($specified) {
            $this->mapped($order, NameConvention::Positional);

            return;
        }
        if ($s->links !== []) {
            if (max(array_keys($s->links)) < $cut) {
                $this->offer($cut, $order, NameConvention::LinkedSurnames);
            }

            return;
        }
        if (!$s->restoredParticle) {
            $this->mapped($order, NameConvention::Positional);
        }
        $this->offer($cut, $order, NameConvention::FamilyBlock);
        if ($cut > 1) {
            $this->offer($cut, $order, NameConvention::MultipleSurnames, range(1, $cut - 1));
            foreach (FamilyPartitions::pairs(0, $cut) as $breaks) {
                $this->offer($cut, $order, NameConvention::MultipleSurnames, $breaks);
            }
        }
    }

    private function linked(): void
    {
        $s = $this->seq;
        // Called only when $s->links is not empty.
        $link = array_key_first($s->links);
        if ($link === 1) {
            $this->offer(0, ReadingOrder::Undetermined, NameConvention::LinkedSurnames);

            return;
        }
        // The left surname can itself contain a head followed by a particle phrase.
        for ($cut = $link - 1; $cut >= max(1, $link - 3); --$cut) {
            $this->offer($cut, ReadingOrder::GivenFirst, NameConvention::LinkedSurnames);
        }
    }

    private function single(): void
    {
        $s = $this->seq;
        $base = $s->base;
        $this->mapped(ReadingOrder::Undetermined, NameConvention::Partial);
        if ($s->initialEnd || $base->isJoint()) {
            return;
        }
        if ($this->mode->global && $s->prefixed(0) && $base->getFirstname() === '') {
            // Re-render prefix tokens using the original spelling, including
            // deliberately capitalized particles in a surname-only field.
            $this->offer(0, ReadingOrder::Undetermined, NameConvention::Partial);
        }
        if ($base->getFirstname() !== '') {
            $this->offer(0, ReadingOrder::Undetermined, NameConvention::Partial);
            // A short particle can also be the first syllable of a
            // romanized given name. Keep the surname reading in contention.
            if ($this->mode->global && count($s->units[0]) === 2
                && WordShape::syllable($s->particles[$s->units[0][0]] ?? '') && WordShape::syllable($s->head(0))) {
                $this->offer(1, ReadingOrder::Undetermined, NameConvention::Partial);
            }
        } else {
            $this->offer(1, ReadingOrder::Undetermined, NameConvention::Partial);
        }
        $word = $s->head(0);
        if ($s->prefixed(0) || preg_match(self::UNSPACED_NAME, $word) !== 1) {
            return;
        }

        // Without spaces neither the boundary nor even the presence of a
        // surname is certain. Keep the intact form and competing short splits.
        preg_match_all('/\X/u', $word, $clusters);
        $length = count($clusters[0]);
        for ($i = 1; $i <= min($length - 1, 3); ++$i) {
            if ($clusters[0][$i] === '々') {
                continue;
            }
            $family = implode('', array_slice($clusters[0], 0, $i));
            $given = implode('', array_slice($clusters[0], $i));
            $parts = [];
            foreach ($base->getParts() as $part) {
                if ($part instanceof GivenNamePart || $part instanceof Lastname) {
                    $parts[] = new Lastname($family);
                    $parts[] = new Firstname($given);
                } else {
                    $parts[] = is_string($part) ? $part : clone $part;
                }
            }
            $this->add($this->scorer->evaluate((clone $base)->setParts($parts), [$family], [], ReadingOrder::FamilyFirst, NameConvention::Unspaced));
        }
    }

    private function orderCues(): void
    {
        $s = $this->seq;
        if ($s->initialEnd || $s->prefixed(0) || $s->prefixed(1)) {
            return;
        }
        $this->offer(1, ReadingOrder::FamilyFirst, NameConvention::LeadingFamily);
    }

    private function lineage(): void
    {
        $s = $this->seq;
        $n = $this->n;
        if ($n === 3 && !$s->initialEnd) {
            foreach ([1, 2] as $i) {
                if (preg_match('/(?:ович|евич|овна|евна|ична|ovich|evich|ovna|evna)\z/u', $s->heads[$i])) {
                    $this->offer(
                        $i === 1 ? 2 : 1,
                        $i === 1 ? ReadingOrder::GivenFirst : ReadingOrder::FamilyFirst,
                        NameConvention::Patronymic,
                        lineageStart: $i
                    );
                }
            }
        }

        // Upstream reads "Ibn Khaldun" or "bin Laden" as middle name and surname.
        if ($this->mode->upstream) {
            return;
        }

        for ($i = 1; $i < $n - 1; ++$i) {
            if (!$s->isFiliation($i)) {
                continue;
            }
            $cut = $i + 2;
            // Parent names between successive filiation particles may
            // themselves be compound. Leave a following family block intact.
            for ($next = $cut; $next < $n - 1; ++$next) {
                if ($s->isFiliation($next)) {
                    $cut = $next + 2;
                }
            }
            $this->offer($cut, ReadingOrder::GivenFirst, NameConvention::Lineage, lineageStart: $i);

            return;
        }
    }

    private function natural(): void
    {
        $s = $this->seq;
        $n = $this->n;
        // "de Jesús" closes a religious given name (María Teresa de Jesús) and
        // is not a surname, so no family reading may end with it.
        $religious = $s->endsWithReligiousPhrase();
        if (!$s->restoredParticle && !$religious) {
            $this->mapped(ReadingOrder::GivenFirst, NameConvention::Positional);
        }

        // One, two or more family units. Do not enumerate every possible
        // partition of a long sequence. Keep at most four right-hand units.
        for ($count = 1; !$religious && $count <= min(4, $n - 1); ++$count) {
            $cut = $n - $count;
            $breaks = $count === 1 ? [] : range($cut + 1, $n - 1);
            $this->offer($cut, ReadingOrder::GivenFirst, $count === 1 ? NameConvention::FinalFamily : NameConvention::MultipleSurnames, $breaks);
            foreach (FamilyPartitions::pairs($cut, $n) as $breaks) {
                $this->offer($cut, ReadingOrder::GivenFirst, NameConvention::MultipleSurnames, $breaks);
            }
            if ($count === 2 && ($this->mode->global || $s->prefixed($cut + 1))) {
                $this->offer($cut, ReadingOrder::GivenFirst, NameConvention::CompoundSurname);
            }
        }
        if ($n <= 3 && !$s->initialEnd && $s->base->getSalutation() === '') {
            $this->offer($n, ReadingOrder::Undetermined, NameConvention::Partial);
        }
    }
}
