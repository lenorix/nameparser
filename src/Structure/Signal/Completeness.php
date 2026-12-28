<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\NameConvention;
use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Signal;
use Iliaal\NameParser\Structure\WordShape;

/**
 * @internal
 */
final class Completeness implements Signal
{
    public function detect(Candidate $c): iterable
    {
        $s = $c->seq;
        $n = $c->n;
        if ($c->convention !== NameConvention::Partial || $c->order === ReadingOrder::Specified) {
            return;
        }
        if ($c->cut === null) {
            yield $n === 1 ? Evidence::Single : Evidence::MappedPartial;
        } elseif ($s->base->getSuffix() === '' && $c->mode->global && ($c->cut === 0
            ? str_ends_with($c->name->getSource() ?? '', ',') : str_starts_with($c->name->getSource() ?? '', ','))) {
            yield Evidence::EmptyField;
        } elseif ($c->cut === 0) {
            yield $this->family($c);
        } elseif ($n === 1) {
            yield Evidence::GivenOnly;
        } elseif ($s->endsWithReligiousPhrase()) {
            yield Evidence::ArticleGiven;
        } elseif ($n === 2 && $c->mode->global && !$s->changesScript(1) && !$s->prefixed(1)
            && (WordShape::arabicConstruct($s->heads[0], $s->heads[1])
                || (WordShape::arabicArticle($s->head(1)) && preg_match('/^a([a-z]+)-\1/i', $s->head(1))))) {
            yield Evidence::ArticleCompound;
        } elseif ($n === 2 && $c->iberian && !$s->changesScript(1)
            && $s->startsWith(1, 'de', 'del') && $s->hasArticle(1) && !$s->markedArticleSurname(1)
            && $s->givenPhraseOpening() && !WordShape::stressedGivenOpening($s->heads[0])) {
            yield Evidence::ArticleGiven;
        } elseif ($n === 2 && $c->mode->portuguese && $s->startsWith(1, 'da', 'do', 'das', 'dos')
            && $s->isPostmodifier(1) && !$s->changesScript(1)
            && preg_match('/\A\p{Latin}+[aeiouáéíóú]a\z/u', $s->heads[0])
            && preg_match('/\A\p{Latin}+\z/u', $s->heads[1])) {
            // Weak prior for a devotional compound. The same spelling can
            // also be an ordinary given name followed by a prefixed surname.
            yield Evidence::ContractedGiven;
        } elseif ($c->mode->global && $n === 2 && !$s->prefixed(0) && !$s->prefixed(1)
            && !$s->changesScript(1) && !$s->initialEnd) {
            yield Evidence::UnmarkedGiven;
        } else {
            yield $s->prefixed(1) ? Evidence::PrefixedGiven : Evidence::CompoundGiven;
        }
    }

    private function family(Candidate $c): Evidence
    {
        $s = $c->seq;
        if ($s->prefixed(0)) {
            return Evidence::IsolatedPrefix;
        }
        if (!$c->mode->global) {
            return Evidence::FamilyOnly;
        }
        // An elided d' also occurs in given names, so it needs context.
        if ($c->n === 1 && (WordShape::familyAffix($s->head(0), false) || WordShape::arabicArticle($s->head(0))
            || preg_match('/\A(?:ال\p{Arabic}{2,}ي|\p{Arabic}{2,}\x{200C}?زاده|\p{Latin}{2,}zadeh)\z/u', $s->heads[0]))) {
            return Evidence::IsolatedFamilyForm;
        }
        if ($c->n === 2 && !$s->prefixed(1) && WordShape::descentSuffix($s->heads[0], $s->heads[1])) {
            return Evidence::IsolatedFamilyForm;
        }
        // A prepositional complement reinforces an Iberian patronymic.
        // A bare -iz can also end a given name, so require a diphthong there.
        if ($c->n === 2 && !$s->changesScript(1) && $s->isPostmodifier(1)
            && (str_ends_with($s->heads[0], 'ez') || WordShape::hispanicSurnameShape($s->heads[0])
                || preg_match('/\A\p{Latin}+[aeou]iz\z/u', $s->heads[0])
                || ($s->startsWith(1, 'da', 'do', 'dos', 'das') && preg_match('/eir[ao]\z/u', $s->heads[0])))) {
            return Evidence::IsolatedFamilyForm;
        }
        return Evidence::FamilyOnly;
    }
}
