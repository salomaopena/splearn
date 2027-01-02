<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\HtmlString;

/** QR codes as SVG: sharp on paper, and no image library needed on the server. */
class QrCode
{
    private const MARGIN = 4;

    public static function svg(string $text, string $label, string $class): HtmlString
    {
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M())->getMatrix();
        $path = '';
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $path .= 'M'.($x + self::MARGIN).' '.($y + self::MARGIN).'h1v1h-1z';
                }
            }
        }
        $size = $matrix->getWidth() + 2 * self::MARGIN;

        return new HtmlString('<svg class="'.e($class)."\" xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $size $size\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"".e($label)
            .'"><rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="'.$path.'"/></svg>');
    }
}
