<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Signal;
use Iliaal\NameParser\Structure\WordShape;
use Iliaal\NameParser\Text;

/**
 * @internal
 */
final class Orthography implements Signal
{
    public function detect(Candidate $c): iterable
    {
        $s = $c->seq;
        $b = $c->boundary;
        if ($b === null) {
            return;
        }
        // A self-contained family form can close a preceding given phrase.
        if ($c->mode->global && $c->natural && $b === 2
            && (($s->isPostmodifier(1) && !$s->markedArticleSurname(1) && $s->givenPhraseOpening()) || $s->startsWith(1, 'el', 'al'))
            && !$s->changesScript(1) && !$s->changesScript($b) && !WordShape::hyphenated($s->head(0))
            && WordShape::markedFamily($s->head($b))) {
            yield Evidence::MarkedFamilyStart;
        }
        if ($c->iberian && mb_strlen($s->head($b), 'UTF-8') > 1 && Text::isUpperCase($s->head($b)) && preg_match('/\p{Ll}/u', $s->head($b - 1))) {
            yield Evidence::Capitals;
        }
        if ($c->natural && $c->iberian && $c->groups === 2 && str_contains($s->head($b), '-')) {
            yield Evidence::Hyphen;
        }
        if ($b === 1 && $c->link === 3 && str_contains($s->head(0), '-') && !$s->prefixed(1) && !$s->prefixed(2)) {
            yield Evidence::LinkedHyphen;
        }
    }
}
