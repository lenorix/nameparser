<?php

namespace Tests\Iliaal\NameParser\Fixtures;

use Tests\Iliaal\NameParser\NamePatterns;

/**
 * Paired examples with the same surface structure and different field labels.
 * Cross the same endings with both readings. Keep separate populations even
 * when the complete strings coincide (e.g. Juan Martín Sanz).
 */
final class NameContrasts
{
    /**
     * @return array<string, list<array{string, string, string, string, list<string>}>>
     */
    public static function groups(): array
    {
        $groups = [];
        $add = static function (string $group, string $given, string ...$surnames) use (&$groups): void {
            $family = implode(' ', $surnames);
            $groups[$group][] = [trim("$given $family"), $given, '', $family, array_values($surnames)];
        };

        $names = NamePatterns::lists();
        $given = [
            'Lucía', 'María', 'Sofía', 'Alicia', 'Andrea', 'Nuria', 'Victoria', 'Claudia',
            'Ana', 'Daniela', 'Rodrigo', 'Juan', 'José', 'Pablo', 'Camille', 'Leon',
        ];
        $endings = [
            'Sanz', 'López', 'García', 'Santos', 'Martín', 'Muñoz', 'Vidal', 'Brown',
            'Schmidt', 'Rossi', 'Petit', 'Martínez-Bordiú', 'McDonald', 'O’Neill',
        ];
        // Include given heads with endings that could suggest a surname.
        $compounds = ['José Agustín', 'Juan Benjamín', 'Luis Martín', 'Ana Beatriz', 'Mary Frances', 'John James'];
        foreach ($names['firstnames'] as $name) {
            if (preg_match('/^\p{Latin}+ \p{Latin}+$/u', $name)) {
                $compounds[] = $name;
            }
        }
        foreach ($endings as $last) {
            foreach ($compounds as $compound) {
                $add('compound given + surname', $compound, $last);
            }
            foreach ($given as $first) {
                foreach (['Martín', 'Castro', 'Santos', 'García', 'Pérez', 'Sanz', 'López', 'Brown', 'Rossi'] as $middle) {
                    $add('given + two surnames', $first, $middle, $last);
                }
            }
        }

        // A preposition can open a surname or belong to an isolated given name.
        $phrases = [
            ...$names['firstnames'],
            'María del Valle', 'María de la Cruz', 'María Del Castillo', 'María del Monte',
            'Lucía del Carmen', 'Sofía del Carmen', 'Ana del Carmen', 'Rosa del Carmen',
            'Ana del Pilar', 'Juan de la Cruz', 'Luz del Alba', 'Luz del Carmen',
        ];
        foreach ($phrases as $phrase) {
            if (preg_match('/ (?:del|de l[ao]s?) /iu', $phrase)) {
                $add('given phrase alone', $phrase);
                foreach (['Martín', 'Sanz', 'Castro'] as $last) {
                    $add('given phrase + surname', $phrase, $last);
                }
            }
        }
        foreach (['Del Castillo', 'Del Río', 'del Valle', 'del Monte', 'de la Cruz', 'De la Torre', 'de los Santos'] as $family) {
            foreach ($given as $first) {
                $add('given + article surname', $first, $family);
                $add('given + article surname + surname', $first, $family, 'Pérez');
            }
        }

        // A second prefix need not make the preceding given name shorter.
        foreach ([
            ['José Alberto', 'de la Torre', 'dos Santos'],
            ['Ana María', 'de la Cruz', 'del Río'],
            ['José Antonio', 'de la Torre', 'del Río'],
            ['José Augusto', 'De la Calle', 'Al-Nahyan'],
            ['José Alberto', 'De La Croix', 'D’Amico'],
            ['Qiang', 'Espinosa de los Monteros', 'Del Álamo'],
            ['Saburō', 'Espinosa de los Monteros', 'De las Cuevas'],
            ['Marta', 'Pereira da Silva', 'von Neumann'],
            ['Ibrāhīm', 'Lasso de la Vega', 'dos Santos'],
            ['Si-woo', 'Espírito Santo', 'dos Santos'],
        ] as [$first, $left, $right]) {
            $add('internal or initial preposition', $first, $left, $right);
        }

        foreach (['Lucía', 'Sofía', 'Andrea'] as $first) {
            foreach (['del Río-Gómez', 'de la Torre-Sanz', 'Del Castillo-Pérez'] as $family) {
                $add('article with hyphenated surname', $first, $family);
                $add('article with hyphenated surname + surname', $first, $family, 'Muñoz');
            }
        }
        foreach (['María del Carmen', 'Lucía del Carmen', 'María de los Ángeles', 'María del Mar'] as $first) {
            $add('given phrase + marked surname', $first, 'Pérez');
            $add('given phrase + marked surname', $first, 'Martín-López');
        }
        foreach (['Jean Nicolas', 'Juan Nicolas', 'Ana Sofía', 'Luis María', 'Rosa María', 'John Paul'] as $first) {
            $add('compound given + surname', $first, 'Taylor-Jones');
        }
        foreach (['O’Connell', 'McKenzie', 'FitzRoy'] as $left) {
            $add('given + two surnames', 'Julia', $left, 'Bauer');
            $add('given + two surnames', 'Pierre', $left, 'Simões');
        }

        // A change of script can mark the start of the family block without
        // telling us whether the romanized syllables form one surname or two.
        foreach (['雨婷', '지훈', 'अंजलि', 'יונתן', 'امیر', 'Ирина'] as $first) {
            foreach ([['Li', 'Wang'], ['Zhang', 'Wu'], ['Sun', 'Li'], ['Hu', 'Qin']] as [$left, $right]) {
                $add('two romanized surnames', $first, $left, $right);
            }
            foreach (['Ou Yang', 'Si Ma', 'Shang Guan', 'Huang Fu'] as $family) {
                $add('romanized compound surname', $first, $family);
            }
        }

        return $groups;
    }
}
