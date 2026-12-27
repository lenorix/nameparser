<?php

namespace Iliaal\NameParser\Language;

use Iliaal\NameParser\ConnectorsInterface;
use Iliaal\NameParser\LanguageInterface;

class German implements LanguageInterface, ConnectorsInterface
{
    public const array CONNECTORS = [
        'und' => 'und',
    ];

    public const array SUFFIXES = [
        '1' => '1.',
        '2' => '2.',
        '3' => '3.',
        '4' => '4.',
        '5' => '5.',
        'i' => 'I',
        'ii' => 'II',
        'iii' => 'III',
        'iv' => 'IV',
        'v' => 'V',
        // Doctorates written after the name ("Max Mustermann, Dr. rer. nat.").
        'drmed' => 'Dr. med.',
        'drmeddent' => 'Dr. med. dent.',
        'drrernat' => 'Dr. rer. nat.',
        'drrerpol' => 'Dr. rer. pol.',
        'drjur' => 'Dr. jur.',
        'drphil' => 'Dr. phil.',
    ];

    public const array SALUTATIONS = [
        'herr' => 'Herr',
        'hr' => 'Herr',
        'frau' => 'Frau',
        'fr' => 'Frau',
        // Doctorates and professorships of several words ("Dr. med. Hans Müller").
        'dr med' => 'Dr. med.',
        'dr med dent' => 'Dr. med. dent.',
        'dr rer nat' => 'Dr. rer. nat.',
        'dr rer pol' => 'Dr. rer. pol.',
        'dr jur' => 'Dr. jur.',
        'dr phil' => 'Dr. phil.',
        'dr ing' => 'Dr. Ing.',
        'prof dr med' => 'Prof. Dr. med.',
        'prof dr rer nat' => 'Prof. Dr. rer. nat.',
    ];

    public const array LASTNAME_PREFIXES = [
        'der' => 'der',
        'vom' => 'vom',
        'von' => 'von',
        'zu' => 'zu',
        'zum' => 'zum',
        'zur' => 'zur',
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
