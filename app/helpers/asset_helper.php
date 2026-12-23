<?php
declare(strict_types=1);

/**
 * Address of a file under public/assets.
 *
 * Browsers keep these files for a year, so the address carries the
 * version of the site: an update is picked up at once, and between
 * updates nothing is downloaded twice.
 */
function assetUrl(string $path): string
{
    static $version = null;
    if ($version === null) {
        $version = trim((string)@file_get_contents(__DIR__ . '/../../VERSION')) ?: '0';
    }

    return APP_URL . '/assets/' . ltrim($path, '/') . '?v=' . rawurlencode($version);
}

/** 99999 becomes 99,999 and 125000 becomes 1,25,000. */
function indianNumber(int $number): string
{
    $digits = (string)abs($number);
    $last = substr($digits, -3);
    $rest = substr($digits, 0, -3);
    if ($rest !== '') {
        $last = preg_replace('/\B(?=(\d{2})+$)/', ',', $rest) . ',' . $last;
    }

    return ($number < 0 ? '-' : '') . $last;
}
