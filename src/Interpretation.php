<?php

namespace Iliaal\NameParser;

/**
 * One structural hypothesis. Scores only rank readings of the same input.
 * The flat Name retains all decorations, initials and source provenance.
 */
final readonly class Interpretation
{
    /**
     * @param list<string> $surnames
     * @param list<string> $connectors
     * @param array<string, int> $contributions Signed points by reason.
     * @param list<Structure\Evidence> $evidence
     * @param list<Structure\Boundary> $boundaries
     * @param array<string,int> $profileScores
     * @param list<string> $reasons
     */
    public function __construct(
        public Name $name,
        public array $surnames,
        public array $connectors,
        public ReadingOrder $order,
        public NameConvention $convention,
        public int $score,
        public array $reasons,
        public array $contributions = [],
        public array $evidence = [],
        public array $boundaries = [],
        public ?string $profile = null,
        public array $profileScores = [],
    ) {}

    /**
     * @return array<string, int> Signed differences by evidence identifier.
     */
    public function difference(self $other): array
    {
        $delta = [];
        foreach ($this->evidence as $fact) {
            $delta[$fact->name] = $this->contributions[$fact->value];
        }
        foreach ($other->evidence as $fact) {
            $delta[$fact->name] = ($delta[$fact->name] ?? 0) - $other->contributions[$fact->value];
        }
        return array_filter($delta);
    }
}
