<?php

namespace Iliaal\NameParser\Structure;

use Iliaal\NameParser\Interpretation;
use Iliaal\NameParser\Name;
use Iliaal\NameParser\NameConvention;
use Iliaal\NameParser\ReadingOrder;

/**
 * @internal
 */
final readonly class Scorer
{
    private bool $marked;
    private bool $iberian;
    /**
     * @var list<Signal>
     */
    private array $signals;

    /**
     * @return list<Signal>
     */
    public static function signals(): array
    {
        /** @var list<Signal>|null $detectors */
        static $detectors;
        return $detectors ??= [
            new Signal\Consistency(),
            new Signal\Completeness(),
            new Signal\Position(),
            new Signal\Convention(),
            new Signal\Connector(),
            new Signal\Particle(),
            new Signal\Cohesion(),
            new Signal\Morphology(),
            new Signal\Orthography(),
            new Signal\WritingSystem(),
        ];
    }

    public function __construct(
        private Sequence $seq,
        private Mode $mode,
        private ScoringWeights $weights,
    ) {
        $n = count($seq->units);
        $this->signals = $weights->disabled === [] ? self::signals() : array_values(array_filter(self::signals(), fn(Signal $signal): bool => !in_array($signal::class, $weights->disabled, true)));
        $this->marked = preg_match('/[áéíóúñ]/u', implode(' ', $seq->heads)) === 1;
        $this->iberian = $mode->spanish || $mode->portuguese || ($this->marked && $n > 1
            && ($seq->startsWith(1, 'de', 'del') || $seq->patronymicEnding($n - 1)));
    }

    /**
     * Evidence that is dropped when another observation already covers it,
     * so one cue never earns points twice. Keys and values are Evidence names.
     */
    private const array SUPERSEDED_BY = [
        // Letter case contributes no points and cannot overcome another signal.
        Evidence::LeadingCapitals->name => [Evidence::UnmarkedOrder->name],
        // An apparent affiliation contradicts the article reading.
        Evidence::GivenAffiliation->name => [Evidence::ArticleBeforeBoundary->name],
        // Both cues support the same earlier split.
        Evidence::Ending->name => [Evidence::Hyphen->name],
        // The adjective explains both the grouping and the detached particle.
        Evidence::PostposedAdjective->name => [Evidence::Detached->name, Evidence::Compound->name,
            Evidence::CompoundPair->name, Evidence::UnmarkedGrouping->name],
        Evidence::DescentSuffix->name => [Evidence::Compound->name, Evidence::CompoundPair->name, Evidence::UnmarkedGrouping->name],
        // A single marked head should not supply multiple bonuses, and its
        // visible marker already supplies the closing edge.
        Evidence::AffixedSurname->name => [Evidence::MarkedFamilyStart->name, Evidence::Hyphen->name, Evidence::CompletePhrase->name],
        // The visible surname marker already supplies the closing edge.
        Evidence::MarkedFamilyStart->name => [Evidence::CompletePhrase->name],
    ];

    /**
     * @param array<string, Evidence> $observed
     * @return array<string, Evidence>
     */
    private function applySupersession(array $observed): array
    {
        // Decide from the original set so removal order cannot matter.
        $original = $observed;
        foreach (self::SUPERSEDED_BY as $winner => $losers) {
            if (isset($original[$winner])) {
                foreach ($losers as $loser) {
                    unset($observed[$loser]);
                }
            }
        }

        return $observed;
    }

    /**
     * All generated readings start on the same scale. Evidence is local to
     * the reading so no earlier candidate can affect the next one's score.
     *
     * @param list<string> $families
     * @param list<string> $links
     * @param list<int> $breaks
     */
    public function evaluate(
        Name $name,
        array $families,
        array $links,
        ReadingOrder $order,
        NameConvention $convention,
        ?int $cut = null,
        array $breaks = [],
    ): Interpretation {
        $candidate = new Candidate(
            $this->seq,
            $this->mode,
            $this->iberian,
            $this->marked,
            $name,
            $order,
            $convention,
            $cut,
            $breaks,
            $families
        );
        $observed = [];
        foreach ($this->signals as $signal) {
            foreach ($signal->detect($candidate) as $fact) {
                $observed[$fact->name] = $fact;
            }
        }
        foreach ($this->weights->excluded as $excluded) {
            unset($observed[$excluded->name]);
        }
        $observed = $this->applySupersession($observed);
        $scores = [];
        $winner = null;
        $maximum = null;
        $best = $points = [];
        $weights = [];
        foreach ($observed as $fact) {
            $weights[$fact->value] = $this->weights->points($fact, $candidate);
        }
        foreach (NominalProfile::compatible($candidate) as $profile) {
            $facts = $observed;
            $contributions = $weights;
            foreach ($observed as $fact) {
                if (!$profile->supports($fact, $candidate)) {
                    unset($facts[$fact->name], $contributions[$fact->value]);
                }
            }
            $score = array_sum($contributions);
            $scores[$profile->value] = $score;
            if ($maximum === null || $score > $maximum) {
                $winner = $profile->value;
                $maximum = $score;
                $best = $facts;
                $points = $contributions;
            }
        }
        return new Interpretation(
            $name,
            $families,
            $links,
            $order,
            $convention,
            array_sum($points),
            array_keys($points),
            $points,
            array_values($best),
            $candidate->edges,
            $winner,
            $scores,
        );
    }
}
