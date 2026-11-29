<?php

declare(strict_types=1);

namespace PdfBench;

final class Stats
{
    /** @param list<float> $values The middle value, or the mean of the two middle values; NAN for none. */
    public static function median(array $values): float
    {
        if ($values === []) {
            return NAN;
        }
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    /**
     * Nearest-rank percentile; NAN for no values.
     *
     * @param list<float> $values
     */
    public static function percentile(array $values, int $percent): float
    {
        if ($values === []) {
            return NAN;
        }
        sort($values);
        $rank = (int) ceil($percent / 100 * count($values));

        return $values[max(0, $rank - 1)];
    }

    /** @param list<float> $values */
    public static function min(array $values): float
    {
        return $values === [] ? NAN : min($values);
    }

    /** @param list<float> $values */
    public static function max(array $values): float
    {
        return $values === [] ? NAN : max($values);
    }
}
