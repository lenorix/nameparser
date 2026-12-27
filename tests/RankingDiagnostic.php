<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\NameAnalysis;

final readonly class RankingDiagnostic
{
    public ?int $rank;
    public ?int $gap;
    public string $failure;
    public string $component;
    public bool $given;
    public bool $family;
    public bool $middle;

    public function __construct(NameAnalysis $analysis, string $given, ?string $middle, string $family)
    {
        $best = $analysis->best;
        $first = $best->name->getFirstname();
        $last = $best->name->getLastname();
        $this->given = $first === $given;
        $this->family = $last === $family;
        $this->middle = $middle === null || $middle === $best->name->getMiddlename();
        $seen = [];
        $rank = $gap = null;
        foreach ([$best, ...$analysis->alternatives] as $reading) {
            $name = $reading->name;
            $values = [$name->getFirstname(), $middle === null ? null : $name->getMiddlename(), $name->getLastname()];
            $seen[serialize($values)] = true;
            if ($values === [$given, $middle, $family]) {
                $rank = count($seen);
                $gap = $best->score - $reading->score;
                break;
            }
        }
        $this->rank = $rank;
        $this->gap = $gap;
        $this->failure = match (true) {
            $rank === 1 => 'hit',
            $rank === null => 'generation',
            $gap === 0 => 'tie',
            default => 'ranking',
        };
        $this->component = match (true) {
            $rank === 1 => 'hit',
            ($first === '') !== ($given === '') || ($last === '') !== ($family === '') => 'completeness',
            $first === $family && $last === $given => 'order',
            !$this->middle || $best->name->getPatronymic() !== '' => 'classification',
            mb_strtolower($first) === mb_strtolower($given) && mb_strtolower($last) === mb_strtolower($family) => 'normalization',
            default => 'segmentation',
        };
    }
}
