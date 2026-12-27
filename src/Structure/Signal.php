<?php

namespace Iliaal\NameParser\Structure;

interface Signal
{
    /**
     * @return iterable<Evidence>
     */
    public function detect(Candidate $c): iterable;
}
