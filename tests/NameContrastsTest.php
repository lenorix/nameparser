<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Calibration;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\ScoringWeights;
use PHPUnit\Framework\TestCase;
use Tests\Iliaal\NameParser\Fixtures\NameContrasts;

final class NameContrastsTest extends TestCase
{
    public function testTheSameTextCanCarryTwoIncompatibleLabels(): void
    {
        $labels = [];
        foreach (NameContrasts::groups() as $rows) {
            foreach ($rows as [$input, $given, , , $surnames]) {
                $labels[$input][] = [$given, $surnames];
            }
        }
        self::assertSame([
            ['Juan Martín', ['Sanz']],
            ['Juan', ['Martín', 'Sanz']],
        ], $labels['Juan Martín Sanz']);
        self::assertSame([
            ['María del Valle', []],
            ['María', ['del Valle']],
        ], $labels['María del Valle']);
        self::assertContains(['Lucía', ['Martín', 'Sanz']], $labels['Lucía Martín Sanz']);
        self::assertContains(['Lucía', ['Del Castillo']], $labels['Lucía Del Castillo']);
    }

    public function testExplicitDivisionsRecoverTheLabelOnTheFirstReading(): void
    {
        $parser = Parser::multilingual();
        foreach (NameContrasts::groups() as $label => $rows) {
            foreach ($rows as [, $given, , $family, $surnames]) {
                $input = count($surnames) === 2 ? "$given $surnames[0] y $surnames[1]" : "$family, $given";
                $analysis = $parser->analyze($input);
                $best = $analysis->best;
                // A comma marks the given/family boundary, but cannot specify
                // the internal division of an unmarked multiword family.
                if ($label === 'romanized compound surname') {
                    self::assertSame([$given, '', $family], [$best->name->getFirstname(), $best->name->getMiddlename(), $best->name->getLastname()], $input);
                    self::assertTrue($analysis->ambiguous, $input);
                    continue;
                }
                self::assertSame(
                    [$given, '', $surnames, count($surnames) === 2 ? ['y'] : []],
                    [$best->name->getFirstname(), $best->name->getMiddlename(), $best->surnames, $best->connectors],
                    $input,
                );
            }
        }
    }

    public function testSupportedReadingsDoNotNeedAnExplicitBoundary(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['María del Mar', 'María del Mar', []],
            ['María del Carmen', 'María del Carmen', []],
            ['Ana Del Castillo', 'Ana', ['Del Castillo']],
            ['Lucía Pérez Sanz', 'Lucía', ['Pérez', 'Sanz']],
            ['Lucía García López', 'Lucía', ['García', 'López']],
            ['José Joaquín Sanz', 'José Joaquín', ['Sanz']],
        ] as [$input, $given, $surnames]) {
            $best = $parser->analyze($input)->best;
            self::assertSame([$given, '', $surnames], [$best->name->getFirstname(), $best->name->getMiddlename(), $best->surnames], $input);
        }
    }

    public function testTiesUseSeparateCountsForMarkedAndUnmarkedFamilyTails(): void
    {
        $parser = Parser::multilingual();
        $plain = $parser->analyze('Lucía Martín Sanz');
        $marked = $parser->analyze('Daniela Castro Martínez-Bordiú');
        self::assertSame(0, $plain->scoreGap);
        self::assertSame(0, $marked->scoreGap);
        self::assertTrue($plain->ambiguous);
        self::assertNotSame($plain->calibrationKey(), $marked->calibrationKey());
        $calibration = new Calibration([$plain->calibrationKey() => ['correct' => 17, 'total' => 40]]);
        self::assertNull($calibration->estimate($marked));
        self::assertSame(17 / 40, $calibration->estimate($parser->analyze('Clara Espín Pérez'))['probability'] ?? null);
        self::assertSame(17 / 40, $calibration->estimate($parser->analyze('Juan Martín Sanz'))['probability'] ?? null);
        self::assertSame(
            $parser->analyze("Juan Martín D'Ormesson")->calibrationKey(),
            $parser->analyze("Xiao-Yu Al-Harbi D'Ormesson")->calibrationKey(),
        );
    }

    public function testFamilyShapeOnlyChangesTheOrderOfTiedReadings(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Lucía', 'Martín', 'Sanz', Evidence::CompactFamilyHead],
            ['Clara', 'Espín', 'Pérez', Evidence::CompactFamilyHead],
            ['Daniela', 'Castro', 'Martínez-Bordiú', Evidence::CompactFamilyHead],
            ['Marta', 'Sancho', 'Muñoz', Evidence::CompactFamilyHead],
            ['Alba', 'Sáenz', 'Pérez', Evidence::PairedZEndings],
            ['Elena', 'Cardenas', 'Brown', Evidence::UnaccentedPlural],
            ['Marta', 'Carreras', 'Vidal', Evidence::UnaccentedPlural],
        ] as [$given, $left, $right, $cue]) {
            $input = "$given $left $right";
            foreach ([$input, mb_strtoupper($input), mb_strtolower($input)] as $source) {
                $analysis = $parser->analyze($source);
                $best = $analysis->best;
                self::assertSame([$given, '', [$left, $right]], [$best->name->getFirstname(), $best->name->getMiddlename(), $best->surnames], $source);
                self::assertSame($best->name->toArray(), $parser->parse($source)->toArray(), $source);
                self::assertTrue($analysis->ambiguous, $source);
                self::assertSame(0, $analysis->scoreGap, $source);
                self::assertSame(0, $best->contributions[$cue->value], $source);
                $other = $analysis->alternatives[0];
                self::assertSame(["$given $left", [$right]], [$other->name->getFirstname(), $other->surnames], $source);
                $without = $parser->analyze($source, new ScoringWeights(excluded: [$cue]));
                self::assertSame($other->surnames, $without->best->surnames, $source);
                self::assertSame($without->best->score, $best->score, $source);
            }
        }
    }

    public function testSimilarEndingsDoNotBreakCompoundGivenNames(): void
    {
        $parser = Parser::multilingual();
        foreach ([
            ['Juan Martín', 'Sanz'], ['José Agustín', 'Sanz'], ['Lucía Jazmín', 'Sanz'],
            ['María Candelas', 'Brown'], ['Luca Nicolas', 'Brown'], ['Jean Nicolas', 'Petit'],
            ['Karl Heinz', 'López'], ['Alaa Eddin', 'Sanz'], ['Ana Cristo', 'Martínez-Bordiú'],
            ['Ana Consuelo', 'Martínez-Bordiú'], ['Maria João', 'Martínez-Bordiú'],
            ['José Alejandro', 'Martínez-Bordiú'], ['Juan Pedro', 'Martínez-Bordiú'],
        ] as [$given, $surname]) {
            $input = "$given $surname";
            $best = $parser->analyze($input)->best;
            self::assertSame([$given, [$surname]], [$best->name->getFirstname(), $best->surnames], $input);
        }
    }

    public function testCaseVariantsOfOneDivisionDoNotInflateTheCompetition(): void
    {
        $parser = Parser::multilingual();
        foreach (['Lucía del Castillo', 'María del Mar', 'Sofía de la Torre'] as $input) {
            $key = $parser->analyze($input)->calibrationKey();
            foreach ([mb_strtoupper($input), mb_strtolower($input), mb_convert_case($input, MB_CASE_TITLE)] as $variant) {
                self::assertSame($key, $parser->analyze($variant)->calibrationKey(), $variant);
            }
        }
    }

    public function testCalibrationDistinguishesStrongAndWeakBoundaries(): void
    {
        $parser = Parser::multilingual();
        $generic = $parser->analyze('Daniela Castro Taylor-Jones');
        $patronymic = $parser->analyze('Daniela Castro Martínez-Bordiú');
        self::assertSame(0, $generic->scoreGap);
        self::assertSame(0, $patronymic->scoreGap);
        self::assertNotSame($generic->calibrationKey(), $patronymic->calibrationKey());
        self::assertNotSame($parser->analyze('田中さき')->calibrationKey(), $parser->analyze('田中太郎')->calibrationKey());
    }

    public function testCalibrationKeepsTheOriginalDivisionWhenAConsumerEditsAName(): void
    {
        $analysis = Parser::multilingual()->analyze('Lucía Del Castillo');
        $key = $analysis->calibrationKey();
        $analysis->alternatives[0]->name->setParts([]);
        self::assertSame($key, $analysis->calibrationKey());
    }
}
