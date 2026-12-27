<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\NameConvention;
use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Signal;

/**
 * @internal
 */
final class Position implements Signal
{
    public function detect(Candidate $c): iterable
    {
        $s = $c->seq;
        $b = $c->boundary;
        if ($c->order === ReadingOrder::Specified) {
            yield Evidence::Specified;
        } elseif ($c->order === ReadingOrder::Comma) {
            yield Evidence::Comma;
        } elseif ($c->convention === NameConvention::Positional) {
            yield $c->mode->spanish ? Evidence::SpanishPosition : ($c->iberian ? Evidence::IberianPosition : Evidence::Position);
        }
        if ($c->convention === NameConvention::LeadingFamily) {
            yield Evidence::UnmarkedOrder;
        }
        if ($c->natural) {
            // Three heads can still represent just two surnames.
            if ($c->groups === 3 && count($c->families) === 2) {
                yield Evidence::CompoundPair;
                return;
            }
            yield match ($c->groups) {
                1 => Evidence::FinalGroup,
                2 => $c->iberian ? Evidence::IberianPair : Evidence::Pair,
                default => $c->mode->portuguese ? Evidence::PortugueseSeries : Evidence::Series,
            };
        }
        if ($c->link === 4 && $b === 2 && !$s->prefixed(2) && !$s->prefixed(3)) {
            yield Evidence::BalancedLink;
        }
    }
}
