<?php

namespace Iliaal\NameParser\Structure;

/**
 * Enumerate at most three internal cuts. A cut is always between complete
 * particle units. Conjunctions already supply their own boundary.
 *
 * @internal
 */
final class FamilyPartitions
{
    /**
     * @return iterable<list<int>>
     */
    public static function pairs(int $start, int $end): iterable
    {
        if ($end - $start < 3 || $end - $start > 4) {
            return;
        }
        for ($i = $start + 1; $i < $end; ++$i) {
            yield [$i];
        }
    }

    public static function supported(Sequence $s, int $start, int $end, int $split): bool
    {
        if ($s->prefixed($split) || $s->changesScript($split)) {
            return true;
        }
        foreach ([$start, $split] as $i) {
            if ($i + 1 < ($i === $start ? $split : $end) && $s->supportsModifier($i + 1)) {
                return true;
            }
        }
        return false;
    }
}
