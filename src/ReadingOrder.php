<?php

namespace Iliaal\NameParser;

/**
 * Which name block an interpretation places first.
 */
enum ReadingOrder: string
{
    case GivenFirst = 'given-first';
    case FamilyFirst = 'family-first';
    /**
     * A comma separates the family block from the given block.
     */
    case Comma = 'comma';
    /**
     * The caller declared the family-first order.
     */
    case Specified = 'specified';
    case Undetermined = 'undetermined';

    /**
     * The family block precedes the given block in the input.
     */
    public function familyLeads(): bool
    {
        return match ($this) {
            self::FamilyFirst, self::Comma, self::Specified => true,
            self::GivenFirst, self::Undetermined => false,
        };
    }
}
