<?php
declare(strict_types=1);

/** Small pieces the report is built from. Every one returns safe HTML. */

function rh(mixed $text): string
{
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

/** 1234567 as 12,34,567 */
function rnum(int|float|string $n): string
{
    $n = (string)(int)$n;
    $last = substr($n, -3);
    $rest = substr($n, 0, -3);
    return $rest === '' || $rest === '-' ? $rest . $last : preg_replace('~\B(?=(\d{2})+$)~', ',', $rest) . ',' . $last;
}

function rpercent(int|float $part, int|float $whole): string
{
    return $whole > 0 ? round($part / $whole * 100) . '%' : '–';
}

/** Up or down against the period before. Nothing to compare: nothing shown. */
function rchange(int $now, ?int $before, bool $moreIsGood = true): string
{
    if ($before === null || ($before === 0 && $now === 0)) {
        return '';
    }
    if ($before === $now) {
        return '<span class="chg">same as before</span>';
    }
    $up = $now > $before;
    $size = $before === 0 ? 'was 0' : abs((int)round(($now - $before) / $before * 100)) . '% (was ' . rnum($before) . ')';
    return '<span class="chg ' . ($up === $moreIsGood ? 'good' : 'bad') . '">' . ($up ? '▲' : '▼') . ' ' . $size . '</span>';
}

/** A bar for a table cell, as long as its share of the largest value. */
function rbar(int|float $value, int|float $largest): string
{
    return '<span class="bar"><i style="width:' . ($largest > 0 ? round($value / $largest * 100, 1) : 0) . '%"></i></span>';
}

/**
 * A column chart of one figure.
 *
 * @param array<int|string,array{label:string,value:int,tip:string}> $points
 */
function rcolumns(string $title, array $points): string
{
    $points = array_values($points);
    $largest = max(1, 0, ...array_column($points, 'value'));
    $magnitude = 10 ** max(0, strlen((string)$largest) - 1);
    foreach ([1, 2, 5, 10] as $m) {
        if ($m * $magnitude >= $largest) {
            break;
        }
    }
    $top = $m * $magnitude;

    $count = count($points);
    $every = max(1, (int)ceil($count / 7));
    $bars = $labels = '';
    foreach ($points as $i => $p) {
        $bars .= '<span class="col" tabindex="0" data-tip="' . rh($p['tip']) . '"><i style="height:' . round($p['value'] / $top * 100, 1) . '%"></i></span>';
        if ($i % $every === 0) {
            $labels .= '<span style="left:' . round(($i + .5) / $count * 100, 2) . '%">' . rh($p['label']) . '</span>';
        }
    }
    return '<figure class="chart"><figcaption>' . rh($title) . '</figcaption><div class="plot"><span class="top">' . rnum($top)
        . '</span><div class="cols">' . $bars . '</div></div><div class="axis">' . $labels . '</div></figure>';
}
