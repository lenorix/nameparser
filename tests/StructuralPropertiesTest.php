<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\EvidenceLevel;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Scorer;
use Iliaal\NameParser\Structure\ScoringWeights;
use PHPUnit\Framework\TestCase;

final class StructuralPropertiesTest extends TestCase
{
    public function testTerminalFamilyBlockCompetesWithDescentAcrossScripts(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['준서', 'Ibn Khaldun'],
            ['רבקה', 'ابن خلدون'],
            ['Ana', 'ابن حسن'],
            ['李', 'Bin Salim'],
        ] as [$given, $family]) {
            $input = "$given $family";
            $analysis = $parser->analyze($input);
            $best = $analysis->best;
            self::assertSame($given, $best->name->getFirstname(), $input);
            self::assertSame([$family], $best->surnames, $input);
            self::assertSame('', $best->name->getPatronymic(), $input);
            self::assertSame($family, $analysis->alternatives[0]->name->getPatronymic(), $input);
        }
    }

    public function testFiliationSurvivesWithoutAnIndependentFamilyBlock(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Ali', 'Ibn Hassan'],
            ['李', 'bin Salim'],
            ['Ali', 'bin Hasan ابن حسن'],
            ['أحمد', 'بن علي'],
        ] as [$given, $lineage]) {
            $best = $parser->analyze("$given $lineage")->best;
            self::assertSame($given, $best->name->getFirstname());
            self::assertSame($lineage, $best->name->getPatronymic());
            self::assertSame([], $best->surnames);
        }
    }

    public function testWinningProfileDefinesTheReadingScore(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Ana dos Reis Van der Meer', 'Ana dos Reis', ['Van der Meer']],
            ['Iván Espinosa de los Monteros de Simón', 'Iván', ['Espinosa de los Monteros', 'de Simón']],
        ] as [$input, $first, $family]) {
            $r = $parser->analyze($input)->best;
            self::assertSame([$first, $family], [$r->name->getFirstname(), $r->surnames], $input);
            self::assertArrayHasKey((string) $r->profile, $r->profileScores, $input);
            self::assertSame($r->score, $r->profileScores[(string) $r->profile], $input);
            foreach ($r->profileScores as $score) {
                self::assertLessThanOrEqual($r->score, $score, $input);
            }
            self::assertSame(array_sum($r->contributions), $r->score, $input);
        }
    }

    public function testAmbiguousPrefixCanBeReadIndependently(): void
    {
        $analysis = Parser::multilingual()->analyze('Ana Ben Carter');
        self::assertSame(['Ben Carter'], $analysis->best->surnames);
        $given = array_map(static fn($r): string => $r->name->getFirstname(), $analysis->alternatives);
        self::assertContains('Ana Ben', $given);
    }

    public function testShortUnspacedNamesStayAmbiguous(): void
    {
        foreach (['李小龍', '김민수', '山田太郎', '남궁민수'] as $input) {
            $analysis = Parser::multilingual()->analyze($input);
            self::assertTrue($analysis->ambiguous, $input);
            self::assertSame(EvidenceLevel::Competing, $analysis->evidence, $input);
            self::assertNotSame($analysis->best->surnames, $analysis->alternatives[0]->surnames, $input);
        }
    }

    public function testIterationMarkCannotBeginAGivenName(): void
    {
        $analysis = Parser::multilingual()->analyze('佐々木太郎');
        self::assertSame(['佐々木'], $analysis->best->surnames);
        foreach ($analysis->alternatives as $reading) {
            self::assertFalse(str_starts_with($reading->name->getFirstname(), '々'));
        }
    }

    public function testShortRomanizedParticleAlsoAllowsAnIsolatedGivenName(): void
    {
        $analysis = Parser::multilingual()->analyze('Do Yun');
        self::assertSame(['Do Yun'], $analysis->best->surnames);
        self::assertContains('Do Yun', array_map(static fn($r): string => $r->name->getFirstname(), $analysis->alternatives));
    }

    public function testPairedPatronymicEndingsStaySeparateSurnames(): void
    {
        $r = Parser::multilingual()->analyze('Ana Andersson Jónsdóttir')->best;
        self::assertSame(['Andersson', 'Jónsdóttir'], $r->surnames);
    }

    public function testSurnameBoundariesSurviveRenderingChanges(): void
    {
        $parser = Parser::multilingual();
        foreach ([' ', ' y '] as $join) {
            $family = 'Espinosa de los Monteros' . $join . 'de Simón';
            $plain = "Iván $family";
            foreach ([$plain, "$family, Iván", mb_strtoupper($plain), "Dr. $plain, PhD",
                "  Iván\t " . str_replace(' ', '  ', $family)] as $input) {
                $analysis = $parser->analyze($input);
                $best = $analysis->best;
                $this->assertSame('Iván', $best->name->getFirstname(), $input);
                $this->assertSame(['Espinosa de los Monteros', 'de Simón'], $best->surnames, $input);
                $this->assertSame($join === ' ' ? [] : ['y'], $best->connectors, $input);
                $this->assertSame($family, $best->name->getLastname(), $input);
                $this->assertSame($best->name->toArray(), $parser->parse($input)->toArray());
            }
        }
    }

    public function testEquivalentAccentsKeepBoundariesAndInputSpelling(): void
    {
        $parser = Parser::multilingual();
        foreach (['García', "Garci\u{0301}a"] as $surname) {
            $r = $parser->analyze("Jesús $surname López")->best;
            $this->assertSame('Jesús', $r->name->getFirstname());
            $this->assertSame([$surname, 'López'], $r->surnames);
        }
    }

    public function testUnspacedSplitsPreserveEveryCharacter(): void
    {
        $parser = Parser::multilingual();
        foreach ([['一ノ瀬','さくら'], ['김','민수'], ['남궁','민수'], ['김','민수'], ['山田','太郎'], ['五十嵐','太郎'], ['田中','さくら']] as [$family, $given]) {
            $input = $family . $given;
            $analysis = $parser->analyze($input);
            $this->assertSame($family, $analysis->best->name->getLastname());
            $this->assertSame($given, $analysis->best->name->getFirstname());
            $this->assertLessThanOrEqual(4, count($analysis->alternatives));
            foreach ($analysis->alternatives as $reading) {
                $this->assertSame($input, $reading->name->getLastname() . $reading->name->getFirstname());
            }
        }
    }

    public function testAblationDoesNotLeakAcrossCalls(): void
    {
        $parser = Parser::multilingual();
        $input = 'Iván Espinosa de los Monteros de Simón';
        $before = $parser->analyze($input);
        $disabled = $parser->analyze($input, new ScoringWeights([], [Evidence::ShorterSecondPrefix]));
        $this->assertSame(1, $before->scoreGap);
        $this->assertSame(0, $disabled->scoreGap);
        $this->assertNotSame($before->calibrationKey(), $disabled->calibrationKey());
        $this->assertSame($before->calibrationKey(), $parser->analyze($input)->calibrationKey());
    }

    public function testStructuralSignalsAcrossScripts(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['太郎 Vélez de Mendizábal García de la Vega', '太郎', ['Vélez de Mendizábal', 'García de la Vega']],
            ['太郎 García de Paredes De las Casas', '太郎', ['García de Paredes', 'De las Casas']],
            ['Mary Elizabeth do Nascimento y 田中', 'Mary Elizabeth', ['do Nascimento', '田中']],
            ['一ノ瀬 りく', 'りく', ['一ノ瀬']],
            ['一ノ瀬 あおい', 'あおい', ['一ノ瀬']],
            ['梓涵 一ノ瀬', '梓涵', ['一ノ瀬']],
            ['Ana Paes de Barros', 'Ana', ['Paes de Barros']],
            ['Ana de Barros Van der Meer', 'Ana', ['de Barros', 'Van der Meer']],
            ['Marie-Cécile de La Rochefoucauld', 'Marie-Cécile', ['de La Rochefoucauld']],
            ['Jan Kowalski Nowicki', 'Jan', ['Kowalski', 'Nowicki']],
            ['रमेश Sánchez de la Cuesta', 'रमेश', ['Sánchez de la Cuesta']],
            ["Иван Giscard d'Estaing", 'Иван', ["Giscard d'Estaing"]],
            ['João da Silva', 'João', ['da Silva']],
            ['de Barros', '', ['de Barros']],
            ['Van der Meer', '', ['Van der Meer']],
            ['De la Cruz', '', ['De la Cruz']],
            ['von und zu Guttenberg,', '', ['von und zu Guttenberg']],
        ] as [$input, $given, $family]) {
            $r = $parser->analyze($input)->best;
            $this->assertSame([$given, $family], [$r->name->getFirstname(), $r->surnames], $input);
        }
    }

    public function testPortugueseContractionsCanCompleteAnIsolatedGivenName(): void
    {
        $parser = Parser::multilingual();
        foreach (['Maria do Carmo', 'Maria da Luz', 'Maria das Dores', 'Maria dos Anjos'] as $input) {
            $analysis = $parser->analyze($input);
            $this->assertSame($input, $analysis->best->name->getFirstname(), $input);
            $this->assertSame('', $analysis->best->name->getLastname(), $input);
            $this->assertTrue($analysis->ambiguous);
            [$given, $family] = explode(' ', $input, 2);
            $this->assertSame($given, $analysis->alternatives[0]->name->getFirstname());
            $this->assertSame([$family], $analysis->alternatives[0]->surnames);
            $this->assertSame($given, $parser->parse("$family, $given")->getFirstname());
        }
    }

    public function testPortugueseSurnamePrefixesRemainIntact(): void
    {
        $parser = Parser::multilingual();
        foreach (['João da Silva', 'Ana da Silva', 'Ana do Carmo', 'Pedro das Neves', 'Paulo do Nascimento', '静 dos Santos', 'Inês dos Santos'] as $input) {
            [$first, $last] = explode(' ', $input, 2);
            $best = $parser->analyze($input)->best;
            $this->assertSame([$first, [$last]], [$best->name->getFirstname(), $best->surnames], $input);
        }
    }

    public function testLongInputsRemainBounded(): void
    {
        $parser = Parser::multilingual();
        foreach ([8, 24, 25, 50] as $n) {
            $result = $parser->analyze(implode(' ', array_fill(0, $n, 'Alpha')));
            $this->assertLessThanOrEqual(16, count($result->alternatives));
            if ($n > 24) {
                $this->assertSame(EvidenceLevel::Unassessed, $result->evidence);
            }
        }
    }

    /**
     * One observation never earns points twice: when Scorer drops an
     * observation because another covers it, no reading may report both.
     */
    public function testSupersededEvidenceNeverAccompaniesItsWinner(): void
    {
        /** @var array<string, list<string>> $rules */
        $rules = (new \ReflectionClassConstant(Scorer::class, 'SUPERSEDED_BY'))->getValue();
        $parser = Parser::multilingual();
        $inputs = [];
        foreach ([RankingRegressionTest::readings(), StructuralScoringTest::contextualReadings()] as $table) {
            foreach ($table as $row) {
                $inputs[] = $row[0];
            }
        }
        self::assertGreaterThan(50, count($inputs));
        $exercised = 0;
        foreach ($inputs as $input) {
            $analysis = $parser->analyze($input);
            foreach ([$analysis->best, ...$analysis->alternatives] as $reading) {
                $names = array_map(static fn(Evidence $e): string => $e->name, $reading->evidence);
                foreach ($rules as $winner => $losers) {
                    if (in_array($winner, $names, true)) {
                        ++$exercised;
                        self::assertSame([], array_values(array_intersect($losers, $names)), "$input: $winner");
                    }
                }
            }
        }
        // The rule must apply to some reading, or this test proves nothing.
        self::assertGreaterThan(0, $exercised);
    }
}
