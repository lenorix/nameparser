<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Signal;

/**
 * @internal
 */
final class Convention implements Signal
{
    public function detect(Candidate $c): iterable
    {
        $s = $c->seq;
        $b = $c->boundary;
        $n = $c->n;
        if ($c->order === ReadingOrder::Comma && $c->cut !== null && $c->link === null) {
            yield $c->mode->spanish || ($c->cut > 1 && $c->marked) ? Evidence::CompoundBlock : Evidence::UnmarkedBlock;
            if ($c->breaks !== []) {
                yield $c->mode->spanish || $c->mode->portuguese ? Evidence::SplitBlock : Evidence::UnmarkedSplit;
            }
        }
        if ($b !== null && $c->natural && $c->iberian && $c->groups === 2) {
            if ($n >= 4 && !($s->isPostmodifier($b) && ($s->changesScript($b - 1) || $s->patronymicEnding($b - 1)))) {
                yield Evidence::LongPair;
            } elseif ($n === 3 && ($s->prefixed($b) || $s->prefixed($b + 1))) {
                // A bare preposition can open the sole family block. It
                // supplies no evidence that the previous head belongs to it.
                if ($s->ambiguousFamilyStart($b + 1)) {
                    return;
                }
                yield Evidence::PrefixedPair;
            }
        }
    }
}
