<?php

namespace Iliaal\NameParser;

/**
 * How firmly the input itself supports the first-ranked reading.
 */
enum EvidenceLevel: string
{
    /**
     * No structural analysis ran. The mapper output is retained.
     */
    case Unassessed = 'unassessed';
    /**
     * A token matches a credential or title but its casing is uninformative.
     */
    case LexicalConflict = 'lexical-conflict';
    /**
     * The input may contain only one side of the name.
     */
    case Incomplete = 'incomplete';
    /**
     * Another division has comparable structural support.
     */
    case Competing = 'competing';
    /**
     * A comma or caller option fixes the order.
     */
    case Explicit = 'explicit';
    /**
     * A conjunction links the surnames.
     */
    case Linked = 'linked';
    /**
     * Structure alone selects the reading.
     */
    case Inferred = 'inferred';

    /**
     * The input does not establish a unique interpretation.
     */
    public function isAmbiguous(): bool
    {
        return $this !== self::Explicit && $this !== self::Linked;
    }

    /**
     * The note added to an ambiguous analysis, or null for the two levels
     * that are not ambiguous.
     */
    public function note(): ?string
    {
        return match ($this) {
            self::Unassessed => 'Structural analysis unavailable. Mapper output retained.',
            self::Incomplete => 'The input may contain only one side of the name.',
            self::Competing => 'Multiple divisions have comparable structural support.',
            self::LexicalConflict, self::Inferred => 'The input does not establish a unique interpretation.',
            self::Explicit, self::Linked => null,
        };
    }
}
