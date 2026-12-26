<?php

namespace Iliaal\NameParser\Language;

use Iliaal\NameParser\ConnectorsInterface;
use Iliaal\NameParser\LanguageInterface;

class French implements LanguageInterface, ConnectorsInterface
{
    public const array CONNECTORS = [
        'et' => 'et',
    ];

    public const array SUFFIXES = [
        'fils' => 'Fils',
        'père' => 'Père',
        'ii' => 'II',
        'iii' => 'III',
        'iv' => 'IV',
        'v' => 'V',
    ];

    public const array SALUTATIONS = [
        'm' => 'M.',
        'mme' => 'Mme',
        'mlle' => 'Mlle',
        'monsieur' => 'Monsieur',
        'madame' => 'Madame',
        'mademoiselle' => 'Mademoiselle',
        'dr' => 'Dr',
        'dre' => 'Dre',
        'docteur' => 'Docteur',
        'docteure' => 'Docteure',
        'pr' => 'Pr',
        'professeure' => 'Professeure',
        'pre' => 'Pre',
        'professeur' => 'Professeur',
        'me' => 'Me',
        'maître' => 'Maître',
    ];

    public const array LASTNAME_PREFIXES = [
        'de' => 'de',
        'du' => 'du',
        'des' => 'des',
        'la' => 'la',
        'le' => 'le',
        'les' => 'les',
    ];

    /**
     * @return array<int|string, string>
     */
    #[\Override]
    public function getSuffixes(): array
    {
        return self::SUFFIXES;
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function getSalutations(): array
    {
        return self::SALUTATIONS;
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function getLastnamePrefixes(): array
    {
        return self::LASTNAME_PREFIXES;
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function getConnectors(): array
    {
        return self::CONNECTORS;
    }
}
