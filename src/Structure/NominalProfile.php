<?php

namespace Iliaal\NameParser\Structure;

use Iliaal\NameParser\NameConvention;
use Iliaal\NameParser\ReadingOrder;

/**
 * @internal
 */
enum NominalProfile: string
{
    case Single = 'single-family';
    case DoubleFamily = 'double-family';
    case Series = 'family-series';
    case Leading = 'family-first';
    case Descent = 'descent';
    case Partial = 'partial';

    /**
     * @return non-empty-list<self>
     */
    public static function compatible(Candidate $c): array
    {
        if ($c->convention === NameConvention::Partial) {
            return $c->mode->portuguese && $c->cut === $c->n ? [self::Partial, self::Series] : [self::Partial];
        }
        if ($c->convention->isDescent()) {
            return [self::Descent];
        }
        if ($c->order === ReadingOrder::FamilyFirst) {
            return [self::Leading];
        }
        $count = count($c->families);
        $profiles = [$count > 2 ? self::Series : ($count === 2 ? self::DoubleFamily : self::Single)];
        if ($count === 1 && $c->iberian && $c->convention !== NameConvention::Positional) {
            $profiles[] = self::DoubleFamily;
        }
        if ($count <= 2 && $c->mode->portuguese && $c->convention !== NameConvention::Positional) {
            $profiles[] = self::Series;
        }
        return $profiles;
    }

    public function supports(Evidence $fact, Candidate $candidate): bool
    {
        return match ($fact) {
            Evidence::ContractedGiven => $this === self::Series,
            Evidence::ContractedPhrase => $this === self::Series
                || ($this === self::DoubleFamily && $candidate->groups >= 2),
            Evidence::LongPair, Evidence::PrefixedPair, Evidence::ShorterSecondPrefix,
            Evidence::IberianModifier => $this === self::DoubleFamily,
            Evidence::GivenPhrase => $this === self::DoubleFamily,
            default => true,
        };
    }
}
