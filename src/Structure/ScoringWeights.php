<?php

namespace Iliaal\NameParser\Structure;

/**
 * Signed points per observation. Arms are grouped by the detector that emits
 * the evidence, in the order the detectors run. Each case appears once.
 */
final readonly class ScoringWeights
{
    /**
     * @param list<class-string<Signal>> $disabled
     * @param list<Evidence> $excluded
     */
    public function __construct(public array $disabled = [], public array $excluded = []) {}

    public function points(Evidence $evidence, Candidate $candidate): int
    {
        return match ($evidence) {
            // Signal\Consistency
            Evidence::BareInitial => -5,
            Evidence::UnmarkedMiddle => -2,
            Evidence::AdjacentPrefixes => -1,
            Evidence::LongGiven => 2 - (int) $candidate->boundary,
            // Signal\Completeness
            Evidence::IsolatedFamilyForm => 1,
            Evidence::ArticleCompound => 1,
            Evidence::UnmarkedGiven => -1,
            Evidence::IsolatedPrefix => 2,
            Evidence::Single => 0,
            Evidence::MappedPartial => 1,
            Evidence::EmptyField => 7,
            Evidence::FamilyOnly => -2,
            Evidence::GivenOnly => -3,
            Evidence::ContractedGiven => 1,
            Evidence::ArticleGiven => 1,
            Evidence::PrefixedGiven => -1,
            Evidence::CompoundGiven => -3,
            // Signal\Position
            Evidence::Specified => 5,
            Evidence::Comma => 1,
            Evidence::SpanishPosition => -1,
            Evidence::IberianPosition => 1,
            Evidence::Position => 2,
            Evidence::FinalGroup => 0,
            Evidence::IberianPair => 0,
            Evidence::Pair => -2,
            Evidence::CompoundPair => -2,
            Evidence::PortugueseSeries => -2,
            Evidence::Series => -5,
            Evidence::BalancedLink => 3,
            Evidence::UnmarkedOrder => -4,
            // Signal\Convention
            Evidence::CompoundBlock => 4,
            Evidence::UnmarkedBlock => -1,
            Evidence::SplitBlock => 1,
            Evidence::UnmarkedSplit => -1,
            Evidence::LongPair => 2,
            Evidence::PrefixedPair => 2,
            // Signal\Connector
            Evidence::CommaLink => 6,
            Evidence::FamilyLink => 1,
            Evidence::Link => 4,
            // Signal\Particle
            Evidence::CompletePhrase => 2,
            Evidence::SeparatePrefix => 1,
            Evidence::ContractedPhrase => 2,
            Evidence::Detached => -2,
            Evidence::DistinctPrefixes => 2,
            Evidence::ArticleBeforeBoundary => 2,
            Evidence::LeadingParticle => 2,
            Evidence::GivenPhrase => 2,
            Evidence::InternalParticle => 1,
            Evidence::ShorterSecondPrefix => 1,
            Evidence::Parallel => 1,
            // Signal\Cohesion
            Evidence::JoinedBeforeFiliation => 3,
            Evidence::InternalModifier => 1,
            Evidence::RomanizedPair => $candidate->link !== null || $candidate->groups === 2 ? 1 : 3,
            Evidence::PossibleFiliationBlock => 3,
            Evidence::BoundedModifier => 2,
            Evidence::ModifierInPair => 1,
            Evidence::ParallelModifiers => 4,
            Evidence::LinkedModifier => 1,
            Evidence::PostposedAdjective => 2,
            Evidence::DescentSuffix => 2,
            Evidence::UnmarkedLink => -2,
            Evidence::HyphenCompound => 1,
            Evidence::Compound => -1,
            Evidence::IberianModifier => 4,
            Evidence::Modifier => 1,
            Evidence::UnmarkedGrouping => -3,
            Evidence::GroupedTail => 2,
            Evidence::FiliationBlock => preg_match('/^\p{Latin}/u', $candidate->seq->head($candidate->n - 2)) ? 2 : 3,
            Evidence::FiliationCase => 1,
            // Signal\Morphology
            Evidence::AffixedSurname => 4,
            Evidence::ParallelEndings => 3,
            Evidence::Patronymic => 4,
            Evidence::Lineage => 5,
            Evidence::GivenAffiliation => -2,
            Evidence::ArabicArticle => 3,
            Evidence::Hiatus => 1,
            Evidence::FamilyAffix => 1,
            Evidence::CompactFamilyHead, Evidence::PairedZEndings, Evidence::UnaccentedPlural => 0,
            Evidence::Ending => 2,
            Evidence::ModifierEnding => 1,
            // Signal\Orthography
            Evidence::MarkedFamilyStart => 3,
            Evidence::Capitals => 0,
            Evidence::Hyphen => 2,
            Evidence::LinkedHyphen => 3,
            // Signal\WritingSystem
            Evidence::MixedGiven => -2,
            Evidence::MixedFamily => -2,
            Evidence::UnmarkedAsianOrder => 5,
            Evidence::PlausibleSplit => 1,
            Evidence::Script => 3,
            Evidence::Consecutive => -3,
            Evidence::PreviousHyphen => -1,
            Evidence::ShortSplit => 0,
            Evidence::Unspaced => 2,
            Evidence::OtherSplit => -1,
            Evidence::EmbeddedKana => 3,
            Evidence::Kana => 6,
            Evidence::AsianOrder => 9,
            Evidence::LeadingCapitals => 0,
            Evidence::Vietnamese => 8,
        };
    }
}
