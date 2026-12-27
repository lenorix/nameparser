<?php

namespace Iliaal\NameParser\Structure\Signal;

use Iliaal\NameParser\ReadingOrder;
use Iliaal\NameParser\Structure\Boundary;
use Iliaal\NameParser\Structure\Candidate;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Signal;

/**
 * @internal
 */
final class Connector implements Signal
{
    public function detect(Candidate $c): iterable
    {
        if (!in_array(Boundary::BeforeConnector, $c->edges, true) || !in_array(Boundary::AfterConnector, $c->edges, true)) {
            return;
        }
        yield match ($c->order) {
            ReadingOrder::Comma => Evidence::CommaLink,
            ReadingOrder::Undetermined => Evidence::FamilyLink,
            default => Evidence::Link,
        };
    }
}
