<?php

namespace Iliaal\NameParser\Part;

abstract class NamePart extends AbstractPart
{
    private bool $preserveCase = false;

    /**
     * @internal Retain deliberate casing inside a transliterated compound.
     */
    public function preserveCase(): void
    {
        $this->preserveCase = true;
    }

    #[\Override]
    public function normalize(): string
    {
        return $this->preserveCase ? $this->getValue() : $this->camelcase($this->getValue());
    }
}
