<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\French;
use Iliaal\NameParser\LanguageInterface;

class FrenchParserTest extends LanguageParserTestCase
{
    #[\Override]
    protected function language(): LanguageInterface
    {
        return new French();
    }

    #[\Override]
    public static function names(): array
    {
        return [
            'Jean-Pierre Dupont' => ['Jean-Pierre Dupont', '', 'Jean-Pierre', '', 'Dupont', ''],
            'M. François Moreau' => ['M. François Moreau', 'M.', 'François', '', 'Moreau', ''],
            'Mme Élodie de la Tour' => ['Mme Élodie de la Tour', 'Mme', 'Élodie', '', 'de la Tour', ''],
            'Mlle Chloé Martin' => ['Mlle Chloé Martin', 'Mlle', 'Chloé', '', 'Martin', ''],
            'Maître André du Pré' => ['Maître André du Pré', 'Maître', 'André', '', 'du Pré', ''],
            'Me Alice Bernard' => ['Me Alice Bernard', 'Me', 'Alice', '', 'Bernard', ''],
            'Dre Léa Deschamps' => ['Dre Léa Deschamps', 'Dre', 'Léa', '', 'Deschamps', ''],
            'Professeure Agnès Henry' => ['Professeure Agnès Henry', 'Professeure', 'Agnès', '', 'Henry', ''],
            'Pre Louise Robert' => ['Pre Louise Robert', 'Pre', 'Louise', '', 'Robert', ''],
            'MONSIEUR ÉRIC DU PONT' => ['MONSIEUR ÉRIC DU PONT', 'Monsieur', 'Éric', '', 'du Pont', ''],
            'de la Fontaine, Jean' => ['de la Fontaine, Jean', '', 'Jean', '', 'de la Fontaine', ''],
            'Durand, Marie Claire' => ['Durand, Marie Claire', '', 'Marie', 'Claire', 'Durand', ''],
            'Claude Martin Père' => ['Claude Martin Père', '', 'Claude', '', 'Martin', 'Père'],
            'Jean Martin Fils' => ['Jean Martin Fils', '', 'Jean', '', 'Martin', 'Fils'],
            'Dr Anne-Marie Petit' => ['Dr Anne-Marie Petit', 'Dr', 'Anne-Marie', '', 'Petit', ''],
        ];
    }
}
