<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Calibration;
use Iliaal\NameParser\EvidenceLevel;
use Iliaal\NameParser\Interpretation;
use Iliaal\NameParser\NameAnalysis;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\ScoringWeights;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StructuralScoringTest extends TestCase
{
    /**
     * @return iterable<string,array{string,string,list<string>}>
     */
    public static function contextualReadings(): iterable
    {
        foreach ([
            ['François Dubois d’Angers', 'François', ['Dubois d’Angers']],
            ['Manuel Rodríguez de Alba', 'Manuel', ['Rodríguez de Alba']],
            ['Rui José Alves de Faria', 'Rui José', ['Alves de Faria']],
            ['José de Barros Van der Meer', 'José', ['de Barros', 'Van der Meer']],
            ['Kevin O’Connor dos Santos', 'Kevin', ['O’Connor', 'dos Santos']],
            ['Ana de la Cruz del Río', 'Ana', ['de la Cruz', 'del Río']],
            ['솔 Díaz de la Guardia González de la Peña', '솔', ['Díaz de la Guardia', 'González de la Peña']],
            ['Jean-André García de León Von Stauffenberg', 'Jean-André', ['García de León', 'Von Stauffenberg']],
            ['María de los Ángeles Moreau', 'María de los Ángeles', ['Moreau']],
            ['Sofía de los Ángeles D’Angelo', 'Sofía de los Ángeles', ['D’Angelo']],
            ['Nour El Din O’Neill', 'Nour El Din', ['O’Neill']],
            ['Nour El Din Paes de Barros', 'Nour El Din', ['Paes de Barros']],
            ['William Al Qasimi Spencer-Churchill', 'William', ['Al Qasimi', 'Spencer-Churchill']],
            ['Лев Huang Fu Al Hashimi', 'Лев', ['Huang Fu', 'Al Hashimi']],
            ['Amira Al Masri O’Hara', 'Amira', ['Al Masri', 'O’Hara']],
            ['Maya El Badawī Taylor-Jones', 'Maya', ['El Badawī', 'Taylor-Jones']],
            ['Marie-Agnès de Vries Dong-bang', 'Marie-Agnès', ['de Vries', 'Dong-bang']],
            ['Pierre-Louis de Vries O’Connor', 'Pierre-Louis', ['de Vries', 'O’Connor']],
            ['Yu-Xin Al Shammari Martín-Baró', 'Yu-Xin', ['Al Shammari', 'Martín-Baró']],
            ['Maya al-Hakim', 'Maya', ['al-Hakim']],
            ['João Pedro da Costa', 'João Pedro', ['da Costa']],
            ['Jože das Neves San Segundo', 'Jože', ['das Neves', 'San Segundo']],
            ['Gómez del Río', '', ['Gómez del Río']],
            ['O’Toole', '', ['O’Toole']],
            ['D’Artagnan', 'D’Artagnan', []],
            ['Sara O’Connor Иванова', 'Sara', ['O’Connor', 'Иванова']],
            ['Sara علی رضوی Cohen', 'Sara', ['علی رضوی', 'Cohen']],
            ['LiMing Fan Yang', 'LiMing', ['Fan Yang']],
            ['Aleš Fan Yang 何', 'Aleš', ['Fan Yang', '何']],
        ] as $case) {
            yield $case[0] => $case;
        }
    }

    /**
     * @param list<string> $family
     */
    #[DataProvider('contextualReadings')]
    public function testFirstChoice(string $input, string $given, array $family): void
    {
        $best = Parser::multilingual()->analyze($input)->best;
        self::assertSame([$given, '', implode(' ', $family), $family], [
            $best->name->getFirstname(), $best->name->getMiddlename(), $best->name->getLastname(), $best->surnames,
        ]);
        self::assertSame($best->score, array_sum($best->contributions));
    }

    public function testInitialCapitalCanStillMarkAnIsolatedParticle(): void
    {
        $parser = Parser::multilingual();
        foreach (['De Palma', 'Le Roy', 'Van Gogh'] as $input) {
            [$first, $last] = explode(' ', $input);
            $analysis = $parser->analyze($input);
            self::assertSame([$input], $analysis->best->surnames);
            self::assertSame('', $analysis->best->name->getFirstname());
            self::assertSame($first, $analysis->best->name->getLastnamePrefix());
            self::assertTrue($analysis->ambiguous);
            self::assertSame([$last], $analysis->alternatives[0]->surnames);
            self::assertSame($input, $parser->parse(", $input")->getFirstname());
            $upper = $parser->analyze(strtoupper($input));
            self::assertSame('', $upper->best->name->getFirstname());
            self::assertSame([strtolower($first) . ' ' . $last], $upper->best->surnames);
        }
        self::assertSame('Vincent', $parser->parse('Van Gogh, Vincent')->getFirstname());
        self::assertSame('Ben', $parser->parse('Ben Carter')->getFirstname());
    }

    public function testComplementAfterAFamilyHeadStaysInOneSurname(): void
    {
        $analysis = Parser::multilingual()->analyze('Gabriela Moreau d’Anjou');
        self::assertSame(['Gabriela', ['Moreau d’Anjou']], [$analysis->best->name->getFirstname(), $analysis->best->surnames]);
        self::assertTrue($analysis->ambiguous);
        self::assertContains(['Gabriela', ['Moreau', 'd’Anjou']], self::splits($analysis));
    }

    public function testEvidenceForAnEarlierFamilyBoundaryCanBeRemovedIndependently(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Maša O’Neill Šušteršič', Evidence::FamilyAffix],
            ['Lucía García Muñoz', Evidence::Hiatus],
            ['Marta Pereira da Silva von Neumann', Evidence::SeparatePrefix],
        ] as [$input, $fact]) {
            $analysis = $parser->analyze($input);
            self::assertContains($fact, $analysis->best->evidence, $input);
            self::assertSame(1, $analysis->scoreGap, $input);
            self::assertTrue($analysis->ambiguous, $input);
            $without = $parser->analyze($input, new ScoringWeights([], [$fact]));
            self::assertSame(0, $without->scoreGap, $input);
            self::assertSame($analysis->alternatives[0]->surnames, $without->best->surnames, $input);
        }
    }

    public function testSupportedCompoundsKeepTheirAlternativeWithoutAContradictoryPenalty(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Günther Ali Zadeh', Evidence::DescentSuffix, ['Ali Zadeh'], ['Ali', 'Zadeh']],
            ['Si-woo Espírito Santo dos Santos', Evidence::PostposedAdjective, ['Espírito Santo', 'dos Santos'], ['Espírito Santo dos Santos']],
        ] as [$input, $fact, $expected, $other]) {
            $analysis = $parser->analyze($input);
            self::assertSame($expected, $analysis->best->surnames);
            self::assertContains($fact, $analysis->best->evidence);
            self::assertNotContains(Evidence::Detached, $analysis->best->evidence);
            self::assertNotContains(Evidence::Compound, $analysis->best->evidence);
            self::assertContains([$analysis->best->name->getFirstname(), $other], self::splits($analysis));
        }
    }

    public function testModifierInPairResolvesOnlyASupportedCut(): void
    {
        $parser = Parser::multilingual();
        $input = 'Pérez de Ayala Le Blanc, Luis María';
        $analysis = $parser->analyze($input);
        self::assertSame(['Pérez de Ayala', 'Le Blanc'], $analysis->best->surnames);
        self::assertSame(['Pérez', 'de Ayala Le Blanc'], $analysis->alternatives[0]->surnames);
        self::assertSame(['ModifierInPair' => 1], $analysis->best->difference($analysis->alternatives[0]));
        self::assertTrue($analysis->ambiguous);
        $without = $parser->analyze($input, new ScoringWeights([], [Evidence::ModifierInPair]));
        self::assertSame(0, $without->scoreGap);

        // A plausible modifier alone, or a comma alone, is insufficient.
        foreach (['Mateo Pérez de Ayala Le Blanc', 'García de Vila Le Blanc, Ana'] as $unmarked) {
            $result = $parser->analyze($unmarked);
            foreach ([$result->best, ...$result->alternatives] as $reading) {
                self::assertNotContains(Evidence::ModifierInPair, $reading->evidence, $unmarked);
            }
        }
        $parallel = $parser->analyze('Pérez de Guzmán González de la Peña, Luis')->best;
        self::assertContains(Evidence::ParallelModifiers, $parallel->evidence);
        self::assertNotContains(Evidence::ModifierInPair, $parallel->evidence);
    }

    public function testMarkedHeadSeparatesALaterSurnameInAnotherScript(): void
    {
        $analysis = Parser::multilingual()->analyze('Sofía de los Ángeles O’Connell 王');
        self::assertSame(['Sofía de los Ángeles', ['O’Connell', '王']], [$analysis->best->name->getFirstname(), $analysis->best->surnames]);
        self::assertContains(['Sofía de los Ángeles', ['O’Connell 王']], self::splits($analysis));
    }

    public function testGivenHyphenDoesNotJoinTwoIndependentlyMarkedSurnames(): void
    {
        $parser = Parser::multilingual();
        $analysis = $parser->analyze('Sung-min Jones-Smith von Neumann');
        self::assertSame(['Jones-Smith', 'von Neumann'], $analysis->best->surnames);
        self::assertSame(['Jones-Smith von Neumann'], $analysis->alternatives[0]->surnames);
        self::assertNotContains(Evidence::HyphenCompound, $analysis->alternatives[0]->evidence);
        self::assertTrue($analysis->ambiguous);
        self::assertSame(['Moreau de la Fontaine'], $parser->analyze('Jean-Paul Moreau de la Fontaine')->best->surnames);
    }

    public function testScriptChangeSeparatesSurnamesInsteadOfJoiningThem(): void
    {
        $analysis = Parser::multilingual()->analyze('Yuna 한수민 Müller');
        self::assertSame(['Yuna', ['한수민', 'Müller']], [$analysis->best->name->getFirstname(), $analysis->best->surnames]);
        self::assertContains(['Yuna', ['한수민 Müller']], self::splits($analysis));
    }

    public function testSyllablesAloneDoNotDetermineAGivenFamilyBoundary(): void
    {
        $analysis = Parser::multilingual()->analyze('Li Fan Yang');
        self::assertTrue($analysis->ambiguous);
        self::assertSame(EvidenceLevel::Competing, $analysis->evidence);
        self::assertContains(['Li', ['Fan', 'Yang']], self::splits($analysis));
        self::assertContains(['Li', ['Fan Yang']], self::splits($analysis));
    }

    /**
     * Every reading of the analysis as [given name, surnames], best first.
     *
     * @return list<array{string, list<string>}>
     */
    private static function splits(NameAnalysis $analysis): array
    {
        return array_map(
            static fn(Interpretation $r): array => [$r->name->getFirstname(), $r->surnames],
            [$analysis->best, ...$analysis->alternatives],
        );
    }

    public function testCalibrationSeparatesStructurallyDifferentCloseCalls(): void
    {
        $parser = Parser::multilingual();
        $short = $parser->analyze('李明华');
        $extended = $parser->analyze('山田太郎');
        self::assertSame($short->scoreGap, $extended->scoreGap);
        self::assertNotSame($short->calibrationKey(), $extended->calibrationKey());
        $counts = new Calibration([$extended->calibrationKey() => ['total' => 100, 'correct' => 98]]);
        self::assertNull($counts->estimate($short));
        self::assertNotNull($counts->estimate($parser->analyze('田中太郎')));
        self::assertNotSame($parser->analyze('O’Toole')->calibrationKey(), $parser->analyze('O’Toole,')->calibrationKey());
    }
}
