<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\NameConvention;
use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Signal;

/**
 * @internal
 */
final class WritingSystem implements Signal
{
    public function detect(Candidate $c): iterable
    {
        $s = $c->seq;
        $b = $c->boundary;
        if ($c->mode->global && $c->natural && $b !== null) {
            if (($b > 2 && $s->changesScript($b) && !$s->changesScript($b - 1) && $s->changesScript($b - 2))
                || ($b > 1 && $s->changesScript($b - 1) && $c->groups > 1)) {
                yield Evidence::MixedGiven;
            }
            for ($i = $b + 1; $i < $c->n; ++$i) {
                if (!in_array($i, $c->breaks, true) && $s->changesScript($i)) {
                    yield Evidence::MixedFamily;
                    break;
                }
            }
        }
        if ($b !== null && $c->mode->global && $s->changesScript($b)) {
            yield Evidence::Script;
            if ($b > 1 && $s->changesScript($b - 1)) {
                yield Evidence::Consecutive;
            } elseif ($b > 2 && str_contains($s->head($b - 1), '-')) {
                yield Evidence::PreviousHyphen;
            }
        }
        if ($c->convention === NameConvention::Unspaced) {
            $word = $s->head(0);
            $length = (int) preg_match_all('/\X/u', $word);
            $cut = (int) preg_match_all('/\X/u', $c->families[0]);
            if (preg_match('/\A(\p{Han}[ノのヶケ]\p{Han}|\p{Han}+)[\p{Hiragana}\p{Katakana}\p{Hangul}]+\z/u', $word, $match)
                || preg_match('/\A(\p{Hangul}+)\p{Han}+\z/u', $word, $match)) {
                yield $cut === preg_match_all('/\X/u', $match[1]) ? Evidence::Unspaced : Evidence::OtherSplit;
            } elseif ($length === 2) {
                yield Evidence::ShortSplit;
            } elseif ($cut === min(3, $length - 2)) {
                yield Evidence::Unspaced;
            } elseif ($cut <= 2 && $length - $cut <= 3) {
                yield Evidence::PlausibleSplit;
            } else {
                yield Evidence::OtherSplit;
            }
        }
        if ($c->convention === NameConvention::LeadingFamily) {
            $first = $s->head(0);
            $second = $s->head(1);
            // Kana embedded between Han characters can belong to a single
            // family unit. A separate kana block is still a plausible given.
            if (preg_match('/\A\p{Han}+[\p{Hiragana}\p{Katakana}]+\p{Han}+\z/u', $first)
                && preg_match('/\A[\p{Hiragana}\p{Katakana}]+\z/u', $second)) {
                yield Evidence::AsianOrder;
                return;
            }
            if (preg_match('/\A\p{Han}+[ノのヶケ]\p{Han}+\z/u', $second)
                && preg_match('/\A\p{Han}+\z/u', $first)) {
                yield Evidence::EmbeddedKana;
                return;
            }
            if (preg_match('/\A[\p{Hiragana}\p{Katakana}]+\z/u', $first) && preg_match('/\A\p{Han}+\z/u', $second)) {
                yield Evidence::Kana;
            } elseif (preg_match('/\A[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]+\z/u', $first . $second)
                && (!$s->changesScript(1) || preg_match('/\A\p{Han}+\z/u', $first) && preg_match('/\A[\p{Hiragana}\p{Katakana}]+\z/u', $second))) {
                yield $s->changesScript(1) ? Evidence::AsianOrder : Evidence::UnmarkedAsianOrder;
            } elseif (preg_match('/[ăâđêôơư\x{1EA0}-\x{1EF9}]/iu', $first) && preg_match('/[\x{1EA0}-\x{1EF9}]/u', $first . $second)) {
                yield Evidence::Vietnamese;
            } elseif ($c->n === 2 && !$s->changesScript(1) && $s->heads[0] !== $s->heads[1]
                && preg_match('/\A\p{Lu}{3,}\z/u', $first) && preg_match('/\p{Ll}/u', $second)) {
                yield Evidence::LeadingCapitals;
            }
        }
    }
}
