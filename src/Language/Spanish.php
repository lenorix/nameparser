<?php

namespace Iliaal\NameParser\Language;

use Iliaal\NameParser\ConnectorsInterface;
use Iliaal\NameParser\LanguageInterface;

class Spanish implements LanguageInterface, ConnectorsInterface
{
    public const array CONNECTORS = [
        'y' => 'y',
    ];

    public const array SUFFIXES = [
        'hijo' => 'Hijo',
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
        'señor' => 'Señor',
        'señora' => 'Señora',
        'señorita' => 'Señorita',
        'd' => 'D.',
        'don' => 'Don',
        'doña' => 'Doña',
        'dña' => 'Dña.',
        'dr' => 'Dr.',
        'dra' => 'Dra.',
        'doctor' => 'Doctor',
        'doctora' => 'Doctora',
        'lda' => 'Lda.',
        'lcdo' => 'Lcdo.',
        'lcda' => 'Lcda.',
        'lic' => 'Lic.',
        'ing' => 'Ing.',
        'prof' => 'Prof.',
        'profa' => 'Profa.',
    ];

    public const array LASTNAME_PREFIXES = [
        'de' => 'de',
        'del' => 'del',
        'la' => 'la',
        'las' => 'las',
        'los' => 'los',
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
