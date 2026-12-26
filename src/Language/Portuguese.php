<?php

namespace Iliaal\NameParser\Language;

use Iliaal\NameParser\ConnectorsInterface;
use Iliaal\NameParser\LanguageInterface;

class Portuguese implements LanguageInterface, ConnectorsInterface
{
    public const array CONNECTORS = [
        'e' => 'e',
    ];

    public const array SUFFIXES = [
        'filho' => 'Filho',
        'neto' => 'Neto',
        'júnior' => 'Júnior',
        'junior' => 'Junior',
        'jr' => 'Jr.',
        'ii' => 'II',
        'iii' => 'III',
        'iv' => 'IV',
        'v' => 'V',
    ];

    public const array SALUTATIONS = [
        'sr' => 'Sr.',
        'sra' => 'Sra.',
        'srta' => 'Srta.',
        'senhor' => 'Senhor',
        'senhora' => 'Senhora',
        'senhorita' => 'Senhorita',
        'dom' => 'Dom',
        'dona' => 'Dona',
        'dr' => 'Dr.',
        'dra' => 'Dra.',
        'doutor' => 'Doutor',
        'doutora' => 'Doutora',
        'engª' => 'Eng.ª',
        'arq' => 'Arq.',
        'eng' => 'Eng.',
        'prof' => 'Prof.',
        'profa' => 'Profa.',
    ];

    public const array LASTNAME_PREFIXES = [
        'da' => 'da',
        'das' => 'das',
        'de' => 'de',
        'do' => 'do',
        'dos' => 'dos',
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
