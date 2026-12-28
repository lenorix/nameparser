<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Interpretation;
use Iliaal\NameParser\NameAnalysis;
use Iliaal\NameParser\NameConvention;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Structure\Evidence;
use PHPUnit\Framework\TestCase;

final class RankingDiagnosticTest extends TestCase
{
    public function testEachPartitionOccupiesItsOwnPosition(): void
    {
        // Fix the order explicitly so changes in scoring cannot mask a ranking bug.
        $family = 'Pérez de Ayala Le Blanc';
        $name = Parser::multilingual()->parse("$family, Luis");
        $analysis = new NameAnalysis([
            new Interpretation($name, ['Pérez de Ayala', 'Le Blanc'], [], ReadingOrder::Comma, NameConvention::MultipleSurnames, 1, [], [Evidence::SplitBlock->value => 1], [Evidence::SplitBlock]),
            new Interpretation($name, ['Pérez', 'de Ayala Le Blanc'], [], ReadingOrder::Comma, NameConvention::MultipleSurnames, 1, [], [Evidence::SplitBlock->value => 1], [Evidence::SplitBlock]),
            new Interpretation($name, [$family], [], ReadingOrder::Comma, NameConvention::FamilyBlock, 0, []),
        ]);
        self::assertSame(1, (new RankingDiagnostic($analysis, 'Luis', null, $family))->rank);
        $tie = new RankingDiagnostic($analysis, 'Luis', '', $family, ['Pérez', 'de Ayala Le Blanc']);
        self::assertSame([2, 0, 'tie', 'split'], [$tie->rank, $tie->gap, $tie->failure, $tie->component]);
        $third = new RankingDiagnostic($analysis, 'Luis', '', $family, [$family]);
        self::assertSame([3, 1, ['SplitBlock' => 1]], [$third->rank, $third->gap, $third->difference]);
        $missing = new RankingDiagnostic($analysis, 'Luis', '', $family, []);
        self::assertSame([null, null, null, 'generation'], [$missing->rank, $missing->gap, $missing->difference, $missing->failure]);
    }
}
