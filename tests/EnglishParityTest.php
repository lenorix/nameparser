<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The English and German parsers keep upstream's results for names with no
 * Iberian, Slavic or non-Latin cue. Structural ranking must not turn a
 * two-word "Do Vi" into one surname, nor lose the surname after "bin" or "ibn".
 */
class EnglishParityTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string, string, string}>
     */
    public static function names(): iterable
    {
        foreach ([
            // A credential after the surname is not the surname.
            ['Jane Doe DDS', '', 'Jane', '', 'Doe', 'DDS'],
            ['Jane Doe, DDS', '', 'Jane', '', 'Doe', 'DDS'],
            ['JANE DOE DDS', '', 'Jane', '', 'Doe', 'DDS'],
            ['Dr. Jane Doe DDS', 'Dr.', 'Jane', '', 'Doe', 'DDS'],
            ['Jane Doe DO', '', 'Jane', '', 'Doe', 'DO'],
            ['Jane Doe, DO', '', 'Jane', '', 'Doe', 'DO'],
            ['Doe, Jane DDS', '', 'Jane', '', 'Doe', 'DDS'],
            ['John Smith MD', '', 'John', '', 'Smith', 'MD'],
            ['John Smith, MD, PhD', '', 'John', '', 'Smith', 'MD PhD'],
            ['Jane Doe RN BSN', '', 'Jane', '', 'Doe', 'RN BSN'],
            // "Do" and "Vi" are names here, not the credentials DO and VI.
            ['Vi Do', '', 'Vi', '', 'Do', ''],
            ['Do Vi', '', 'Do', '', 'Vi', ''],
            ['Do Thi Vi', '', 'Do', '', 'Thi Vi', ''],
            ['Vi Thi Do', '', 'Vi', '', 'Thi Do', ''],
            ['Vi Do, MD', '', 'Vi', '', 'Do', 'MD'],
            ['Do Vi, PhD', '', 'Do', '', 'Vi', 'PhD'],
            ['Do, Vi', '', 'Vi', '', 'Do', ''],
            ['Vi, Do', '', 'Do', '', 'Vi', ''],
            ['Vi Do DO', '', 'Vi', '', 'Do', 'DO'],
            ['Do Nguyen', '', 'Do', '', 'Nguyen', ''],
            ['Nguyen Do', '', 'Nguyen', '', 'Do', ''],
            ['Le Tran', '', 'Le', '', 'Tran', ''],
            ['Tran Le', '', 'Tran', '', 'Le', ''],
            // A title does not turn the given name into part of a two-letter surname.
            ['Dr. Vi Do', 'Dr.', 'Vi', '', 'Do', ''],
            ['Dr. Do Vi', 'Dr.', 'Do', '', 'Vi', ''],
            ['Dr. Ann Do', 'Dr.', 'Ann', '', 'Do', ''],
            ['Dr. Li Wu', 'Dr.', 'Li', '', 'Wu', ''],
            ['Prof. Vi Do', 'Prof.', 'Vi', '', 'Do', ''],
            ['Dr Ann Do', 'Dr.', 'Ann', '', 'Do', ''],
            // The same names with more credentials, titles and positions.
            ['Vi Do PhD', '', 'Vi', '', 'Do', 'PhD'],
            ['Dr. Vi Do, MD', 'Dr.', 'Vi', '', 'Do', 'MD'],
            ['Mr. Vi Do', 'Mr.', 'Vi', '', 'Do', ''],
            ['Ms. Do Vi', 'Ms.', 'Do', '', 'Vi', ''],
            ['Do Vi Nguyen', '', 'Do', 'Vi', 'Nguyen', ''],
            ['Vi Do, DDS', '', 'Vi', '', 'Do', 'DDS'],
            ['Do Vi MD', '', 'Do', '', 'Vi', 'MD'],
            ['Jane Doe MD DDS', '', 'Jane', '', 'Doe', 'MD DDS'],
            ['Jane Doe, PhD, DO', '', 'Jane', '', 'Doe', 'PhD DO'],
            ['Jane Doe, MD, DDS', '', 'Jane', '', 'Doe', 'MD DDS'],
            ['John Doe DDS Jr.', '', 'John', '', 'Doe', 'DDS Jr'],
            ['Dr. John Doe, DDS', 'Dr.', 'John', '', 'Doe', 'DDS'],
            ['DOE, JANE DDS', '', 'Jane', '', 'Doe', 'DDS'],
            ['Jane M. Doe DDS', '', 'Jane', '', 'Doe', 'DDS'],
            ['Vi M. Do', '', 'Vi', '', 'Do', ''],
            ['Anh Vi Do', '', 'Anh', '', 'Vi Do', ''],
            ['Do Anh Vi', '', 'Do', '', 'Anh Vi', ''],
            ['Vi Do III', '', 'Vi', '', 'Do', 'III'],
            ['Vi Do-Nguyen', '', 'Vi', '', 'Do-Nguyen', ''],
            ['Jane Dds', '', 'Jane', '', '', 'DDS'],
            ['Jane Do DDS', '', 'Jane', '', 'Do', 'DDS'],
            ['Jane Vi DDS', '', 'Jane', '', 'Vi', 'DDS'],
            ['Jane Do, DO', '', 'Jane', '', 'Do', 'DO'],
            ['John Do MD', '', 'John', '', 'Do', 'MD'],
            ['Mary Vi RN', '', 'Mary', '', 'Vi', 'RN'],
            // María López is a given name and a surname, with or without accents.
            ['María López', '', 'María', '', 'López', ''],
            ['Maria Lopez', '', 'Maria', '', 'Lopez', ''],
            ['López, María', '', 'María', '', 'López', ''],
            // A Capitalized leading particle is a given name until a language
            // says otherwise. A lowercase one ("de Barros") is a surname prefix,
            // as RankingRegressionTest pins.
            ['Da Silva', '', 'Da', '', 'Silva', ''],
            ['Del Toro', '', 'Del', '', 'Toro', ''],
            ['De Niro', '', 'De', '', 'Niro', ''],
            ['Di Caprio', '', 'Di', '', 'Caprio', ''],
            ['Du Bois', '', 'Du', '', 'Bois', ''],
            ['Dos Santos', '', 'Dos', '', 'Santos', ''],
            ['Das Neves', '', 'Das', '', 'Neves', ''],
            ['De Silva,', '', 'De', '', 'Silva', ''],
            ['Dr. De Niro', 'Dr.', 'De', '', 'Niro', ''],
            ['De Niro, PhD', '', 'De', '', 'Niro', 'PhD'],
            // A filiation marker keeps the family name.
            ['Osama Bin Laden', '', 'Osama', 'Bin', 'Laden', ''],
            ['Ahmed bin Ali', '', 'Ahmed', 'Bin', 'Ali', ''],
            ['Fatima bint Mohammed', '', 'Fatima', 'Bint', 'Mohammed', ''],
            ['Aisha binti Rashid', '', 'Aisha', 'Binti', 'Rashid', ''],
            ['Ali ibn Hassan', '', 'Ali', 'Ibn', 'Hassan', ''],
            ['Ed Ibn Khaldun', '', 'Ed', 'Ibn', 'Khaldun', ''],
            ['Ms. Ed Ibn Khaldun, PhD', 'Ms.', 'Ed', 'Ibn', 'Khaldun', 'PhD'],
            ['Mr. John ibn Smith MD', 'Mr.', 'John', 'Ibn', 'Smith', 'MD'],
            ['Mary ابن خلدون', '', 'Mary', 'ابن', 'خلدون', ''],
        ] as $row) {
            yield $row[0] => $row;
        }
    }

    #[DataProvider('names')]
    public function testDefaultParserKeepsTheUpstreamFields(string $input, string $salutation, string $first, string $middle, string $last, string $suffix): void
    {
        $this->assertFields(new Parser(), $input, $salutation, $first, $middle, $last, $suffix);
    }

    #[DataProvider('names')]
    public function testEnglishAndGermanParserKeepTheUpstreamFields(string $input, string $salutation, string $first, string $middle, string $last, string $suffix): void
    {
        $this->assertFields(new Parser([new English(), new German()]), $input, $salutation, $first, $middle, $last, $suffix);
    }

    /**
     * Where this fork deliberately differs from upstream, for names with an
     * accented Spanish given-name phrase. Pinned so it cannot move unnoticed.
     *
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function intentionalDifferences(): iterable
    {
        yield 'Spanish given phrase' => ['María de la Luz Mary', 'María de la Luz', '', '', 'Mary'];
        yield 'Spanish given phrase and title' => ['Rev. María de Jesús Wei', 'María de Jesús', '', '', 'Wei'];
    }

    #[DataProvider('intentionalDifferences')]
    public function testIntentionalDifferencesFromUpstream(string $input, string $first, string $middle, string $prefix, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame([$first, $middle, $prefix, $last], [$name->getFirstname(), $name->getMiddlename(), $name->getLastnamePrefix(), $name->getLastname()], $input);
    }

    /**
     * RankingRegressionTest pins an all-lowercase "de barros" as a surname
     * prefix. The same rule makes "do vi" a prefix and a surname too, where
     * upstream gives the first name "Do". Known divergence, limited to inputs
     * typed entirely in lowercase.
     */
    public function testLowercaseParticleStillOpensASurname(): void
    {
        $name = (new Parser())->parse('do vi');

        $this->assertSame(['', 'do', 'do Vi'], [$name->getFirstname(), $name->getLastnamePrefix(), $name->getLastname()]);
        $this->assertSame('Do', (new Parser())->parse('Do vi')->getFirstname());
    }

    /**
     * Only parse() keeps upstream's result. analyze() still reports the
     * structural reading first and lists upstream's among the alternatives.
     */
    public function testAnalyzeStillOffersTheStructuralReadingAndUpstreamsAsAnAlternative(): void
    {
        $parser = new Parser();
        foreach ([
            ['Ed Ibn Khaldun', ['Ed', 'Ibn', ['Khaldun']]],
            ['Do Vi', ['Do', '', ['Vi']]],
        ] as [$input, $upstream]) {
            $analysis = $parser->analyze($input);
            $readings = array_map(
                static fn($r): array => [$r->name->getFirstname(), $r->name->getMiddlename(), $r->surnames],
                [$analysis->best, ...$analysis->alternatives],
            );

            $this->assertNotSame($upstream, $readings[0], $input);
            $this->assertContains($upstream, $readings, $input);
            $this->assertTrue($analysis->ambiguous, $input);
        }
    }

    private function assertFields(Parser $parser, string $input, string $salutation, string $first, string $middle, string $last, string $suffix): void
    {
        $name = $parser->parse($input);

        $this->assertSame(
            [$salutation, $first, $middle, $last, $suffix],
            [$name->getSalutation(), $name->getFirstname(), $name->getMiddlename(), $name->getLastname(), $name->getSuffix()],
            $input,
        );
    }
}
