<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\NameAnalysis;

final readonly class RankingDiagnostic
{
    public ?int $rank;
    public ?int $gap;
    /**
     * @var array<string, int>|null Winner minus expected, or null if absent.
     */
    public ?array $difference;
    public string $failure;
    public string $component;
    public bool $given;
    public bool $family;
    public bool $middle;

    /**
     * @param list<string>|null $surnames Null leaves the division unspecified, [] requires no surname.
     */
    public function __construct(NameAnalysis $analysis, string $given, ?string $middle, string $family, ?array $surnames = null)
    {
        $best = $analysis->best;
        $first = $best->name->getFirstname();
        $last = $best->name->getLastname();
        $this->given = $first === $given;
        $this->family = $last === $family;
        $this->middle = $middle === null || $middle === $best->name->getMiddlename();
        $rank = $gap = $difference = null;
        // Count the actual suggestions shown to the caller. Two readings can
        // have identical flat fields but different surname boundaries.
        foreach ([$best, ...$analysis->alternatives] as $index => $reading) {
            $name = $reading->name;
            if ($name->getFirstname() === $given && $name->getLastname() === $family
                && ($middle === null || $name->getMiddlename() === $middle)
                && ($surnames === null || $reading->surnames === $surnames)) {
                $rank = $index + 1;
                $gap = $best->score - $reading->score;
                $difference = $index === 0 ? [] : $best->difference($reading);
                break;
            }
        }
        $this->rank = $rank;
        $this->gap = $gap;
        $this->difference = $difference;
        $this->failure = match (true) {
            $rank === 1 => 'hit',
            $rank === null => 'generation',
            $gap === 0 => 'tie',
            default => 'ranking',
        };
        $this->component = match (true) {
            $rank === 1 => 'hit',
            $this->given && $this->middle && $this->family => 'split',
            ($first === '') !== ($given === '') || ($last === '') !== ($family === '') => 'completeness',
            $first === $family && $last === $given => 'order',
            !$this->middle || $best->name->getPatronymic() !== '' => 'classification',
            mb_strtolower($first) === mb_strtolower($given) && mb_strtolower($last) === mb_strtolower($family) => 'normalization',
            default => 'segmentation',
        };
    }
}
