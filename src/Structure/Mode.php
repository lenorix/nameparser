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
    ) {}
}
