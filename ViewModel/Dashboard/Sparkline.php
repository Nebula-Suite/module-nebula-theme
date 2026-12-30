<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Dashboard;

/**
 * Draws a row of values as an SVG path, on a scale from zero to the highest value.
 */
class Sparkline
{
    public const WIDTH = 100;
    public const HEIGHT = 24;
    /** Keeps half the line's width inside the picture at the top and the bottom. */
    private const PADDING = 2;

    /**
     * @param list<float|null> $values Null leaves a gap. A value between two gaps becomes a dot.
     * @return string The `d` attribute, empty with fewer than two values or nothing but gaps.
     */
    public function path(array $values): string
    {
        $known = array_filter($values, static fn (?float $value): bool => $value !== null);
        if (count($values) < 2 || $known === []) {
            return '';
        }

        $peak = max($known);
        $step = self::WIDTH / (count($values) - 1);
        $path = '';
        $previous = null;
        foreach ($values as $i => $value) {
            if ($value !== null) {
                $share = $peak > 0.0 ? max(0.0, $value) / $peak : 0.0;
                $y = self::HEIGHT - self::PADDING - $share * (self::HEIGHT - 2 * self::PADDING);
                $point = round($i * $step, 2) . ' ' . round($y, 2);
                $isDot = $previous === null && ($values[$i + 1] ?? null) === null;
                $path .= ($previous === null ? 'M' : 'L') . $point . ($isDot ? 'h0' : '');
            }
            $previous = $value;
        }

        return $path;
    }
}
