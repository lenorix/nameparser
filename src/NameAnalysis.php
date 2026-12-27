<?php

namespace Iliaal\NameParser;

use Iliaal\NameParser\Structure\Boundary;
use Iliaal\NameParser\Structure\Evidence;

final readonly class NameAnalysis
{
    public Interpretation $best;

    /**
     * @var list<Interpretation>
     */
    public array $alternatives;

    public bool $ambiguous;

    /**
     * @var list<string>
     */
    public array $notes;

    public EvidenceLevel $evidence;
    public ?int $scoreGap;
    public int $closeAlternatives;
    private string $structure;

    /**
     * @param non-empty-list<Interpretation> $ranked
     */
    public function __construct(array $ranked)
    {
        $best = $this->best = $ranked[0];
        $this->alternatives = array_slice($ranked, 1);
        $advisory = $best->name->getConfidence();
        $gap = $this->scoreGap = isset($ranked[1]) ? $best->score - $ranked[1]->score : null;
        $this->closeAlternatives = count(array_filter(
            $this->alternatives,
            static fn(Interpretation $r): bool => $best->score - $r->score <= 2
        ));
        $notes = $advisory['notes'];
        $this->evidence = match (true) {
            $best->convention === NameConvention::Unassessed => EvidenceLevel::Unassessed,
            $advisory['ambiguous'] => EvidenceLevel::LexicalConflict,
            $best->order === ReadingOrder::Undetermined => EvidenceLevel::Incomplete,
            $gap !== null && $gap <= 2 => EvidenceLevel::Competing,
            $best->order === ReadingOrder::Comma || $best->order === ReadingOrder::Specified => EvidenceLevel::Explicit,
            $best->connectors !== [] => EvidenceLevel::Linked,
            default => EvidenceLevel::Inferred,
        };
        $this->ambiguous = $this->evidence->isAmbiguous();
        $note = $this->evidence->note();
        if ($note !== null) {
            $notes[] = $note;
        }
        $this->notes = $notes;
        $this->structure = $this->structure();
    }

    public function calibrationKey(): string
    {
        $margin = match (true) {
            $this->scoreGap === null => 'only',
            $this->scoreGap === 0 => 'tie',
            $this->closeAlternatives > 1 => 'crowded',
            $this->scoreGap <= 2 => 'close',
            default => 'clear',
        };
        return implode('/', ['v4', $this->best->convention->value, $this->evidence->value, $margin, $this->structure]);
    }

    // Use only observable structure, never the spelling or the originating
    // test pattern. A large margin in one group need not transfer to another.
    private function structure(): string
    {
        $best = $this->best;
        if ($best->order === ReadingOrder::Specified || $best->order === ReadingOrder::Comma) {
            return $best->order->value;
        }
        $facts = $best->evidence;
        $edges = $best->boundaries;
        if ($best->convention === NameConvention::Unspaced) {
            $length = preg_match_all('/\X/u', $best->name->getLastname() . $best->name->getFirstname());
            return $length === 3 ? 'short' : 'extended';
        }
        if ($best->convention === NameConvention::Partial) {
            return match (true) {
                in_array(Evidence::EmptyField, $facts, true) => 'delimited',
                $best->surnames !== [] => 'family-only',
                $edges === [] => 'single',
                default => 'given-only',
            };
        }
        if (in_array(Evidence::UnmarkedAsianOrder, $facts, true)) {
            $family = preg_match_all('/\X/u', $best->name->getLastname());
            $given = preg_match_all('/\X/u', $best->name->getFirstname());
            return $family < $given ? 'short-leading' : 'shared-script';
        }
        return match (true) {
            count($best->surnames) > 2 => 'series',
            // A script change can mark either the first or the second
            // surname. A preceding multiword block leaves both options.
            in_array(Evidence::Script, $facts, true) && in_array(Boundary::GivenBlock, $edges, true) => 'mixed-given',
            in_array(Evidence::Script, $facts, true) && in_array(Boundary::ParticleHead, $edges, true) => 'mixed-prefix',
            in_array(Evidence::InternalModifier, $facts, true) => 'inferred-modifier',
            in_array(Boundary::InsideSurname, $edges, true) => 'internal',
            in_array(Boundary::ParticleHead, $edges, true) => 'prefixed',
            in_array(Evidence::Script, $facts, true) => 'script-change',
            in_array(Boundary::GivenBlock, $edges, true) => 'multi-given',
            default => 'plain',
        };
    }
}
