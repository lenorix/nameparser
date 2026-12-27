<?php

namespace Iliaal\NameParser\Structure;

use Iliaal\NameParser\Name;
use Iliaal\NameParser\NameConvention;
use Iliaal\NameParser\ReadingOrder;

/**
 * @internal
 */
final readonly class Candidate
{
    /**
     * @var list<Boundary>
     */
    public array $edges;
    public ?int $boundary;
    public ?int $link;
    public bool $natural;
    public int $groups;
    public int $n;

    /**
     * @param list<int> $breaks
     * @param list<string> $families
     */
    public function __construct(
        public Sequence $seq,
        public Mode $mode,
        public bool $iberian,
        public bool $marked,
        public Name $name,
        public ReadingOrder $order,
        public NameConvention $convention,
        public ?int $cut,
        public array $breaks,
        public array $families,
    ) {
        $this->n = count($seq->units);
        $this->link = array_key_first($seq->links);
        $reverse = $order->familyLeads();
        $offset = $cut ?? ($reverse ? $seq->invertedAt : $seq->naturalAt);
        $this->edges = $seq->boundaries($offset ?? ($families !== [] ? 0 : null), $reverse, $breaks);
        $this->boundary = $order === ReadingOrder::GivenFirst && $offset !== null && $offset > 0 && $offset < $this->n ? $offset : null;
        $this->natural = $order === ReadingOrder::GivenFirst && $convention->isNaturalFamily();
        $this->groups = $this->n - ($this->boundary ?? $this->n);
    }

    public function modifier(): ?int
    {
        if (!$this->natural || $this->groups !== 3 || count($this->breaks) !== 1) {
            return null;
        }
        $tail = $this->breaks[0] === $this->n - 1 ? $this->n - 2 : $this->n - 1;
        // The last preposition can open another surname after a pair
        // of unmarked words. Require support for attaching it to the left.
        if ($tail === $this->n - 1 && !$this->seq->supportsModifier($tail)) {
            return null;
        }
        return $this->seq->isPostmodifier($tail) && !$this->seq->prefixed($tail - 1) ? $tail : null;
    }
}
