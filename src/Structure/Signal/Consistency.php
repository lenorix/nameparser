<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Signal;

/**
 * @internal
 */
final class Consistency implements Signal
{
    public function detect(Candidate $c): iterable
    {
        $s = $c->seq;
        $b = $c->boundary;
        $n = $c->n;
        if ($c->cut !== null && !$c->order->familyLeads() && $s->initialEnd > $c->cut) {
            yield Evidence::BareInitial;
        }
        // Explicit descent markers already explain the intervening words.
        if ($c->convention->isDescent()) {
            return;
        }
        if ($c->mode->global && $c->iberian && $c->name->getMiddlename() !== '' && !$s->initialEnd && $c->order === ReadingOrder::GivenFirst) {
            yield Evidence::UnmarkedMiddle;
        }
        if ($b !== null && $b === $n - 1 && $s->prefixed($b - 1) && $s->prefixed($b)) {
            yield Evidence::AdjacentPrefixes;
        }
        if ($b !== null && $b > 2 && (!$s->prefixed(1) || $s->isPostmodifier(1))) {
            yield Evidence::LongGiven;
        }
    }
}
