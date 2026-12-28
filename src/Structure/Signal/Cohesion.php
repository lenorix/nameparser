<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\FamilyPartitions;
use Iliaal\NameParser\Structure\Sequence;
use Iliaal\NameParser\Structure\Signal;
use Iliaal\NameParser\Structure\WordShape;

/**
 * @internal
 */
final class Cohesion implements Signal
{
    public function detect(Candidate $c): iterable
    {
        $s = $c->seq;
        $b = $c->boundary;
        if ($c->order === ReadingOrder::Comma && $c->cut !== null && $c->cut >= 3 && count($c->breaks) === 1) {
            yield FamilyPartitions::supported($s, 0, $c->cut, $c->breaks[0]) ? Evidence::GroupedTail : Evidence::UnmarkedGrouping;
        }
        $start = $c->order === ReadingOrder::Comma ? 0 : $b;
        $end = $c->order === ReadingOrder::Comma ? $c->cut : $c->n;
        if ($c->mode->global && $start !== null && $end !== null && $end >= $start + 2 && $c->link === null) {
            $left = $start;
            foreach ([...$c->breaks, $end] as $right) {
                if ($right === $left + 2 && !$s->prefixed($left) && !$s->prefixed($left + 1)) {
                    if (WordShape::postposedAdjective($s->heads[$left], $s->heads[$left + 1])) {
                        yield Evidence::PostposedAdjective;
                    } elseif (WordShape::descentSuffix($s->heads[$left], $s->heads[$left + 1])) {
                        yield Evidence::DescentSuffix;
                    }
                }
                $left = $right;
            }
        }
        if ($start !== null && $end === $start + 4 && $c->breaks === [$start + 2]
            && !$s->prefixed($start) && $s->isPostmodifier($start + 1)
            && ($start !== 1 || !$s->ambiguousFamilyStart($start + 1))
            && !$s->prefixed($start + 2) && $s->isPostmodifier($start + 3)) {
            yield Evidence::ParallelModifiers;
        } elseif ($start !== null && $end !== null && $end >= $start + 3 && count($c->breaks) === 1
            && ($c->natural || $c->order === ReadingOrder::Comma)
            && $this->markedFamilyBoundary($c, $start)) {
            // Check the two sides of the proposed cut separately. A particle
            // opening the other surname is never a complement of this one.
            $split = $c->breaks[0];
            if (($split === $start + 2 && $s->supportsModifier($start + 1))
                || ($split === $end - 2 && $s->supportsModifier($end - 1))) {
                yield Evidence::ModifierInPair;
            }
        }
        if ($start !== null && $end === $start + 2 && count($c->families) === 1 && !$s->prefixed($start)) {
            $head = $s->heads[$start];
            $elision = preg_match("/^d['’]\p{L}/iu", $s->head($start + 1)) === 1;
            $marked = $start === 0 || $s->changesScript($start) || ($start === 1 && $s->patronymicEnding($start));
            if ($marked && (($elision && WordShape::frenchDerivation($head)) || $s->supportsModifier($start + 1))) {
                yield Evidence::BoundedModifier;
                return;
            }
            if ($c->natural && $c->mode->global && !$s->changesScript($start + 1)
                && !WordShape::markedFamily($s->head($start))) {
                if ($elision && WordShape::frenchDerivation($head)) {
                    yield Evidence::InternalModifier;
                    return;
                }
                if ($s->isPostmodifier($start + 1)) {
                    if ($start <= 2 && (($s->supportsModifier($start + 1) && !$s->ambiguousFamilyStart($start + 1))
                        || ($start === 1 && WordShape::hyphenated($s->head(0))))) {
                        yield Evidence::InternalModifier;
                    }
                    return;
                }
            }
        }
        if ($b === null) {
            return;
        }
        $romanized = $c->mode->global && $this->romanizedPair($c, $b);
        if ($romanized) {
            yield Evidence::RomanizedPair;
            if ($c->link !== null || $c->groups === 2) {
                return;
            }
        }
        if ($c->link !== null && $b < $c->link - 1) {
            if (!$s->isPostmodifier($b + 1)) {
                yield Evidence::UnmarkedLink;
            } elseif (!$s->prefixed($b) && !$s->ambiguousFamilyStart($b + 1)
                && (!$s->startsWith($b + 1, 'do', 'da', 'dos', 'das') || $s->patronymicEnding($b)
                    || $s->supportsModifier($b + 1))) {
                yield Evidence::LinkedModifier;
            }
        }
        if ($c->natural && $c->groups === 2 && !$c->breaks) {
            if ($c->mode->global && $s->hasTerminalFiliationBlock($b)) {
                yield $s->changesScript($b) ? Evidence::FiliationBlock : Evidence::PossibleFiliationBlock;
                // A transliterated marker also admits a descent reading.
                // Only use sentence case to break that structural tie.
                if ($s->changesScript($b) && preg_match('/^(?=\p{Latin})\p{Lu}\p{Ll}+$/u', $s->head($b))) {
                    yield Evidence::FiliationCase;
                }
                if (!$s->changesScript($b) && $b === 1 && WordShape::hyphenated($s->head(0))) {
                    yield Evidence::JoinedBeforeFiliation;
                }
                return;
            }
            if ($b !== 1 || !str_contains($s->head(0), '-') || $s->prefixed(1)) {
                yield Evidence::Compound;
            } elseif (!WordShape::markedFamily($s->head($b)) || !$this->independentPrefix($s, $b + 1)) {
                // A joined given name marks where the surnames begin. It
                // cannot join a marked head to an independent family prefix.
                yield Evidence::HyphenCompound;
            }
        }
        if ($c->natural && $c->groups >= 3 && count($c->breaks) === 1) {
            if ($c->modifier() !== null) {
                yield $c->iberian ? Evidence::IberianModifier : Evidence::Modifier;
            } else {
                yield FamilyPartitions::supported($s, $b, $c->n, $c->breaks[0]) ? Evidence::GroupedTail : Evidence::UnmarkedGrouping;
            }
        }
    }

    private function markedFamilyBoundary(Candidate $c, int $start): bool
    {
        $s = $c->seq;
        return $c->order === ReadingOrder::Comma || $s->changesScript($start)
            || ($start === 1 && WordShape::hyphenated($s->head(0)))
            || $this->independentPrefix($s, $start);
    }

    private function independentPrefix(Sequence $s, int $unit): bool
    {
        return $s->prefixed($unit) && !$s->isPostmodifier($unit);
    }

    private function romanizedPair(Candidate $c, int $b): bool
    {
        $s = $c->seq;
        $end = $c->link ?? ($c->breaks[0] ?? $c->n);
        if ((!$c->natural && $c->link === null) || $end !== $b + 2
            || $s->prefixed($b) || $s->prefixed($b + 1)
            || !WordShape::syllable($s->head($b)) || !WordShape::syllable($s->head($b + 1))) {
            return false;
        }
        // A joined given form can independently anchor the left edge.
        // Otherwise require Han on the right and a dissimilar preceding word.
        $previous = $s->head($b - 1);
        return WordShape::joinedSyllables($previous)
            || ($end < $c->n && preg_match('/^\p{Han}+$/u', $s->head($end)) && !WordShape::syllable($previous));
    }
}
