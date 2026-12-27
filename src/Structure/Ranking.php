<?php

namespace Iliaal\NameParser\Structure;

use Iliaal\NameParser\Interpretation;
use Iliaal\NameParser\Name;

/**
 * Applies structural ranking to one mapped name, using the parser state at
 * the moment of the call. Build a new instance per call so no setting can
 * go stale.
 *
 * @internal
 */
final readonly class Ranking
{
    /**
     * Cues that send an input through structural ranking: a conjunction
     * word, three capitals, any non-ASCII character, a filiation marker or
     * a Slavic patronymic ending.
     */
    private const string TRIGGER = '/(?: [yeiY] |[A-Z]{3}|[^\x00-\x7F]|(?i: (?:ibn|bin|bint|binti|und) |(?:ovich|evich|ovna|evna)\b))/';

    /**
     * @param \Closure(): array<array-key, string> $prefixes Evaluated only when needed.
     */
    public function __construct(
        private Mode $mode,
        private bool $surnameFirst,
        private bool $customMappers,
        private \Closure $prefixes,
    ) {}

    /**
     * @return non-empty-list<Interpretation>
     */
    public function rank(Name $base, ScoringWeights $weights = new ScoringWeights()): array
    {
        return $this->rankIn($this->mode->forAnalysis(), $base, $weights);
    }

    /**
     * @return non-empty-list<Interpretation>
     */
    private function rankIn(Mode $mode, Name $base, ScoringWeights $weights): array
    {
        return Analyzer::rank(
            $base,
            $mode,
            $this->surnameFirst,
            $this->customMappers,
            $weights,
            ($this->prefixes)(),
        );
    }

    /**
     * The first-ranked name, or the mapper result when ranking does not
     * apply: custom mappers, an explicit surname-first order, an oversized
     * input, or plain input with no structural cue.
     */
    public function preferred(Name $base): Name
    {
        if ($this->customMappers || $this->surnameFirst || strlen($base->getSource() ?? '') > 1024) {
            return $base;
        }

        if (!$this->needed($base)) {
            return $base;
        }

        return $this->rankIn($this->mode, $base, new ScoringWeights())[0]->name;
    }

    /**
     * Plain ASCII input with no particle, conjunction, patronymic marker or
     * Iberian dictionary keeps the mapper result. Anything else is ranked.
     */
    private function needed(Name $base): bool
    {
        if ($this->mode->spanish || $this->mode->portuguese) {
            return true;
        }

        $source = $base->getSource() ?? '';
        // A dictionary particle and its head can be one surname.
        if (substr_count($source, ' ') === 1
            && Analyzer::isolatedPrefix($base, ($this->prefixes)(), $this->mode->upstream) !== null) {
            return true;
        }

        return preg_match(self::TRIGGER, $source) === 1;
    }
}
