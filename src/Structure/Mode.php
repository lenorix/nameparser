<?php

namespace Iliaal\NameParser\Structure;

/**
 * Which dictionaries and conventions the parser enables for ranking.
 *
 * @internal
 */
final readonly class Mode
{
    public function __construct(
        public bool $spanish = false,
        public bool $portuguese = false,
        /**
         * The multilingual factory is in use. Enables the script-aware cues.
         */
        public bool $global = false,
        /**
         * Only English and German are configured, as in upstream, and not the
         * multilingual factory. Ranking then keeps upstream's reading of an
         * Iberian particle or a filiation marker.
         */
        public bool $upstream = false,
    ) {}

    /**
     * The same mode for analyze(), which always reports the structural
     * readings. Only parse() keeps upstream's result.
     */
    public function forAnalysis(): self
    {
        return $this->upstream ? new self($this->spanish, $this->portuguese, $this->global) : $this;
    }
}
