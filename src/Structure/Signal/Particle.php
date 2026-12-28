<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Sequence;
use Iliaal\NameParser\Structure\Signal;
use Iliaal\NameParser\Structure\WordShape;

/**
 * @internal
 */
final class Particle implements Signal
{
    public function detect(Candidate $c): iterable
    {
        $s = $c->seq;
        if ($s->detached) {
            yield Evidence::Detached;
        }
        $b = $c->boundary;
        if ($c->order === ReadingOrder::Comma && $c->cut === 3 && $c->breaks === [2]
            && $s->isPostmodifier(1) && $s->hasArticle(1) && $s->isPostmodifier(2) && !$s->hasArticle(2)) {
            yield Evidence::ShorterSecondPrefix;
        }
        if ($b === null) {
            return;
        }
        // A joined given form already has a plausible closing edge.
        // Do not reward extending it over another preposition by default.
        $open = $b > 1 && !$s->changesScript(1) && !WordShape::hyphenated($s->head(0))
            && !$s->markedArticleSurname(1);
        if ($c->mode->global && $b === 2 && $open && $s->startsWith(1, 'el', 'al')
            && ($s->changesScript($b) || $s->prefixed($b) || WordShape::markedFamily($s->head($b))
                || ($c->groups === 2 && $s->isPostmodifier($b + 1)))) {
            yield Evidence::ArticleBeforeBoundary;
        }
        if ($c->natural && $c->groups === 2 && count($c->families) === 2
            && ($b <= 1 || (!$s->changesScript($b - 1) && !WordShape::iberianFamilyHead($s->heads[$b - 1])))
            && $s->isPostmodifier($b) && !$s->hasArticle($b) && !$s->supportsModifier($b)
            && $s->prefixed($b + 1) && !$s->isPostmodifier($b + 1)) {
            yield Evidence::DistinctPrefixes;
        }
        if ($s->prefixed($b) && (!$s->isPostmodifier($b) || $s->ambiguousFamilyStart($b)
            || ($b === 1 && $c->groups > 1 && !$s->givenPhraseOpening()
                && !($s->startsWith(1, 'da', 'do', 'dos', 'das') && $s->prefixed(2))))) {
            yield Evidence::LeadingParticle;
        }
        // "José de la Cruz de Sousa": after a name that opens with a stressed final
        // vowel (José), an article phrase without an accented complement followed
        // by a second particle group is a surname. A María phrase stays given.
        $surnamePair = $s->hasArticle(1) && $s->prefixed($b)
            && WordShape::stressedGivenOpening($s->heads[0])
            && preg_match('/[áéíóú]/u', $s->heads[1]) !== 1;
        if ($c->iberian && $open && $b === 2 && $s->startsWith(1, 'de', 'del') && !$surnamePair
            && ($s->givenPhraseOpening() || !$s->hasArticle(1) || $c->groups > 1)) {
            yield Evidence::GivenPhrase;
        } elseif ($c->mode->portuguese && $b === 2 && $c->natural && $s->startsWith(1, 'da', 'do', 'das', 'dos')
            && $open && ($s->changesScript($b) || $s->prefixed($b)
                || preg_match('/[aeiouáéíóú]a\z/u', $s->heads[0]))) {
            yield Evidence::ContractedPhrase;
        } elseif ($c->link !== null && $b > 1 && $s->prefixed($b - 1)) {
            yield Evidence::InternalParticle;
        }
        if ($c->mode->global && $c->natural && $b === 2 && $open && $s->isPostmodifier(1)
            && !$s->changesScript(2) && !$surnamePair
            && (preg_match('/[aeiouáéíóú]a\z/u', $s->heads[0])
                || preg_match('/[áéíóú]/u', $s->heads[1])
                || (($s->hasArticle(1) || !$s->prefixed(2)) && preg_match('/[áéíóú]/u', $s->heads[0])))) {
            yield Evidence::CompletePhrase;
        }
        $modifier = $c->modifier();
        if ($modifier === $b + 1 && $s->prefixed($modifier + 1)) {
            if ($this->startsNewSurname($s, $modifier)) {
                yield Evidence::SeparatePrefix;
            } elseif ($s->hasArticle($modifier) && $s->isPostmodifier($modifier + 1) && !$s->hasArticle($modifier + 1)) {
                yield Evidence::ShorterSecondPrefix;
            }
        }
        if ($c->link !== null && $b === $c->link - 1 && $s->prefixed($b) && $s->prefixed($c->link)
            && !($b === 2 && str_contains($s->head(0), '-') && $s->isPostmodifier($b))
            && $s->hasArticle($b) === $s->hasArticle($c->link) && !$s->modifierBeforePrefix($b)) {
            yield Evidence::Parallel;
        }
    }

    private function startsNewSurname(Sequence $s, int $modifier): bool
    {
        if ($s->modifierBeforePrefix($modifier) && $s->hasArticle($modifier + 1)) {
            return true;
        }
        if ($s->startsWith($modifier, 'da', 'do', 'dos', 'das')) {
            return $s->modifierBeforePrefix($modifier);
        }
        if (!$s->startsWith($modifier, 'de', 'del')) {
            return false;
        }
        if (!$s->isPostmodifier($modifier + 1)) {
            return true;
        }
        if (!$s->supportsModifier($modifier)) {
            return false;
        }
        // Parallel articles need an independent cue for the left boundary.
        return !$s->hasArticle($modifier) || ($s->hasArticle($modifier + 1)
            && (WordShape::hyphenated($s->head($modifier - 2)) || str_ends_with($s->heads[$modifier - 1], 'z')));
    }
}
