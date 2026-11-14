<?php

namespace App\Services;

use App\Adapters\BaconQrSvgAdapter;

/** Legacy entry point for standalone tools that do not bootstrap Laravel. */
class QrCode
{
    /** @deprecated Application code should inject Contracts\QrSvgGenerator instead. */
    public static function svg(string $text, int $size = 200): string
    {
        return (new BaconQrSvgAdapter)->svg($text, $size);
    }
}
