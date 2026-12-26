<?php

namespace Iliaal\NameParser\Language;

use Iliaal\NameParser\ConnectorsInterface;
use Iliaal\NameParser\LanguageInterface;

class Italian implements LanguageInterface, ConnectorsInterface
{
    public const array CONNECTORS = [
        'e' => 'e',
    ];

    public const array SUFFIXES = [
        'jr' => 'Jr.',
        'ii' => 'II',
        'iii' => 'III',
        'iv' => 'IV',
        'v' => 'V',
    ];

    public const array SALUTATIONS = [
        'sig' => 'Sig.',
        'sigra' => 'Sig.ra',
        'signa' => 'Sig.na',
        'signor' => 'Signor',
        'signora' => 'Signora',
        'signorina' => 'Signorina',
        'dott' => 'Dott.',
        'dottssa' => 'Dott.ssa',
        'dottore' => 'Dottore',
        'dottoressa' => 'Dottoressa',
        'prof' => 'Prof.',
        'profssa' => 'Prof.ssa',
        'arch' => 'Arch.',
        'rag' => 'Rag.',
        'geom' => 'Geom.',
        'avv' => 'Avv.',
        'ing' => 'Ing.',
    ];

    public const array LASTNAME_PREFIXES = [
        'da' => 'Da',
        'de' => 'De',
        'del' => 'Del',
        'della' => 'Della',
        'delle' => 'Delle',
        'dello' => 'Dello',
        'dei' => 'Dei',
        'degli' => 'Degli',
        'di' => 'Di',
        'la' => 'La',
        'lo' => 'Lo',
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
