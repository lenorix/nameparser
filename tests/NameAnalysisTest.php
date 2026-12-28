<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Calibration;
use Iliaal\NameParser\EvidenceLevel;
use Iliaal\NameParser\Interpretation;
use Iliaal\NameParser\Language\Spanish;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\LastnameConnector;
use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Structure\Boundary;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\ScoringWeights;
use Iliaal\NameParser\Structure\Signal\Cohesion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NameAnalysisTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function orders(): iterable
    {
        yield 'Han spaced' => ['张 小龙', '小龙', '张', 'family-first'];
        yield 'Han unspaced' => ['陳美玲', '美玲', '陳', 'family-first'];
        yield 'Hangul' => ['김민수', '민수', '김', 'family-first'];
        yield 'Han to Hangul' => ['南宮준', '준', '南宮', 'family-first'];
        yield 'Hangul to Han' => ['남궁明', '明', '남궁', 'family-first'];
        yield 'Han to decomposed Hangul' => ['金민수', '민수', '金', 'family-first'];
        yield 'kana transition' => ['田中さくら', 'さくら', '田中', 'family-first'];
        yield 'comma wins over script' => ['小龙, 张', '张', '小龙', 'comma'];
        yield 'orthography' => ['Nguyễn Thị Lan', 'Thị Lan', 'Nguyễn', 'family-first'];
        yield 'marked family' => ['LEFEBVRE Camille', 'Camille', 'Lefebvre', 'family-first'];
        yield 'unmarked Latin' => ['Mira Stone', 'Mira', 'Stone', 'given-first'];
        yield 'Hindi' => ['दीपा शर्मा', 'दीपा', 'शर्मा', 'given-first'];
        yield 'Greek' => ['Ελένη Παππά', 'Ελένη', 'Παππά', 'given-first'];
        yield 'mixed scripts' => ['Ольга De Vries Schmidt', 'Ольга', 'De Vries Schmidt', 'given-first'];
        yield 'Portuguese particles' => ['João dos Reis Pereira', 'João', 'dos Reis Pereira', 'given-first'];
        yield 'mixed spelling' => ['Min-ji, Mary-Jane', 'Mary-Jane', 'Min-ji', 'comma'];
        yield 'compound particle' => ['von und zu Stein, Sara', 'Sara', 'von und zu Stein', 'comma'];
        yield 'given only' => [', Lola del Valle', 'Lola del Valle', '', 'undetermined'];
        yield 'family only' => ['Duarte Campos,', '', 'Duarte Campos', 'undetermined'];
        yield 'single word' => ['Amara', 'Amara', '', 'undetermined'];
    }

    #[DataProvider('orders')]
    public function testOrders(string $input, string $first, string $last, string $order): void
    {
        $parser = Parser::multilingual();
        $result = $parser->analyze($input);
        $name = $result->best->name;
        $this->assertSame($order, $result->best->order->value);
        $this->assertSame($first, $name->getFirstname());
        $this->assertSame($last, $name->getLastname());
        $this->assertSame($name->toArray(), $parser->parse($input)->toArray());
        $this->assertNotEmpty($result->best->reasons);
        $this->assertSame($input, $name->getSource());
    }

    public function testCompoundFamilyBoundaries(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['زينب De la O Álvarez de Sotomayor', 'زينب', ['De la O', 'Álvarez de Sotomayor']],
            ['Jean-Éric Nan Gong y Douglas-Home', 'Jean-Éric', ['Nan Gong', 'Douglas-Home']],
            ['あきら 钟离', 'あきら', ['钟离']],
            ['あきら 钟离 Martínez de la Rosa', 'あきら', ['钟离', 'Martínez de la Rosa']],
            ['Juan Jesús Shang Guan y Auf der Maur', 'Juan Jesús', ['Shang Guan', 'Auf der Maur']],
            ['Juan Carlos Saint-Pierre בן ציון', 'Juan Carlos', ['Saint-Pierre', 'בן ציון']],
            ['अदिति Si Ma Di Maria', 'अदिति', ['Si Ma', 'Di Maria']],
            ['Juan Sebastián बंद्योपाध्याय Hwang Bo', 'Juan Sebastián', ['बंद्योपाध्याय', 'Hwang Bo']],
            ['Piergiorgio Auf der Maur y Von Kármán', 'Piergiorgio', ['Auf der Maur', 'Von Kármán']],
            ['Sergey Paes de Barros y Vom Stein', 'Sergey', ['Paes de Barros', 'Vom Stein']],
            ['Su-bin Fernández de Castro y Van der Meer', 'Su-bin', ['Fernández de Castro', 'Van der Meer']],
            ['Yōko Martínez de la Rosa Di Marco', 'Yōko', ['Martínez de la Rosa', 'Di Marco']],
            ['Abd ar-Rahman García-Baquero', 'Abd ar-Rahman', ['García-Baquero']],
            ['Saif al-Din Al Saud', 'Saif al-Din', ['Al Saud']],
            ['Ismail 사공 Je Gal', 'Ismail', ['사공', 'Je Gal']],
            ['Seung-hyun De Sica Муравьёв-Амурский', 'Seung-hyun', ['De Sica', 'Муравьёв-Амурский']],
            ['Yūto Pour Mohammadi y De los Mozos', 'Yūto', ['Pour Mohammadi', 'De los Mozos']],
            ['Mary Elizabeth Pérez de Tudela Ben-Shalom', 'Mary Elizabeth', ['Pérez de Tudela', 'Ben-Shalom']],
            ['Mia-Lou Lin Tao y Costa', 'Mia-Lou', ['Lin Tao', 'Costa']],
        ] as [$input, $first, $surnames]) {
            $reading = $parser->analyze($input)->best;
            $this->assertSame($first, $reading->name->getFirstname());
            $this->assertSame('', $reading->name->getInitials());
            $this->assertSame($surnames, $reading->surnames);
        }
    }

    /**
     * @return iterable<string, array{string, string, list<string>, list<string>}>
     */
    public static function particleSurnamePairs(): iterable
    {
        yield 'Unamuno y Jugo' => ['Miguel', 'de Unamuno y Jugo', ['de Unamuno', 'Jugo'], ['y']];
        yield 'Unamuno Larraza' => ['Félix María', 'de Unamuno Larraza', ['de Unamuno', 'Larraza'], []];
    }

    /**
     * @param list<string> $surnames
     * @param list<string> $connectors
     */
    #[DataProvider('particleSurnamePairs')]
    public function testParticleSurnameStaysSeparateFromTheSecondSurname(
        string $first,
        string $last,
        array $surnames,
        array $connectors,
    ): void {
        $parsers = [
            'multilingual' => Parser::multilingual(),
            'spanish' => new Parser([new Spanish()]),
        ];
        foreach ($parsers as $label => $parser) {
            foreach (["$first $last", "$last, $first"] as $input) {
                $context = "$label: $input";
                $reading = $parser->analyze($input)->best;
                $this->assertSame($first, $reading->name->getFirstname(), $context);
                $this->assertSame('', $reading->name->getMiddlename(), $context);
                $this->assertSame($surnames, $reading->surnames, $context);
                $this->assertSame($connectors, $reading->connectors, $context);
                $this->assertSame($last, $reading->name->getLastname(), $context);

                $parsed = $parser->parse($input);
                $this->assertSame($first, $parsed->getFirstname(), $context);
                $this->assertSame($last, $parsed->getLastname(), $context);
            }
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformedCounts(): iterable
    {
        yield 'float total' => [['total' => 100.5, 'correct' => 90]];
        yield 'float correct' => [['total' => 100, 'correct' => 90.0]];
        yield 'numeric strings' => [['total' => '100', 'correct' => '90']];
        yield 'text total' => [['total' => 'x', 'correct' => 1]];
        yield 'missing correct' => [['total' => 100]];
        yield 'missing total' => [['correct' => 1]];
        yield 'empty row' => [[]];
        yield 'negative correct' => [['total' => 100, 'correct' => -5]];
        yield 'correct above total' => [['total' => 10, 'correct' => 50]];
        yield 'row is not an array' => [90];
    }

    #[DataProvider('malformedCounts')]
    public function testMalformedCountsAreRejectedWhenBuildingACalibration(mixed $row): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid calibration counts for v4/unspaced/competing/crowded/short');
        // Reflection skips the declared types, as a decoded JSON file would.
        (new \ReflectionClass(Calibration::class))->newInstance(['v4/unspaced/competing/crowded/short' => $row]);
    }

    public function testLanguagesReassignedAfterConstructionStillSelectTheRankingMode(): void
    {
        $reassigned = new class extends Parser {
            public function __construct()
            {
                parent::__construct();
                $this->languages = [new Spanish()];
            }
        };
        $reference = new Parser([new Spanish()]);
        foreach ([
            'Iván Espinosa de los Monteros de Simón',
            'María del Mar Espinosa de los Monteros',
            'Pedro Sánchez Pérez-Castejón',
        ] as $input) {
            self::assertSame($reference->parse($input)->toArray(), $reassigned->parse($input)->toArray(), $input);
            self::assertSame(
                $reference->analyze($input)->calibrationKey(),
                $reassigned->analyze($input)->calibrationKey(),
                $input,
            );
        }
    }

    public function testExplicitOrderWins(): void
    {
        $parser = Parser::multilingual()->setSurnameFirst(true);
        $analysis = $parser->analyze('Serra Joana');
        $this->assertSame(ReadingOrder::Specified, $analysis->best->order);
        $this->assertSame('Serra', $analysis->best->name->getLastname());
        $this->assertSame('Joana', $analysis->best->name->getFirstname());
    }

    public function testLinkedBoundaryEvidenceAndIndependentAblation(): void
    {
        $parser = Parser::multilingual();
        $input = 'Iván Espinosa de los Monteros y de Simón';
        $analysis = $parser->analyze($input);
        $best = $analysis->best;
        $second = $analysis->alternatives[0];
        $this->assertSame([
            Boundary::GivenFamily, Boundary::InsideSurname, Boundary::ParticleChain,
            Boundary::ParticleHead, Boundary::BeforeConnector, Boundary::AfterConnector, Boundary::ParticleHead,
        ], $best->boundaries);
        $this->assertSame(Boundary::GivenFamily, $second->boundaries[1]);
        $this->assertSame(['LinkedModifier' => 1], $best->difference($second));
        $this->assertSame(['LinkedModifier' => -1], $second->difference($best));
        $this->assertSame([], $best->difference($best));
        $without = $parser->analyze($input, new ScoringWeights([Cohesion::class]));
        $this->assertSame($without->best->score, $without->alternatives[0]->score);
        $this->assertNotContains(Evidence::LinkedModifier, $without->best->evidence);
        $this->assertSame($best->evidence, $parser->analyze($input)->best->evidence);
    }

    public function testTwoCharacterNamesPreserveBothReadings(): void
    {
        $parser = Parser::multilingual();
        foreach (['曉雨', '예원', '王明'] as $input) {
            $analysis = $parser->analyze($input);
            $this->assertTrue($analysis->ambiguous);
            $this->assertSame($input, $analysis->best->name->getFirstname());
            $this->assertSame('', $analysis->best->name->getLastname());
            $split = $analysis->alternatives[0];
            $this->assertContains(Evidence::ShortSplit, $split->evidence);
            $this->assertSame($input, $split->name->getLastname() . $split->name->getFirstname());
            $this->assertSame($analysis->best->score, $split->score);
        }
    }

    public function testScoreBreakdownAndRankingAreDeterministic(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            'Ana Paes de Barros', 'Ana de Barros y Van der Meer', 'Carlos García López',
            'Santos Silva, Ana', ', María del Mar', '陳美玲', '张 小龙', 'Ali ibn Hassan',
            'Иван Иванович Петров', 'Ольга De Vries Schmidt', 'J. Smith',
        ] as $input) {
            $snapshot = [];
            for ($run = 0; $run < 2; ++$run) {
                $analysis = $parser->analyze($input);
                $this->assertSame($parser->parse($input)->toArray(), $analysis->best->name->toArray(), $input);
                $previous = PHP_INT_MAX;
                $rows = [];
                foreach ([$analysis->best, ...$analysis->alternatives] as $reading) {
                    $this->assertNotEmpty($reading->contributions, $input);
                    $this->assertSame($reading->reasons, array_column($reading->evidence, 'value'));
                    $this->assertSame($analysis->best->score - $reading->score, array_sum($analysis->best->difference($reading)));
                    $this->assertSame($reading->score, array_sum($reading->contributions), $input);
                    $this->assertSame($reading->reasons, array_keys($reading->contributions), $input);
                    $this->assertLessThanOrEqual($previous, $reading->score, $input);
                    $previous = $reading->score;
                    $rows[] = [$reading->name->toArray(), $reading->surnames, $reading->connectors,
                        $reading->order, $reading->convention, $reading->contributions];
                }
                $snapshot[] = $rows;
            }
            $this->assertSame($snapshot[0], $snapshot[1], $input);
        }
    }

    public function testCompetingBoundariesAndIncompleteReadings(): void
    {
        $parser = new Parser([new Spanish()]);
        foreach ([
            ['Juan Martín García', 'Juan Martín', 'García', 'Juan', 'Martín García'],
            ['María del Mar', 'María del Mar', '', 'María', 'del Mar'],
            ['Jesús García López', 'Jesús', 'García López', 'Jesús García', 'López'],
        ] as [$input, $first, $last, $otherFirst, $otherLast]) {
            $result = $parser->analyze($input);
            $this->assertTrue($result->ambiguous);
            $this->assertNotEmpty($result->notes);
            $pair = static fn(Interpretation $r): array => [$r->name->getFirstname(), $r->name->getLastname()];
            $top = array_map($pair, [$result->best, ...array_slice($result->alternatives, 0, 2)]);
            $this->assertContains([$first, $last], $top);
            $this->assertContains([$otherFirst, $otherLast], $top);
        }
    }

    public function testInternalAndLeadingSurnameParticles(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Ana Rojas de la Sierra de León', 'Ana', ['Rojas de la Sierra', 'de León']],
            ['Ana Paula de Sousa de Lima', 'Ana Paula', ['de Sousa', 'de Lima']],
            ['Ana María de la Cruz del Río', 'Ana María', ['de la Cruz', 'del Río']],
            ['José Luis de la Torre García', 'José Luis', ['de la Torre', 'García']],
            ['Ana de Barros', 'Ana', ['de Barros']],
            ['Ana Van der Meer', 'Ana', ['Van der Meer']],
        ] as [$input, $given, $family]) {
            $reading = $parser->analyze($input)->best;
            $this->assertSame($given, $reading->name->getFirstname(), $input);
            $this->assertSame($family, $reading->surnames, $input);
        }
    }

    public function testCompoundFirstSurnameWithAndWithoutConjunction(): void
    {
        $parser = Parser::multilingual();
        foreach ([' y ' => ['y'], ' ' => []] as $separator => $connectors) {
            $surnames = ['Espinosa de los Monteros', 'de Simón'];
            $family = implode($separator, $surnames);
            $input = 'Iván ' . $family;
            $reading = $parser->analyze($input)->best;
            $this->assertSame('Iván', $reading->name->getFirstname(), $input);
            $this->assertSame('', $reading->name->getMiddlename(), $input);
            $this->assertSame($surnames, $reading->surnames, $input);
            $this->assertSame($connectors, $reading->connectors, $input);
            $this->assertSame($family, $reading->name->getLastname(), $input);
        }
    }

    public function testLinkedSurnamesAreSeparateFromTheConnectorAndTheTitles(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Iván Espinosa de los Monteros y de Simón', 'Espinosa de los Monteros', 'y', 'de Simón'],
            ['Sol i Miró, Rosa', 'Sol', 'i', 'Miró'],
            ['João Silva e Costa', 'Silva', 'e', 'Costa'],
        ] as [$input, $left, $link, $right]) {
            $reading = $parser->analyze($input)->best;
            $this->assertSame([$left, $right], $reading->surnames);
            $this->assertSame([$link], $reading->connectors);
            $this->assertSame("$left $link $right", $reading->name->getLastname());
            $this->assertFalse($reading->name->isJoint());
            $this->assertCount(1, array_filter($reading->name->getParts(), static fn($p) => $p instanceof LastnameConnector));
        }
        $joint = $parser->analyze('Sr. y Sra. Ramírez y Gómez')->best;
        $this->assertTrue($joint->name->isJoint());
        $this->assertSame(['Ramírez', 'Gómez'], $joint->surnames);
        $this->assertSame('Ramírez y Gómez', $joint->name->getPartner()?->getLastname());
    }

    public function testLineageIsNotPartOfTheSurnames(): void
    {
        foreach ([
            ['Иван Сергеевич Петров', 'Иван', 'Сергеевич', 'Петров'],
            ['Петров Иван Сергеевич', 'Иван', 'Сергеевич', 'Петров'],
            ['أحمد بن علي بن إبراهيم آل حسين', 'أحمد', 'بن علي بن إبراهيم', 'آل حسين'],
            ['Amina binti Musa', 'Amina', 'binti Musa', ''],
        ] as [$input, $first, $lineage, $last]) {
            $name = Parser::multilingual()->parse($input);
            $this->assertSame($first, $name->getFirstname());
            $this->assertSame($lineage, $name->getPatronymic());
            $this->assertSame($last, $name->getLastname());
        }
    }

    public function testDecorationsAndAlternativeIsolation(): void
    {
        $result = Parser::multilingual()->analyze('Dra. María del Carmen (Mamen) Ruiz Pérez, PhD');
        $name = $result->best->name;
        $this->assertSame(['Ruiz', 'Pérez'], $result->best->surnames);
        $this->assertSame('María del Carmen', $name->getFirstname());
        $this->assertSame('Mamen', $name->getNickname());
        $this->assertSame('Dra.', $name->getSalutation());
        $this->assertSame('PhD', $name->getSuffix());
        $this->assertSame($name->getFullName(), $name->toArray()['full_name']);
        $this->assertNotEmpty($result->alternatives);
        foreach ($result->alternatives as $alternative) {
            $this->assertSame($name->getSource(), $alternative->name->getSource());
            foreach ($alternative->name->getParts() as $part) {
                if (!is_string($part)) {
                    $part->setValue('Changed');
                }
            }
        }
        $this->assertSame('María del Carmen Ruiz Pérez', $name->getFullName());
    }

    public function testOnlyContextualNonJoinersSurviveInGlobalMode(): void
    {
        $raw = "سهیل حسین\u{200C}زاده";
        $parser = Parser::multilingual();
        $this->assertSame($raw, $parser->parse($raw)->getFullName());
        $this->assertSame('سهیل حسینزاده', (new Parser())->parse($raw)->getSource());
        $this->assertSame('Ana Pérez', $parser->parse("A\u{200C}na P\u{202E}érez")->getSource());
        $this->assertSame('سهیل حسینزاده', $parser->parse("سهیل حسین\u{202E}زاده")->getSource());
    }

    public function testNoSpeculationOnEmptyOrOversizedInput(): void
    {
        $parser = Parser::multilingual();
        foreach (['', str_repeat('Alpha ', 25), str_repeat('A', 1025)] as $input) {
            $analysis = $parser->analyze($input);
            $this->assertSame([], $analysis->alternatives);
            $this->assertSame(EvidenceLevel::Unassessed, $analysis->evidence);
            $this->assertTrue($analysis->ambiguous);
        }
    }

    public function testEstimationRequiresMatchingIndependentCounts(): void
    {
        $parser = Parser::multilingual();
        $row = $parser->analyze('Silva, Joana');
        $calibration = new Calibration();
        for ($i = 0; $i < 29; ++$i) {
            $calibration->observe($row, $i < 24);
        }
        $this->assertNull($calibration->estimate($row));
        $calibration->observe($row, false);
        $counts = $calibration->counts();
        $this->assertSame([$row->calibrationKey() => ['correct' => 24, 'total' => 30]], $counts);
        $estimate = (new Calibration($counts))->estimate($parser->analyze('Pereira, Ana'));
        $this->assertNotNull($estimate);
        $this->assertSame(0.8, $estimate['probability']);
        $this->assertEqualsWithDelta(0.627, $estimate['lower'], 0.001);
        $this->assertEqualsWithDelta(0.905, $estimate['upper'], 0.001);
        $this->assertNull($calibration->estimate($parser->analyze('王小明')));
        $this->expectException(\InvalidArgumentException::class);
        new Calibration(['invalid' => ['correct' => 3, 'total' => 2]]);
    }
}
