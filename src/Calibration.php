<?php

namespace Iliaal\NameParser;

/**
 * Observed exact-match rates on independently labelled rows. Only aggregate
 * counts are retained. The caller defines the target and deployment domain.
 */
final class Calibration
{
    /**
     * @var array<string, array{correct: int, total: int}>
     */
    private array $counts = [];

    /**
     * @param array<string, array{correct: int, total: int}> $counts
     */
    public function __construct(array $counts = [])
    {
        // Counts are usually read from a file, so check the shape, not just the docblock.
        /** @var mixed $row */
        foreach ($counts as $key => $row) {
            if (! is_array($row)
                || ! is_int($row['correct'] ?? null)
                || ! is_int($row['total'] ?? null)
                || $row['correct'] < 0
                || $row['correct'] > $row['total']) {
                throw new \InvalidArgumentException('Invalid calibration counts for ' . $key);
            }
        }
        $this->counts = $counts;
    }

    public function observe(NameAnalysis $analysis, bool $correct): void
    {
        $key = $analysis->calibrationKey();
        $this->counts[$key] ??= ['correct' => 0, 'total' => 0];
        ++$this->counts[$key]['total'];
        if ($correct) {
            ++$this->counts[$key]['correct'];
        }
    }

    /**
     * @return array<string, array{correct: int, total: int}>
     */
    public function counts(): array
    {
        return $this->counts;
    }

    /**
     * Empirical probability and 95% Wilson interval for this evidence group.
     *
     * @return array{probability: float, lower: float, upper: float, samples: int}|null
     */
    public function estimate(NameAnalysis $analysis): ?array
    {
        $row = $this->counts[$analysis->calibrationKey()] ?? null;
        if ($row === null || $row['total'] < 30 || $analysis->evidence === EvidenceLevel::Unassessed) {
            return null;
        }

        $n = $row['total'];
        $p = $row['correct'] / $n;
        $z = 1.96;
        $adjustment = $z ** 2 / $n;
        $center = $p + $adjustment / 2;
        $radius = $z * sqrt(($p * (1 - $p) + $adjustment / 4) / $n);

        return [
            'probability' => (float) $p,
            'lower' => max(0.0, ($center - $radius) / (1 + $adjustment)),
            'upper' => min(1.0, ($center + $radius) / (1 + $adjustment)),
            'samples' => $n,
        ];
    }
}
