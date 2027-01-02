<?php
/**
 * QR codes as SVG, with no library: byte mode, error correction level M, versions 1–10 (up to 213 bytes,
 * plenty for a link). Used on certificates (certificate.php) so a phone camera opens the verification page.
 *
 *   echo qr_svg('https://escola.ao/ead/certificate.php?c=7KQ4-M2XA-9RTP', 'Verify');
 *
 * Follows ISO/IEC 18004 (Reed–Solomon over GF(256), 8 masks scored with the standard penalty rules).
 */

/** Per version, level M: [data codewords per block group...], EC codewords per block, alignment centres. */
const QR_M_BLOCKS = [
    1 => [[16], 10, []],
    2 => [[28], 16, [6, 18]],
    3 => [[44], 26, [6, 22]],
    4 => [[32, 32], 18, [6, 26]],
    5 => [[43, 43], 24, [6, 30]],
    6 => [[27, 27, 27, 27], 16, [6, 34]],
    7 => [[31, 31, 31, 31], 18, [6, 22, 38]],
    8 => [[38, 38, 39, 39], 22, [6, 24, 42]],
    9 => [[36, 36, 36, 37, 37], 22, [6, 26, 46]],
    10 => [[43, 43, 43, 43, 44], 26, [6, 28, 50]],
];

/** GF(256) multiplication, polynomial x^8 + x^4 + x^3 + x^2 + 1. */
function qr_gf_mul(int $x, int $y): int
{
    $z = 0;
    for ($i = 7; $i >= 0; $i--) {
        $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
        $z ^= (($y >> $i) & 1) * $x;
    }
    return $z;
}

/** Reed–Solomon error correction codewords of a block. */
function qr_rs_ecc(array $data, int $degree): array
{
    $div  = array_fill(0, $degree - 1, 0);
    $div[] = 1;
    $root = 1;
    for ($i = 0; $i < $degree; $i++) {
        for ($j = 0; $j < $degree; $j++) {
            $div[$j] = qr_gf_mul($div[$j], $root);
            if ($j + 1 < $degree) {
                $div[$j] ^= $div[$j + 1];
            }
        }
        $root = qr_gf_mul($root, 2);
    }
    $res = array_fill(0, $degree, 0);
    foreach ($data as $b) {
        $factor = $b ^ array_shift($res);
        $res[]  = 0;
        foreach ($div as $i => $coef) {
            $res[$i] ^= qr_gf_mul($coef, $factor);
        }
    }
    return $res;
}

/**
 * The QR matrix of a text: list of rows, each a list of booleans (true = dark), without the quiet zone.
 * Returns null when the text is too long for version 10.
 */
function qr_matrix(string $text): ?array
{
    $len = strlen($text);
    $version = null;
    foreach (QR_M_BLOCKS as $v => [$blocks]) {
        $capacityBits = array_sum($blocks) * 8;
        if (4 + ($v < 10 ? 8 : 16) + 8 * $len <= $capacityBits) {
            $version = $v;
            break;
        }
    }
    if ($version === null) {
        return null;
    }
    [$blocks, $ecLen, $align] = QR_M_BLOCKS[$version];
    $dataLen = array_sum($blocks);

    // Bit stream: mode 0100 (byte), length, bytes, terminator, padding.
    $bits = '0100' . str_pad(decbin($len), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT);
    for ($i = 0; $i < $len; $i++) {
        $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
    }
    $bits .= str_repeat('0', min(4, $dataLen * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $data = array_map('bindec', str_split($bits, 8));
    for ($pad = 0xEC; count($data) < $dataLen; $pad ^= 0xEC ^ 0x11) {
        $data[] = $pad;
    }

    // Blocks, error correction, interleaving.
    $dataBlocks = [];
    $eccBlocks  = [];
    $offset     = 0;
    foreach ($blocks as $n) {
        $block        = array_slice($data, $offset, $n);
        $offset      += $n;
        $dataBlocks[] = $block;
        $eccBlocks[]  = qr_rs_ecc($block, $ecLen);
    }
    $codewords = [];
    for ($i = 0; $i < max($blocks); $i++) {
        foreach ($dataBlocks as $b) {
            if (isset($b[$i])) $codewords[] = $b[$i];
        }
    }
    for ($i = 0; $i < $ecLen; $i++) {
        foreach ($eccBlocks as $b) $codewords[] = $b[$i];
    }

    // Function patterns.
    $size = $version * 4 + 17;
    $m    = array_fill(0, $size, array_fill(0, $size, false));
    $fn   = $m;
    $set  = function (int $x, int $y, bool $dark) use (&$m, &$fn) {
        $m[$y][$x]  = $dark;
        $fn[$y][$x] = true;
    };
    for ($i = 0; $i < $size; $i++) {
        $set(6, $i, $i % 2 === 0);
        $set($i, 6, $i % 2 === 0);
    }
    foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx; $y = $cy + $dy;
                if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                    $d = max(abs($dx), abs($dy));
                    $set($x, $y, $d !== 2 && $d !== 4);
                }
            }
        }
    }
    $last = count($align) - 1;
    foreach ($align as $i => $ax) {
        foreach ($align as $j => $ay) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                }
            }
        }
    }
    $drawFormat = function (int $mask) use ($set, $size) {
        $data = (0 << 3) | $mask;                     // level M = 00
        $rem  = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit  = fn(int $i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $set(8, $i, $bit($i));
        $set(8, 7, $bit(6));
        $set(8, 8, $bit(7));
        $set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) $set(14 - $i, 8, $bit($i));
        for ($i = 0; $i < 8; $i++) $set($size - 1 - $i, 8, $bit($i));
        for ($i = 8; $i < 15; $i++) $set(8, $size - 15 + $i, $bit($i));
        $set(8, $size - 8, true);
    };
    $drawFormat(0);                                   // reserves the format areas
    if ($version >= 7) {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        $vbits = ($version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $dark = (($vbits >> $i) & 1) === 1;
            $a = $size - 11 + $i % 3; $b = intdiv($i, 3);
            $set($a, $b, $dark);
            $set($b, $a, $dark);
        }
    }

    // Data, in the zigzag order.
    $total = count($codewords) * 8;
    $k = 0;
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        for ($vert = 0; $vert < $size; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x  = $right - $j;
                $up = (($right + 1) & 2) === 0;
                $y  = $up ? $size - 1 - $vert : $vert;
                if (!$fn[$y][$x] && $k < $total) {
                    $m[$y][$x] = (($codewords[$k >> 3] >> (7 - ($k & 7))) & 1) === 1;
                    $k++;
                }
            }
        }
    }

    // Mask with the lowest penalty.
    $masks = [
        fn($x, $y) => ($x + $y) % 2 === 0,
        fn($x, $y) => $y % 2 === 0,
        fn($x, $y) => $x % 3 === 0,
        fn($x, $y) => ($x + $y) % 3 === 0,
        fn($x, $y) => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
        fn($x, $y) => $x * $y % 2 + $x * $y % 3 === 0,
        fn($x, $y) => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
        fn($x, $y) => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
    ];
    $best = null;
    foreach ($masks as $mi => $mask) {
        $try = $m;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if (!$fn[$y][$x] && $mask($x, $y)) $try[$y][$x] = !$try[$y][$x];
            }
        }
        $saved = [$m, $fn];
        $m = $try;
        $drawFormat($mi);
        $try = $m;
        [$m, $fn] = $saved;
        $score = qr_penalty($try);
        if ($best === null || $score < $best[0]) {
            $best = [$score, $try];
        }
    }
    return $best[1];
}

/** Standard penalty (rules 1, 2, 3 and 4 of ISO/IEC 18004 §7.8.3). */
function qr_penalty(array $m): int
{
    $size  = count($m);
    $score = 0;
    $lines = [];
    for ($i = 0; $i < $size; $i++) {
        $lines[] = $m[$i];
        $lines[] = array_column($m, $i);
    }
    foreach ($lines as $line) {
        $run = 1;
        for ($i = 1; $i <= $size; $i++) {
            if ($i < $size && $line[$i] === $line[$i - 1]) {
                $run++;
            } else {
                if ($run >= 5) $score += $run - 2;
                $run = 1;
            }
        }
        $s = implode('', array_map(fn($b) => $b ? '1' : '0', $line));
        $score += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
    }
    $dark = 0;
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            $dark += $m[$y][$x] ? 1 : 0;
            if ($x + 1 < $size && $y + 1 < $size && $m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) {
                $score += 3;
            }
        }
    }
    $score += intdiv(abs($dark * 20 - $size * $size * 10), $size * $size) * 10;
    return $score;
}

/** SVG of a QR code (4-module quiet zone, scales to its box). Empty string when the text does not fit. */
function qr_svg(string $text, string $label = '', string $class = 'qr'): string
{
    $m = qr_matrix($text);
    if ($m === null) {
        return '';
    }
    $size = count($m);
    $path = '';
    foreach ($m as $y => $row) {
        foreach ($row as $x => $dark) {
            if ($dark) $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
        }
    }
    $box = $size + 8;
    return '<svg class="' . e($class) . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $box . ' ' . $box . '" shape-rendering="crispEdges"'
        . ($label !== '' ? ' role="img" aria-label="' . e($label) . '"' : ' aria-hidden="true"') . '>'
        . '<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
}
