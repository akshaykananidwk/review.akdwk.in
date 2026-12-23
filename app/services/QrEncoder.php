<?php
declare(strict_types=1);

/**
 * Makes a QR code on this server (ISO/IEC 18004, byte mode, level M,
 * versions 1 to 10, which is room for 213 characters).
 *
 * QR images used to be fetched from a service on the internet. A new
 * business could not finish signing up while that service was slow or
 * down, and every review link was handed to a stranger.
 */
final class QrEncoder
{
    private const MAX_VERSION = 10;
    /** Level M, by version: error-correction bytes per block, and blocks. */
    private const ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
    private const BLOCKS = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];
    private const LEVEL_M_BITS = 0;

    private int $size;
    /** @var array<int,array<int,bool>> */
    private array $dark = [];
    /** @var array<int,array<int,bool>> modules that are not data */
    private array $fixed = [];

    private function __construct(private int $version)
    {
        $this->size = $version * 4 + 17;
        $this->dark = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->fixed = $this->dark;
    }

    /**
     * @return list<list<bool>> rows of modules, true = dark, without a quiet zone
     */
    public static function matrix(string $text): array
    {
        $length = strlen($text);
        for ($version = 1; $version <= self::MAX_VERSION; $version++) {
            $capacityBits = self::dataBytes($version) * 8;
            $countBits = $version < 10 ? 8 : 16;
            if (4 + $countBits + $length * 8 <= $capacityBits) {
                $qr = new self($version);
                $qr->drawFixedPatterns();
                $qr->drawData(self::withErrorCorrection(self::encode($text, $countBits, $capacityBits), $version));
                $qr->applyBestMask();
                return array_map('array_values', $qr->dark);
            }
        }
        throw new InvalidArgumentException('Text is too long for a QR code: ' . $length . ' bytes.');
    }

    /** Write a square black and white PNG. */
    public static function png(string $text, string $file, int $pixels = 600): void
    {
        $matrix = self::matrix($text);
        $count = count($matrix);
        $scale = max(1, intdiv($pixels - 2, $count));
        $margin = intdiv($pixels - $count * $scale, 2);

        $image = imagecreate($pixels, $pixels);
        if ($image === false) {
            throw new RuntimeException('Could not create the QR image.');
        }
        imagecolorallocate($image, 255, 255, 255); // the first colour is the background
        $black = imagecolorallocate($image, 0, 0, 0);
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $isDark) {
                if ($isDark) {
                    $left = $margin + $x * $scale;
                    $top = $margin + $y * $scale;
                    imagefilledrectangle($image, $left, $top, $left + $scale - 1, $top + $scale - 1, $black);
                }
            }
        }
        if (!imagepng($image, $file, 9)) {
            throw new RuntimeException('Could not write the QR image.');
        }
    }

    // ------------------------------------------------------------------
    // Data
    // ------------------------------------------------------------------

    /** Bytes in the whole symbol, data and error correction together. */
    private static function rawBytes(int $version): int
    {
        $bits = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $align = intdiv($version, 7) + 2;
            $bits -= (25 * $align - 10) * $align - 55;
            if ($version >= 7) {
                $bits -= 36;
            }
        }
        return intdiv($bits, 8);
    }

    private static function dataBytes(int $version): int
    {
        return self::rawBytes($version) - self::ECC_PER_BLOCK[$version] * self::BLOCKS[$version];
    }

    /** @return list<int> */
    private static function encode(string $text, int $countBits, int $capacityBits): array
    {
        $bits = '0100' . str_pad(decbin(strlen($text)), $countBits, '0', STR_PAD_LEFT);
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $capacityBits - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $bytes = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($bytes) < intdiv($capacityBits, 8); $pad ^= 0xEC ^ 0x11) {
            $bytes[] = $pad;
        }
        return $bytes;
    }

    /**
     * Split into blocks, add Reed-Solomon bytes to each, interleave.
     *
     * @param list<int> $data
     * @return list<int>
     */
    private static function withErrorCorrection(array $data, int $version): array
    {
        $blocks = self::BLOCKS[$version];
        $eccLength = self::ECC_PER_BLOCK[$version];
        $raw = self::rawBytes($version);
        $shortBlocks = $blocks - $raw % $blocks;
        $shortData = intdiv($raw, $blocks) - $eccLength;

        $generator = self::generator($eccLength);
        $dataBlocks = [];
        $eccBlocks = [];
        for ($i = 0, $at = 0; $i < $blocks; $i++) {
            $length = $shortData + ($i < $shortBlocks ? 0 : 1);
            $dataBlocks[] = $block = array_slice($data, $at, $length);
            $eccBlocks[] = self::remainder($block, $generator);
            $at += $length;
        }

        $out = [];
        for ($i = 0; $i <= $shortData; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $out[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $eccLength; $i++) {
            foreach ($eccBlocks as $block) {
                $out[] = $block[$i];
            }
        }
        return $out;
    }

    private static function multiply(int $a, int $b): int
    {
        $product = 0;
        for ($i = 7; $i >= 0; $i--) {
            $product = ($product << 1) ^ (($product >> 7) * 0x11D);
            $product ^= (($b >> $i) & 1) * $a;
        }
        return $product & 0xFF;
    }

    /** @return list<int> */
    private static function generator(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        for ($i = 0, $root = 1; $i < $degree; $i++, $root = self::multiply($root, 2)) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::multiply($result[$j], $root) ^ ($result[$j + 1] ?? 0);
            }
        }
        return $result;
    }

    /**
     * @param list<int> $data
     * @param list<int> $generator
     * @return list<int>
     */
    private static function remainder(array $data, array $generator): array
    {
        $result = array_fill(0, count($generator), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($generator as $i => $coefficient) {
                $result[$i] ^= self::multiply($coefficient, $factor);
            }
        }
        return $result;
    }

    // ------------------------------------------------------------------
    // Drawing
    // ------------------------------------------------------------------

    private function set(int $x, int $y, bool $dark): void
    {
        $this->dark[$y][$x] = $dark;
        $this->fixed[$y][$x] = true;
    }

    private function drawFixedPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$this->size - 4, 3], [3, $this->size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                        $distance = max(abs($dx), abs($dy));
                        $this->set($x, $y, $distance !== 2 && $distance !== 4);
                    }
                }
            }
        }

        $positions = $this->alignmentPositions();
        $last = count($positions) - 1;
        foreach ($positions as $i => $cy) {
            foreach ($positions as $j => $cx) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue; // a finder pattern is there
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }

        $this->drawFormat(0); // reserves the place; the real mask comes later
        if ($this->version >= 7) {
            $rest = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $rest = ($rest << 1) ^ (($rest >> 11) * 0x1F25);
            }
            $bits = $this->version << 12 | $rest;
            for ($i = 0; $i < 18; $i++) {
                $a = $this->size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $isDark = (($bits >> $i) & 1) === 1;
                $this->set($a, $b, $isDark);
                $this->set($b, $a, $isDark);
            }
        }
    }

    /** @return list<int> */
    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $count = intdiv($this->version, 7) + 2;
        $step = intdiv($this->version * 4 + $count * 2 + 1, $count * 2 - 2) * 2;
        $positions = [];
        for ($i = 0, $at = $this->size - 7; $i < $count - 1; $i++, $at -= $step) {
            array_unshift($positions, $at);
        }
        return [6, ...$positions];
    }

    private function drawFormat(int $mask): void
    {
        $data = self::LEVEL_M_BITS << 3 | $mask;
        $rest = $data;
        for ($i = 0; $i < 10; $i++) {
            $rest = ($rest << 1) ^ (($rest >> 9) * 0x537);
        }
        $bits = ($data << 10 | $rest) ^ 0x5412;
        $bit = static fn(int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $this->size - 15 + $i, $bit($i));
        }
        $this->set(8, $this->size - 8, true);
    }

    /** @param list<int> $bytes */
    private function drawData(array $bytes): void
    {
        $total = count($bytes) * 8;
        $i = 0;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($step = 0; $step < $this->size; $step++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $step : $step;
                    if (!$this->fixed[$y][$x] && $i < $total) {
                        $this->dark[$y][$x] = (($bytes[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function mask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->fixed[$y][$x]) {
                    continue;
                }
                $flip = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($flip) {
                    $this->dark[$y][$x] = !$this->dark[$y][$x];
                }
            }
        }
    }

    /** Every mask is readable; the best one is the easiest to scan. */
    private function applyBestMask(): void
    {
        $best = 0;
        $lowest = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->mask($mask);
            $this->drawFormat($mask);
            $penalty = $this->penalty();
            if ($penalty < $lowest) {
                $best = $mask;
                $lowest = $penalty;
            }
            $this->mask($mask); // the same mask again takes it off
        }
        $this->mask($best);
        $this->drawFormat($best);
    }

    private function penalty(): int
    {
        $rows = array_map(static fn(array $row): string => implode('', array_map('intval', $row)), $this->dark);
        $columns = [];
        for ($x = 0; $x < $this->size; $x++) {
            $columns[] = implode('', array_map('intval', array_column($this->dark, $x)));
        }

        $penalty = 0;
        foreach ([...$rows, ...$columns] as $line) {
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);
            foreach ($runs[0] as $run) {
                $penalty += strlen($run) - 2;
            }
            $penalty += 40 * preg_match_all('/(?=00001011101|10111010000)/', $line);
        }
        for ($y = 0; $y < $this->size - 1; $y++) {
            for ($x = 0; $x < $this->size - 1; $x++) {
                $c = $rows[$y][$x];
                if ($c === $rows[$y][$x + 1] && $c === $rows[$y + 1][$x] && $c === $rows[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }
        $dark = substr_count(implode('', $rows), '1');
        return $penalty + 10 * intdiv((int)(abs($dark * 20 - $this->size ** 2 * 10)), $this->size ** 2);
    }
}
