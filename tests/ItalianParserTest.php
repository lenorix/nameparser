<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\Italian;
use Iliaal\NameParser\LanguageInterface;

class ItalianParserTest extends LanguageParserTestCase
{
    #[\Override]
    protected function language(): LanguageInterface
    {
        return new Italian();
    }

    #[\Override]
    public static function names(): array
    {
        return [
            'Giulia De Luca' => ['Giulia De Luca', '', 'Giulia', '', 'De Luca', ''],
            'Sig. Marco Di Matteo' => ['Sig. Marco Di Matteo', 'Sig.', 'Marco', '', 'Di Matteo', ''],
            'Sig.ra Sofia Della Valle' => ['Sig.ra Sofia Della Valle', 'Sig.ra', 'Sofia', '', 'Della Valle', ''],
            'Sig.na Anna Lo Monaco' => ['Sig.na Anna Lo Monaco', 'Sig.na', 'Anna', '', 'Lo Monaco', ''],
            'Dott.ssa Silvia Del Piero' => ['Dott.ssa Silvia Del Piero', 'Dott.ssa', 'Silvia', '', 'Del Piero', ''],
            'Prof.ssa Elena Degli Esposti' => ['Prof.ssa Elena Degli Esposti', 'Prof.ssa', 'Elena', '', 'Degli Esposti', ''],
            'Avv. Paolo Rossi' => ['Avv. Paolo Rossi', 'Avv.', 'Paolo', '', 'Rossi', ''],
            'Arch. Chiara Bianchi' => ['Arch. Chiara Bianchi', 'Arch.', 'Chiara', '', 'Bianchi', ''],
            'Rag. Mario Conti' => ['Rag. Mario Conti', 'Rag.', 'Mario', '', 'Conti', ''],
            'Geom. Enzo Ferrari' => ['Geom. Enzo Ferrari', 'Geom.', 'Enzo', '', 'Ferrari', ''],
            'DOTT. NICCOLÒ DI MARCO' => ['DOTT. NICCOLÒ DI MARCO', 'Dott.', 'Niccolò', '', 'Di Marco', ''],
            'De Santis, Maria Teresa' => ['De Santis, Maria Teresa', '', 'Maria', 'Teresa', 'De Santis', ''],
            'Gian Carlo Russo' => ['Gian Carlo Russo', '', 'Gian', 'Carlo', 'Russo', ''],
            'Marco Rossi Jr.' => ['Marco Rossi Jr.', '', 'Marco', '', 'Rossi', 'Jr.'],
            'Luca D\'Angelo' => ['Luca D\'Angelo', '', 'Luca', '', 'D\'Angelo', ''],
        ];
    }
}
