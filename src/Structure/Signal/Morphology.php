<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\NameConvention;
use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Signal;
use Iliaal\NameParser\Structure\WordShape;

/**
 * @internal
 */
final class Morphology implements Signal
{
    public function detect(Candidate $c): iterable
    {
        $s = $c->seq;
        // A shared derivational pattern is stronger than a lone suffix.
        $ending = '/\A\p{L}{2,}?(?:([sc]k[ia]|sk[ýá]|ск(?:ий|ая))|([ое]ва?)|([oe]vić|[ое]ви[ћч])|(son|dóttir))\z/u';
        $b = $c->boundary;
        $n = $c->n;
        if ($c->convention === NameConvention::Patronymic) {
            yield Evidence::Patronymic;
        }
        if ($c->convention === NameConvention::Lineage) {
            yield Evidence::Lineage;
        }
        if ($b === null) {
            return;
        }
        if ($c->mode->global && $c->natural && $c->groups === 2 && count($c->families) === 2
            && preg_match($ending, $s->heads[$b], $left)
            && preg_match($ending, $s->heads[$b + 1], $right)
            && array_key_last($left) === array_key_last($right)) {
            yield Evidence::ParallelEndings;
        }
        if ($c->mode->global && $c->natural && $c->groups === 2 && count($c->families) === 2
            && $s->changesScript($b + 1) && !$s->changesScript($b) && ($b === 1 || !$s->changesScript($b - 1))
            && WordShape::markedFamily($s->head($b))) {
            yield Evidence::AffixedSurname;
        }
        // An article and a nisba-like ending weigh against extending
        // the given block. They do not determine which surname is first.
        if ($c->mode->global && $c->natural && $b > 1 && $s->startsWith($b - 1, 'al', 'el')
            && preg_match('/\A\p{Latin}{3,}(?:i|ī|iyy)\z/u', $s->heads[$b - 1])) {
            yield Evidence::GivenAffiliation;
        }
        if ($c->mode->global && $b === 2 && WordShape::arabicArticle($s->head(1))) {
            yield Evidence::ArabicArticle;
        }
        if ($c->natural && $c->iberian && $c->groups === 2) {
            if ($n === 3 && !$s->prefixed($b) && !str_contains($s->head($n - 1), '-')
                && $s->patronymicEnding($n - 1) && WordShape::iberianFamilyHead($s->heads[$b]) && str_ends_with($s->heads[$b], 'a')) {
                yield Evidence::Hiatus;
            }
            // An -es plural after a preposition is weak unless a separate
            // prefix or script boundary independently supports the cut.
            $nextPrefix = $s->hasArticle($b) && $s->prefixed($b + 1) && !$s->isPostmodifier($b + 1);
            // One given name and two surnames: the middle word reads as a surname
            // when its ending says so, as for Pérez, Díaz or Cárdenas.
            $surnameEnding = $s->patronymicEnding($b)
                || ($n === 3 && $b === 1 && WordShape::hispanicSurnameShape($s->heads[$b]));
            if ($surnameEnding && (!$s->isPostmodifier($b) || $nextPrefix
                || (!$s->hasArticle($b) && $s->changesScript($b + 1)))) {
                yield Evidence::Ending;
            }
        }
        $modifier = $c->modifier();
        if (($modifier !== null && $s->patronymicEnding($modifier - 1))
            || (!$s->prefixed($b) && $s->patronymicEnding($b) && $c->link !== null && $b < $c->link - 1 && $s->isPostmodifier($b + 1))) {
            yield Evidence::ModifierEnding;
        }
    }
}
