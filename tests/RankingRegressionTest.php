<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\Spanish;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RankingRegressionTest extends TestCase
{
    public function testNicknameConnectorsStaySeparateFromSurnameConnectors(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Iván (Juan y Pedro) Espinosa de los Monteros y de Simón', 'Iván', 'Juan Y Pedro', ['Espinosa de los Monteros', 'de Simón'], ['y']],
            ['María del Mar (Luz y Sol) García López', 'María del Mar', 'Luz Y Sol', ['García', 'López'], []],
            ['Mario (Sale e Pepe) Rossi', 'Mario', 'Sale E Pepe', ['Rossi'], []],
            ['Marta (Sol e Lua) dos Santos', 'Marta', 'Sol E Lua', ['dos Santos'], []],
            ['Jean (Pierre et Paul) Dupont', 'Jean', 'Pierre Et Paul', ['Dupont'], []],
        ] as [$text, $given, $nickname, $surnames, $links]) {
            foreach (['', ', Ph. D.'] as $suffix) {
                $input = $text . $suffix;
                $best = $parser->analyze($input)->best;
                $name = $best->name;
                self::assertSame(
                    [$given, $nickname, $surnames, $links, $suffix === '' ? '' : 'PhD'],
                    [$name->getFirstname(), $name->getNickname(), $best->surnames, $best->connectors, $name->getSuffix()],
                    $input,
                );
                self::assertSame($name->getAll(), $parser->parse($input)->getAll(), $input);
            }
        }
    }

    public function testTitleAndInitialRemainOutsideTheFamilyBlock(): void
    {
        $parser = Parser::multilingual();
        $titled = $parser->analyze('Sr. (Dr. Carlos) de Barros')->best;
        self::assertSame(['Sr.', 'Dr. Carlos', '', ['de Barros']], [
            $titled->name->getSalutation(), $titled->name->getNickname(), $titled->name->getFirstname(), $titled->surnames,
        ]);
        $initial = $parser->analyze('Dr. Juan Y. García López')->best;
        self::assertSame(['Dr.', 'Juan', 'Y.', ['García', 'López'], []], [
            $initial->name->getSalutation(), $initial->name->getFirstname(), $initial->name->getInitials(), $initial->surnames, $initial->connectors,
        ]);
    }

    /**
     * Structural counterexamples from Eris and labelled public records.
     * Each row checks the winning reading including the family boundaries.
     *
     * @return iterable<string, array{string, string, list<string>, list<string>}>
     */
    public static function readings(): iterable
    {
        foreach ([
            // Explicit field boundaries distinguish these from an
            // unmarked compound or an unspaced name with competing cuts.
            ['Si Ma,', '', ['Si Ma']],
            ['田中, 強', '強', ['田中']],
            ['선우, 솔', '솔', ['선우']],
            [', João Paulo', 'João Paulo', []],

            // Congreso de los Diputados and Cámara de Chile.
            ['María del Carmen Quintanilla Barba', 'María del Carmen', ['Quintanilla', 'Barba']],
            ['Gastón von Mühlenbrock Zamora', 'Gastón', ['von Mühlenbrock', 'Zamora']],
            ['Lily Pérez San Martín', 'Lily', ['Pérez', 'San Martín']],

            // A particle can belong to the given name or to the first surname.
            ['María del Mar Hernández', 'María del Mar', ['Hernández']],
            ['Juan de la Cruz Pérez', 'Juan', ['de la Cruz', 'Pérez']],
            ['Maria da Luz Ponce de León', 'Maria da Luz', ['Ponce de León']],
            ['María del Rosario Hurtado de Mendoza González de la Peña', 'María del Rosario', ['Hurtado de Mendoza', 'González de la Peña']],

            ['XiaoYu Ou Yang', 'XiaoYu', ['Ou Yang']],
            ['Xiaoyu Díaz de la Guardia', 'Xiaoyu', ['Díaz de la Guardia']],
            ["Urša Giscard d'Estaing", 'Urša', ["Giscard d'Estaing"]],
            ['Ren García de Paredes', 'Ren', ['García de Paredes']],
            ['Maria do Socorro Joliot-Curie', 'Maria do Socorro', ['Joliot-Curie']],
            ['Betty Lou Ruiz de Alarcón', 'Betty Lou', ['Ruiz de Alarcón']],
            ['Maria de Fátima Del Cerro', 'Maria de Fátima', ['Del Cerro']],
            ['Betty Lou García de la Vega', 'Betty Lou', ['García de la Vega']],
            ['Maria do Socorro Hesketh-Prichard', 'Maria do Socorro', ['Hesketh-Prichard']],
            ["Maria do Socorro O'Leary", 'Maria do Socorro', ["O'Leary"]],
            ['Betty Lou García de Paredes', 'Betty Lou', ['García de Paredes']],
            ['María de las Mercedes McDonald', 'María de las Mercedes', ['McDonald']],
            ['María del Socorro McLeod 白鳥', 'María del Socorro', ['McLeod', '白鳥']],
            ['XiaoYu Ou Yang García de la Cruz', 'XiaoYu', ['Ou Yang', 'García de la Cruz']],
            ['Xiaoyu Díaz de la Guardia Von Goethe', 'Xiaoyu', ['Díaz de la Guardia', 'Von Goethe']],
            ['Sánchez de la Cuesta', '', ['Sánchez de la Cuesta']],
            ["Maria da Paz O'Reilly", 'Maria da Paz', ["O'Reilly"]],
            ['Andraž Shang Guan 长孙', 'Andraž', ['Shang Guan', '长孙']],
            ['Andraž Shang Guan y 长孙', 'Andraž', ['Shang Guan', '长孙'], ['y']],

            // A given phrase followed by different orthographic family markers.
            ['Maria da Luz FitzRoy', 'Maria da Luz', ['FitzRoy']],
            ['Maria do Socorro Hwang-bo', 'Maria do Socorro', ['Hwang-bo']],
            ["Maria da Graça D'Andrea", 'Maria da Graça', ["D'Andrea"]],
            ['María de los Dolores Novak', 'María de los Dolores', ['Novak']],

            // A leading surname particle can follow a compound given name.
            ['Juan Sebastián de Gaulle', 'Juan Sebastián', ['de Gaulle']],
            ['Maria de Lurdes Van der Meer', 'Maria de Lurdes', ['Van der Meer']],
            ['José de la Cruz de Sousa', 'José', ['de la Cruz', 'de Sousa']],
            ['José de Jesús de Sousa', 'José de Jesús', ['de Sousa']],

            // Competing family boundaries, with and without script changes.
            ['José María Gil-Robles', 'José María', ['Gil-Robles']],
            ['Jean-Éric Ibn Khaldun', 'Jean-Éric', ['Ibn Khaldun']],
            ['Xin-Yi O’Brien خدابخش', 'Xin-Yi', ['O’Brien', 'خدابخش']],
            ['משה میر حسینی Bar On', 'משה', ['میر حسینی', 'Bar On']],

            // A comma, joined given form, script change or family prefix
            // independently marks the start of a pair of surnames.
            ['Pérez de Ayala Le Blanc, Luis María', 'Luis María', ['Pérez de Ayala', 'Le Blanc']],
            ['Paul-Émile Pereira da Silva 松本', 'Paul-Émile', ['Pereira da Silva', '松本']],
            ['静 Khoda Bakhsh Álvarez de Sotomayor', '静', ['Khoda Bakhsh', 'Álvarez de Sotomayor']],
            ['Günther Des Moulins Rodríguez de Castro', 'Günther', ['Des Moulins', 'Rodríguez de Castro']],
            ['Sung-min Jones-Smith von Neumann', 'Sung-min', ['Jones-Smith', 'von Neumann']],
            ['Paul-Émile Pérez-Llorca Al Hashimi', 'Paul-Émile', ['Pérez-Llorca', 'Al Hashimi']],

            // The preposition can start the first surname or modify its head.
            ["Ángel Gabriel de Sousa y O'Connell", 'Ángel Gabriel', ['de Sousa', "O'Connell"], ['y']],
            ['Ha-jun Espinosa de los Monteros y De la O', 'Ha-jun', ['Espinosa de los Monteros', 'De la O'], ['y']],
            ['Qiang Espinosa de los Monteros Del Álamo', 'Qiang', ['Espinosa de los Monteros', 'Del Álamo']],
            ['José Alberto de la Torre dos Santos', 'José Alberto', ['de la Torre', 'dos Santos']],
            ['Paul-Émile Pereira da Silva y 松本', 'Paul-Émile', ['Pereira da Silva', '松本'], ['y']],
            ['Marta Pereira da Silva von Neumann', 'Marta', ['Pereira da Silva', 'von Neumann']],

            // Adjectives can close a surname before a separate prefix.
            ['Si-woo Espírito Santo dos Santos', 'Si-woo', ['Espírito Santo', 'dos Santos']],
            ['Espírito Santo dos Santos, Si-woo', 'Si-woo', ['Espírito Santo', 'dos Santos']],
            ['Espírito Santo, Ana', 'Ana', ['Espírito Santo']],
            ['Ana Santo Domingo', 'Ana', ['Santo Domingo']],
            ['Rosa Santa Cruz', 'Rosa', ['Santa Cruz']],

            // An affix inside a three-word input locates a different boundary
            // from the same affix at the end.
            ["Maša O'Neill Šušteršič", 'Maša', ["O'Neill", 'Šušteršič']],
            ['MeiLing O’Neill Tanaka', 'MeiLing', ['O’Neill', 'Tanaka']],
            ['Ana Sofía O’Neill', 'Ana Sofía', ['O’Neill']],
            ['Lucía García Muñoz', 'Lucía', ['García', 'Muñoz']],
            ['Paula García García', 'Paula', ['García', 'García']],
            ['Clara García-Ortega Cruz', 'Clara', ['García-Ortega', 'Cruz']],
            ['José María Muñoz', 'José María', ['Muñoz']],
            ['Jean Nicolas Petit', 'Jean Nicolas', ['Petit']],
            ['Lucía Del Castillo-Pérez', 'Lucía', ['Del Castillo-Pérez']],
            ['Sofía del Río-Gómez Muñoz', 'Sofía', ['del Río-Gómez', 'Muñoz']],
            ['Lucía del Carmen', 'Lucía del Carmen', []],
            ['Lucía del Carmen Pérez', 'Lucía del Carmen', ['Pérez']],
            ['María Rosa De los Ríos', 'María Rosa', ['De los Ríos']],
            ['José Francisco de La Fontaine', 'José Francisco', ['de La Fontaine']],
            ['João Paulo De los Ángeles', 'João Paulo', ['De los Ángeles']],
            ['María Espinosa de los Monteros', 'María', ['Espinosa de los Monteros']],
            ['José Pereira da Silva', 'José', ['Pereira da Silva']],
            ['Ana García de la Peña', 'Ana', ['García de la Peña']],
            ['Abdul Aziz Del Solar', 'Abdul Aziz', ['Del Solar']],
            ['Abdul Pérez', 'Abdul', ['Pérez']],
            ['Abdel McDonald', 'Abdel', ['McDonald']],
            ['Abd al-Karim', 'Abd al-Karim', []],
            ['عبد الكريم', 'عبد الكريم', []],
            ['عبد الرحمن', 'عبد الرحمن', []],

            // Incomplete inputs with a visible particle or elision.
            ['Abd ar-Rahman', 'Abd ar-Rahman', []],
            ['Del Cid', '', ['Del Cid']],
            ['O’Neill', '', ['O’Neill']],
            ['Díaz de Mera', '', ['Díaz de Mera']],
            ['Ruiz de Alarcón', '', ['Ruiz de Alarcón']],
            ['Pereira da Silva', '', ['Pereira da Silva']],
            ['Beatriz de Toledo', 'Beatriz', ['de Toledo']],
            ['Al-Harbi', '', ['Al-Harbi']],
            ['الهاشمي', '', ['الهاشمي']],
            ['آل صباح', '', ['آل صباح']],
            ['محمدزاده', '', ['محمدزاده']],
            ['کریم‌زاده', '', ['کریم‌زاده']],
            ['محمد زاده', '', ['محمد زاده']],
            ['امیر محمد زاده', 'امیر', ['محمد زاده']],
            ['محمد زاده, امیر', 'امیر', ['محمد زاده']],
            ['Günther Ali Zadeh', 'Günther', ['Ali Zadeh']],
            ['성현 בר יוסף', '성현', ['בר יוסף']],
            ['בר יוסף, 성현', '성현', ['בר יוסף']],
            ['Ben Carter', 'Ben', ['Carter']],
        ] as $case) {
            yield $case[0] => [$case[0], $case[1], $case[2], $case[3] ?? []];
        }
    }

    public function testCaseDoesNotChangeMarkedBoundaries(): void
    {
        $parser = Parser::multilingual();
        $fold = static fn(string $text): string => mb_convert_case($text, MB_CASE_FOLD);
        foreach (self::readings() as [$input, $given, $family, $links]) {
            foreach ([mb_strtoupper($input), mb_strtolower($input), mb_convert_case($input, MB_CASE_TITLE)] as $source) {
                $best = $parser->analyze($source)->best;
                self::assertSame(
                    [$fold($given), '', array_map($fold, $family), $links],
                    [$fold($best->name->getFirstname()), $best->name->getMiddlename(), array_map($fold, $best->surnames), $best->connectors],
                    $source
                );
            }
        }
    }

    public function testCapitalizationCanOnlyBreakAnOrderTie(): void
    {
        $parser = Parser::multilingual();
        $result = $parser->analyze('LEFEBVRE Camille');
        self::assertSame('Camille', $result->best->name->getFirstname());
        self::assertSame(0, $result->scoreGap);
        self::assertTrue($result->ambiguous);
        $givenFirst = $parser->analyze('Camille Lefebvre')->best;
        self::assertSame($givenFirst->score, $result->best->score);
    }

    public function testCaseDoesNotOverrideStructuralEvidence(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['MARTÍN martín', 'martín', ['martín']],
            ['mArtÍn', 'martín', []],
            ['dE bArRoS', '', ['de barros']],
            ['Juan CARLOS garcía lópez', 'juan carlos', ['garcía', 'lópez']],
            ['MARÍA del mar hernández', 'maría del mar', ['hernández']],
            ['iván ESPINOSA de los monteros De simón', 'iván', ['espinosa de los monteros', 'de simón']],
        ] as [$input, $first, $family]) {
            $r = $parser->analyze($input)->best;
            self::assertSame(
                [$first, '', $family],
                [mb_strtolower($r->name->getFirstname()), $r->name->getMiddlename(), array_map(mb_strtolower(...), $r->surnames)],
                $input
            );
        }
    }

    public function testFallbackUsesUnitsAndKeepsBothOccurrences(): void
    {
        foreach ([Parser::multilingual(), new Parser([new Spanish()]), new Parser()] as $parser) {
            foreach ([
                ['Martín', 'Martín', [], ''],
                ['Martín Martín', 'Martín', ['Martín'], ''],
                ['de Barros', '', ['de Barros'], 'de'],
                ['de barros', '', ['de Barros'], 'de'],
                ['DE BARROS', '', ['de Barros'], 'de'],
                ['Martín de Barros', 'Martín', ['de Barros'], 'de'],
            ] as [$input, $first, $family, $prefix]) {
                $analysis = $parser->analyze($input);
                $name = $analysis->best->name;
                self::assertSame(
                    [$first, '', implode(' ', $family), $family, $prefix],
                    [$name->getFirstname(), $name->getMiddlename(), $name->getLastname(), $analysis->best->surnames, $name->getLastnamePrefix()],
                    $input
                );
                self::assertSame($name->toArray(), $parser->parse($input)->toArray(), $input);
                self::assertTrue($analysis->ambiguous, $input);
            }
        }
    }

    public function testExplicitFieldOverridesFallback(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Martín,', '', ['Martín']],
            [', Martín Martín', 'Martín Martín', []],
            [', de Barros', 'de Barros', []],
            ['de Barros, Martín', 'Martín', ['de Barros']],
        ] as [$input, $given, $family]) {
            $best = $parser->analyze($input)->best;
            self::assertSame([$given, '', $family], [$best->name->getFirstname(), $best->name->getMiddlename(), $best->surnames], $input);
        }
    }

    public function testDottedInitialIsNotASalutationConnector(): void
    {
        // Nobel laureates, with the initial inside or before the given block.
        $parser = Parser::multilingual();
        foreach ([
            ['Ada E. Yonath', 'Ada', 'Yonath'],
            ['ada e. yonath', 'Ada', 'Yonath'],
            ['ADA E. YONATH', 'Ada', 'Yonath'],
            ['E. Donnall Thomas', 'Donnall', 'Thomas'],
        ] as [$input, $given, $family]) {
            $best = $parser->analyze($input)->best;
            $name = $best->name;
            self::assertSame(
                [$given, 'E.', '', [$family], []],
                [$name->getFirstname(), $name->getInitials(), $name->getMiddlename(), $best->surnames, $best->connectors],
                $input
            );
            self::assertSame($name->toArray(), $parser->parse($input)->toArray());
        }
    }

    /**
     * @param list<string> $surnames
     * @param list<string> $links
     */
    #[DataProvider('readings')]
    public function testFirstReading(string $input, string $given, array $surnames, array $links): void
    {
        $best = Parser::multilingual()->analyze($input)->best;
        $name = $best->name;
        $family = implode($links === [] ? ' ' : ' ' . $links[0] . ' ', $surnames);
        self::assertSame(
            [$given, '', $family, $surnames, $links],
            [$name->getFirstname(), $name->getMiddlename(), $name->getLastname(), $best->surnames, $best->connectors],
            $input
        );
    }
}
