<?php

namespace Iliaal\NameParser;

/**
 * The surname convention a reading assumes.
 */
enum NameConvention: string
{
    /**
     * Field assignments come straight from the token mappers.
     */
    case Unassessed = 'unassessed';
    /**
     * One side of the name may be missing.
     */
    case Partial = 'partial';
    /**
     * Fields follow the order of the input without structural grouping.
     */
    case Positional = 'positional';
    case LinkedSurnames = 'linked-surnames';
    case FamilyBlock = 'family-block';
    case MultipleSurnames = 'multiple-surnames';
    case CompoundSurname = 'compound-surname';
    case FinalFamily = 'final-family';
    case LeadingFamily = 'leading-family';
    case Lineage = 'lineage';
    case Patronymic = 'patronymic';
    /**
     * Han or Hangul text without a delimiter.
     */
    case Unspaced = 'unspaced';

    /**
     * The reading separates a patronymic or filiation block.
     */
    public function isDescent(): bool
    {
        return $this === self::Lineage || $this === self::Patronymic;
    }

    /**
     * A natural-order reading that splits the family block into surnames.
     */
    public function isNaturalFamily(): bool
    {
        return $this === self::MultipleSurnames || $this === self::CompoundSurname || $this === self::FinalFamily;
    }
}
