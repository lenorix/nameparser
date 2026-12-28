<?php

namespace Iliaal\NameParser;

use Iliaal\NameParser\Structure\Boundary;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\WordShape;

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
    private string $calibrationKey;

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
        // Snapshot the grouping before a caller can edit a reading's Name.
        $margin = match (true) {
            $this->scoreGap === null => 'only',
            $this->scoreGap === 0 => 'tie',
            $this->hasSeveralCloseDivisions() => 'crowded',
            $this->scoreGap <= 2 => 'close',
            default => 'clear',
        };
        $tail = $this->contestedFamilyTail();
        $decision = $tail === null ? $best->convention->value : 'family-boundary';
        $this->calibrationKey = implode('/', ['v4', $decision, $this->evidence->value, $margin, $tail ?? $this->structure()]);
    }

    public function calibrationKey(): string
    {
        return $this->calibrationKey;
    }

    private function hasSeveralCloseDivisions(): bool
    {
        if ($this->closeAlternatives < 2) {
            return false;
        }
        // The mapped and structural readings can differ just in the case
        // of a particle. They still propose the same division of the input.
        $division = static fn(Interpretation $reading): array => array_map(mb_strtolower(...), [
            $reading->name->getFirstname(),
            $reading->name->getMiddlename(),
            $reading->name->getPatronymic(),
            $reading->name->getLastname(),
            ...$reading->surnames,
        ]);
        $first = $division($this->alternatives[0]);
        for ($i = 1; $i < $this->closeAlternatives; ++$i) {
            if ($division($this->alternatives[$i]) !== $first) {
                return true;
            }
        }

        return false;
    }

    // A weak tie-break can reverse these two readings without changing
    // the available evidence about the final word. Calibrate the decision
    // across both winners, not just the cases where the hint fired.
    private function contestedFamilyTail(): ?string
    {
        if ($this->scoreGap !== 0) {
            return null;
        }
        $single = $this->best;
        $earlier = $this->alternatives[0];
        if ($single->boundaries === [Boundary::GivenFamily, Boundary::BetweenSurnames]) {
            [$single, $earlier] = [$earlier, $single];
        }
        // The earlier cut may start either two surnames or one compound.
        if ($single->boundaries !== [Boundary::GivenBlock, Boundary::GivenFamily]
            || ($earlier->boundaries[0] ?? null) !== Boundary::GivenFamily) {
            return null;
        }

        $tail = mb_strtolower($single->name->getLastname());
        if (WordShape::hyphenated($tail)) {
            $stem = preg_split('/[-‐‑]/u', $tail, 2)[0] ?? '';
            return WordShape::patronymicEnding($stem) ? 'patronymic-tail' : 'hyphenated-tail';
        }

        return WordShape::familyAffix($tail) ? 'affixed-tail' : 'plain-tail';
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
            $family = $best->name->getLastname();
            $given = $best->name->getFirstname();
            if (WordShape::script($family) !== WordShape::script($given)) {
                return 'script-transition';
            }
            $length = preg_match_all('/\X/u', $family . $given);
            return $length === 3 ? 'short' : 'extended';
        }
        if ($best->convention === NameConvention::Partial) {
            return match (true) {
                in_array(Evidence::EmptyField, $facts, true) => 'delimited',
                in_array(Evidence::ArticleGiven, $facts, true)
                    || in_array(Evidence::ContractedGiven, $facts, true)
                    || in_array(Evidence::ArticleCompound, $facts, true) => 'given-phrase',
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
