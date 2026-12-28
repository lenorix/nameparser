<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Defects that upstream iliaal/nameparser has and this fork fixes. Each row
 * lists what upstream returned, so a reader can see what changed.
 */
class UpstreamDefectFixesTest extends TestCase
{
    /**
     * Upstream let a two-letter surname absorb the given name after a title.
     *
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function titledNamesWithAShortSurname(): iterable
    {
        yield 'upstream: Dr. / empty / Vi Do' => ['Dr. Vi Do', 'Dr.', 'Vi', 'Do', ''];
        yield 'upstream: Dr. / empty / Li Wu' => ['Dr. Li Wu', 'Dr.', 'Li', 'Wu', ''];
        yield 'upstream: Sir / empty / Qiang Ho' => ['Sir Qiang Ho', 'Sir', 'Qiang', 'Ho', ''];
        yield 'upstream: Dr. / empty / Kim Vi' => ['Dr. Kim Vi DO', 'Dr.', 'Kim', 'Vi', 'DO'];
        yield 'upstream: Mrs. / empty / So-Yeon Ho' => ['Mrs. So-yeon "Jun-ho" Ho', 'Mrs.', 'So-Yeon', 'Ho', ''];
        yield 'a compound surname still takes the word before it' => ['Dr. Kim Jong Un', 'Dr.', 'Kim', 'Jong Un', ''];
    }

    #[DataProvider('titledNamesWithAShortSurname')]
    public function testATitleDoesNotMakeTheGivenNamePartOfAShortSurname(string $input, string $salutation, string $first, string $last, string $suffix): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame([$salutation, $first, $last, $suffix], [$name->getSalutation(), $name->getFirstname(), $name->getLastname(), $name->getSuffix()], $input);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function germanDoctorates(): iterable
    {
        yield 'upstream: Dr. / Med. / Hans' => ['Dr. med. Hans Müller', 'Dr. med.', 'Hans', 'Müller'];
        yield 'dentistry' => ['Dr. med. dent. Anna Schmidt', 'Dr. med. dent.', 'Anna', 'Schmidt'];
        yield 'natural sciences' => ['Dr. rer. nat. Hans Müller', 'Dr. rer. nat.', 'Hans', 'Müller'];
        yield 'professor' => ['Prof. Dr. rer. nat. Hans Müller', 'Prof. Dr. rer. nat.', 'Hans', 'Müller'];
        yield 'plain doctorate is unchanged' => ['Dr. Hans Müller', 'Dr.', 'Hans', 'Müller'];
    }

    #[DataProvider('germanDoctorates')]
    public function testGermanDoctoratesAreTitlesNotNames(string $input, string $salutation, string $first, string $last): void
    {
        $name = (new Parser([new English(), new German()]))->parse($input);

        $this->assertSame([$salutation, $first, $last], [$name->getSalutation(), $name->getFirstname(), $name->getLastname()], $input);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function englishTitles(): iterable
    {
        yield 'upstream: Rear / Admiral Jane / Doe' => ['Rear Admiral Jane Doe', 'Rear Admiral', 'Jane', 'Doe'];
        yield 'upstream: Lt. / Col. John / Smith' => ['Lt. Col. John Smith', 'Lt. Col.', 'John', 'Smith'];
        yield 'upstream: Vice / President Jane / Doe' => ['Vice President Jane Doe', 'Vice President', 'Jane', 'Doe'];
        yield 'upstream: Right / Rev. John / Smith' => ['Right Rev. John Smith', 'Right Rev.', 'John', 'Smith'];
        yield 'a lone Rear stays a given name' => ['Rear Smith', '', 'Rear', 'Smith'];
        yield 'a lone Vice stays a given name' => ['Vice Smith', '', 'Vice', 'Smith'];
    }

    #[DataProvider('englishTitles')]
    public function testTitlesOfSeveralWordsStayTogether(string $input, string $salutation, string $first, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame([$salutation, $first, $last], [$name->getSalutation(), $name->getFirstname(), $name->getLastname()], $input);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function honours(): iterable
    {
        yield 'upstream: surname Kbe' => ['Sir John Smith KBE', 'John', 'Smith', 'KBE'];
        yield 'OBE' => ['Jane Doe OBE', 'Jane', 'Doe', 'OBE'];
        yield 'after a comma' => ['Jane Doe, CBE', 'Jane', 'Doe', 'CBE'];
        yield 'the surname Obe is a surname' => ['Kate Obe', 'Kate', 'Obe', ''];
        yield 'surname Obe before MBE' => ['Kate Obe MBE', 'Kate', 'Obe', 'MBE'];
    }

    #[DataProvider('honours')]
    public function testBritishHonoursAreCredentialsOnlyInCapitals(string $input, string $first, string $last, string $suffix): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame([$first, $last, $suffix], [$name->getFirstname(), $name->getLastname(), $name->getSuffix()], $input);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function nobiliaryPhrases(): iterable
    {
        yield 'upstream: middle name "von Und", prefix zu' => ['Max von und zu Guttenberg', 'Max', 'von und zu', 'von und zu Guttenberg'];
        yield 'with a title' => ['Dr. Max von und zu Guttenberg', 'Max', 'von und zu', 'von und zu Guttenberg'];
        yield 'surname first' => ['von und zu Guttenberg, Max', 'Max', 'von und zu', 'von und zu Guttenberg'];
        yield 'capitalised' => ['Max von Und zu Guttenberg', 'Max', 'von und zu', 'von und zu Guttenberg'];
        yield 'with a credential' => ['Ann Von und zu Guttenberg CADC', 'Ann', 'von und zu', 'von und zu Guttenberg'];
        yield 'a single particle is unchanged' => ['Karl-Theodor zu Guttenberg', 'Karl-Theodor', 'zu', 'zu Guttenberg'];
    }

    #[DataProvider('nobiliaryPhrases')]
    public function testVonUndZuIsOneSurnamePrefix(string $input, string $first, string $prefix, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame([$first, '', $prefix, $last], [$name->getFirstname(), $name->getMiddlename(), $name->getLastnamePrefix(), $name->getLastname()], $input);
    }

    /**
     * Upstream read a doctorate after the name as a middle name and surname.
     *
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function trailingDoctorates(): iterable
    {
        yield 'upstream: middle "Mustermann Dr. Rer.", surname Nat.' => ['Max Mustermann Dr. rer. nat.', 'Max', 'Mustermann', 'Dr. rer. nat.'];
        yield 'after a comma' => ['Max Mustermann, Dr. rer. nat.', 'Max', 'Mustermann', 'Dr. rer. nat.'];
        yield 'two words' => ['Max Mustermann Dr. med.', 'Max', 'Mustermann', 'Dr. med.'];
        yield 'three words' => ['Anna Schmidt Dr. med. dent.', 'Anna', 'Schmidt', 'Dr. med. dent.'];
        yield 'followed by another credential' => ['Max Mustermann, Dr. rer. nat., MBA', 'Max', 'Mustermann', 'Dr. rer. nat. MBA'];
        yield 'followed by a spaced credential' => ['Max Mustermann Dr. rer. nat. Ph. D.', 'Max', 'Mustermann', 'Dr. rer. nat. PhD'];
        yield 'preceded by a spaced credential' => ['Max Mustermann Ph. D. Dr. rer. nat.', 'Max', 'Mustermann', 'PhD Dr. rer. nat.'];
        yield 'without a separating comma' => ['Anna Schmidt Dr. med. dent. MBA', 'Anna', 'Schmidt', 'Dr. med. dent. MBA'];
        yield 'after a compact comma' => ['Anna Schmidt,Dr. med. MD', 'Anna', 'Schmidt', 'Dr. med. MD'];
    }

    #[DataProvider('trailingDoctorates')]
    public function testAGermanDoctorateAfterTheNameIsACredential(string $input, string $first, string $last, string $suffix): void
    {
        $name = (new Parser([new English(), new German()]))->parse($input);

        $this->assertSame([$first, '', $last, $suffix], [$name->getFirstname(), $name->getMiddlename(), $name->getLastname(), $name->getSuffix()], $input);
    }

    public function testADoctorateBeforeTheNameStaysATitle(): void
    {
        $parser = new Parser([new English(), new German()]);
        foreach (['Prof. Dr. med. Hans Müller' => 'Prof. Dr. med.', 'Dr. rer. nat. Hans Müller' => 'Dr. rer. nat.'] as $input => $title) {
            $name = $parser->parse($input);

            $this->assertSame([$title, 'Hans', 'Müller', ''], [$name->getSalutation(), $name->getFirstname(), $name->getLastname(), $name->getSuffix()], $input);
        }
    }
}
