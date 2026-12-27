<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Language\Spanish;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Behaviour that was correct but that no test would have caught breaking:
 * a clear calibration margin, unspaced names with a title or credential, a
 * single word with surname-first parsing, German credentials and titles, and
 * salutations of several words.
 */
class BehaviourGapsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function clearMargins(): iterable
    {
        yield 'comma form' => ['López, Ana María', 'v4/family-block/explicit/clear/comma'];
        yield 'prefixed surname' => ['Ana Ben Carter', 'v4/final-family/inferred/clear/prefixed'];
        yield 'script change' => ['Ana 李', 'v4/final-family/inferred/clear/script-change'];
    }

    #[DataProvider('clearMargins')]
    public function testACalibrationKeyReportsAClearMargin(string $input, string $key): void
    {
        $analysis = Parser::multilingual()->analyze($input);

        $this->assertGreaterThan(2, $analysis->scoreGap);
        $this->assertSame($key, $analysis->calibrationKey());
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function unspacedNames(): iterable
    {
        yield 'title' => ['Dr. 山田太郎', 'Dr.', '太郎', '山田', ''];
        yield 'credential' => ['李明华 Jr.', '', '明华', '李', 'Jr'];
        yield 'title and credential' => ['Prof. 王小明 MD', 'Prof.', '小明', '王', 'MD'];
    }

    #[DataProvider('unspacedNames')]
    public function testAnUnspacedNameKeepsItsTitleAndCredential(string $input, string $salutation, string $first, string $last, string $suffix): void
    {
        $name = Parser::multilingual()->parse($input);

        $this->assertSame([$salutation, $first, $last, $suffix], [$name->getSalutation(), $name->getFirstname(), $name->getLastname(), $name->getSuffix()], $input);
    }

    public function testSurnameFirstParsingOfASingleWordReportsAnIncompleteReading(): void
    {
        $analysis = (new Parser())->setSurnameFirst(true)->analyze('López');

        $this->assertSame('v4/partial/incomplete/only/single', $analysis->calibrationKey());
        $this->assertSame('López', $analysis->best->name->getFirstname());
        $this->assertSame('', $analysis->best->name->getLastname());
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function germanNames(): iterable
    {
        yield 'academic title' => ['Prof. Dr. Hans Müller', 'Prof. Dr.', 'Hans', 'Müller', ''];
        yield 'title before a first name' => ['Frau Dr. Anna Schmidt', 'Frau Dr.', 'Anna', 'Schmidt', ''];
        yield 'dotted credential' => ['Anna Schmidt M.Sc.', '', 'Anna', 'Schmidt', 'MSc'];
        yield 'engineer credential' => ['Hans Müller Dipl.-Ing.', '', 'Hans', 'Dipl.-Ing.', ''];
    }

    #[DataProvider('germanNames')]
    public function testGermanTitlesAndCredentials(string $input, string $salutation, string $first, string $last, string $suffix): void
    {
        $name = (new Parser([new English(), new German()]))->parse($input);

        $this->assertSame([$salutation, $first, $last, $suffix], [$name->getSalutation(), $name->getFirstname(), $name->getLastname(), $name->getSuffix()], $input);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function multiWordSalutations(): iterable
    {
        yield 'German' => ['Frau Professor Anna Schmidt', 'Frau Prof.', 'Anna', 'Schmidt'];
        yield 'Italian' => ['Signor Dottore Mario Rossi', 'Signor Dottore', 'Mario', 'Rossi'];
        yield 'Spanish' => ['Señor Don Juan García', 'Señor Don', 'Juan', 'García'];
    }

    #[DataProvider('multiWordSalutations')]
    public function testSalutationsOfSeveralWordsStayTogether(string $input, string $salutation, string $first, string $last): void
    {
        $name = Parser::multilingual()->parse($input);

        $this->assertSame([$salutation, $first, $last], [$name->getSalutation(), $name->getFirstname(), $name->getLastname()], $input);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function spanishNames(): iterable
    {
        yield 'surname phrase after a foreign given name' => ['Xiaoyu Díaz de la Guardia', 'Xiaoyu', '', 'Díaz de la Guardia'];
        yield 'two given names, one surname' => ['María José Gómez', 'María José', '', 'Gómez'];
        yield 'given names reversed' => ['José María Gil-Robles', 'José María', '', 'Gil-Robles'];
        yield 'María López is a given name and a surname' => ['María López', 'María', '', 'López'];
        yield 'inverted María López' => ['López, María', 'María', '', 'López'];
        yield 'María García' => ['María García', 'María', '', 'García'];
        yield 'María is a given name, not a surname' => ['Ana María López', 'Ana María', '', 'López'];
        yield 'Lucía is a given name, not a surname' => ['Ana Lucía De la Riva', 'Ana Lucía', '', 'De la Riva'];
        yield 'García is a surname' => ['Ana García Pérez', 'Ana', '', 'García Pérez'];
        yield 'García before a particle phrase' => ['Juan García de la Cruz', 'Juan', '', 'García de la Cruz'];
        yield 'Díaz is a surname between a given name and another surname' => ['Elena Díaz Brown', 'Elena', '', 'Díaz Brown'];
        yield 'Muñoz is a surname between a given name and another surname' => ['Lucía Muñoz Brown', 'Lucía', '', 'Muñoz Brown'];
        yield 'Cárdenas is a surname between a given name and another surname' => ['Elena Cárdenas Brown', 'Elena', '', 'Cárdenas Brown'];
        yield 'Lucas is a given name' => ['Pedro Lucas Brown', 'Pedro Lucas', '', 'Brown'];
        yield 'Matías is a given name' => ['Ana Matías Brown', 'Ana Matías', '', 'Brown'];
        yield 'Beatriz is a given name' => ['Ana Beatriz Brown', 'Ana Beatriz', '', 'Brown'];
        yield 'Aziz is a given name' => ['Abdul Aziz Khan', 'Abdul Aziz', '', 'Khan'];
        yield 'Reyes before del Río' => ['Sofía Reyes Del Río', 'Sofía', '', 'Reyes Del Río'];
        yield 'Reyes before lowercase del Río' => ['Ana Reyes del Río', 'Ana', '', 'Reyes del Río'];
        yield 'Pedro is a given name before Del Monte' => ['Luís Pedro Del Monte', 'Luís Pedro', '', 'Del Monte'];
        yield 'Martín is a given name before del Río' => ['Juan Martín del Río', 'Juan Martín', '', 'del Río'];
        yield 'García before a short particle surname' => ['Ana García de Vila', 'Ana', '', 'García de Vila'];
        yield 'Mejía before a short particle surname' => ['Ana Mejía de Vila', 'Ana', '', 'Mejía de Vila'];
        yield 'Pérez before a short particle surname' => ['Ana Pérez de Vila', 'Ana', '', 'Pérez de Vila'];
        yield 'compound given name before one surname' => ['María José Gómez', 'María José', '', 'Gómez'];
        yield 'José with a particle phrase and no other surname' => ['José de la Cruz', 'José', '', 'de la Cruz'];
        yield 'Jose without the accent' => ['Jose de la Cruz', 'Jose', '', 'de la Cruz'];
        yield 'de Jesús closes a religious given name' => ['José de Jesús', 'José de Jesús', '', ''];
        yield 'religious given name with Teresa' => ['María Teresa de Jesús', 'María Teresa de Jesús', '', ''];
        yield 'de Jesús is no surname before another one' => ['José de Jesús de Sousa', 'José de Jesús', '', 'de Sousa'];
        yield 'María phrase stays one given name' => ['María de la Luz', 'María de la Luz', '', ''];
        yield 'José phrase before two surnames' => ['José de la Cruz Gonzalez Martín', 'José de la Cruz', '', 'Gonzalez Martín'];
        yield 'José de Jesús before two surnames' => ['José de Jesús Gonzalez Martín', 'José de Jesús', '', 'Gonzalez Martín'];
        yield 'two particle groups after José' => ['José de la Cruz de Sousa', 'José', '', 'de la Cruz de Sousa'];
        yield 'two particle groups after Jose' => ['Jose de la Cruz de Sousa', 'Jose', '', 'de la Cruz de Sousa'];
    }

    #[DataProvider('spanishNames')]
    public function testSpanishNamesKeepGivenNamesAndSurnamesApart(string $input, string $first, string $middle, string $last): void
    {
        foreach ([Parser::multilingual(), new Parser([new Spanish()])] as $parser) {
            $reading = $parser->analyze($input)->best;
            $surnames = implode(' ', $reading->surnames);

            $this->assertSame($first, $reading->name->getFirstname(), $input);
            $this->assertSame(mb_strtolower($last), mb_strtolower($reading->name->getLastname() ?: $surnames), $input);
        }
    }

    /**
     * The accent must not decide the reading for the surnames and given
     * names that the rules know: García, Mejía, María, Lucía and José.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function accentPairs(): iterable
    {
        yield 'García before a particle phrase' => ['Juan García de la Cruz', 'Juan Garcia de la Cruz'];
        yield 'García and Pérez' => ['Ana García Pérez', 'Ana Garcia Perez'];
        yield 'Mejía and Pérez' => ['Luis Mejía Pérez', 'Luis Mejia Perez'];
        yield 'María López' => ['María López', 'Maria Lopez'];
        yield 'María and López' => ['Ana María López', 'Ana Maria Lopez'];
        yield 'María José' => ['María José Gómez', 'Maria Jose Gomez'];
        yield 'José María' => ['José María Gil-Robles', 'Jose Maria Gil-Robles'];
    }

    #[DataProvider('accentPairs')]
    public function testRemovingAccentsDoesNotChangeTheReading(string $accented, string $plain): void
    {
        $strip = static fn(string $text): string => strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
        foreach ([Parser::multilingual(), new Parser([new Spanish()])] as $parser) {
            $a = $parser->analyze($accented)->best;
            $b = $parser->analyze($plain)->best;

            $this->assertSame(
                [$strip($a->name->getFirstname()), $strip($a->name->getLastname()), array_map($strip, $a->surnames)],
                [$strip($b->name->getFirstname()), $strip($b->name->getLastname()), array_map($strip, $b->surnames)],
                $accented,
            );
        }
    }

    /**
     * A name that gives only a lineage has no family name. The multilingual
     * parser keeps the lineage in getPatronymic() and leaves the surname empty;
     * the default parser keeps upstream's reading with "Khaldun" as the surname.
     */
    public function testALineageWithoutAFamilyNameIsAPatronymic(): void
    {
        $multilingual = Parser::multilingual()->parse('Ed Ibn Khaldun');
        $default = (new Parser())->parse('Ed Ibn Khaldun');

        $this->assertSame(['Ed', 'Ibn Khaldun', ''], [$multilingual->getFirstname(), $multilingual->getPatronymic(), $multilingual->getLastname()]);
        $this->assertSame(['Ed', 'Ibn', 'Khaldun'], [$default->getFirstname(), $default->getMiddlename(), $default->getLastname()]);
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function surnameSplits(): iterable
    {
        yield 'García and a bare particle surname' => ['Ana García de Vila', 'Ana', ['García', 'de Vila']];
        yield 'Reyes and a particle surname' => ['Sofía Reyes Del Río', 'Sofía', ['Reyes', 'Del Río']];
        yield 'Cárdenas and a foreign surname' => ['Elena Cárdenas Brown', 'Elena', ['Cárdenas', 'Brown']];
        yield 'Díaz and a foreign surname' => ['Elena Díaz Brown', 'Elena', ['Díaz', 'Brown']];
        yield 'a -z surname carries its preposition' => ['Ana Pérez de Vila', 'Ana', ['Pérez de Vila']];
        yield 'an article phrase is part of the surname' => ['Ana García de la Cruz', 'Ana', ['García de la Cruz']];
        yield 'a long article phrase is part of the surname' => ['Xiaoyu Díaz de la Guardia', 'Xiaoyu', ['Díaz de la Guardia']];
    }

    /**
     * @param list<string> $surnames
     */
    #[DataProvider('surnameSplits')]
    public function testTheSurnamesAreSplitWhereTheNameSplits(string $input, string $first, array $surnames): void
    {
        $best = Parser::multilingual()->analyze($input)->best;

        $this->assertSame([$first, $surnames], [$best->name->getFirstname(), $best->surnames], $input);
    }
}
