<?php

namespace App\Contracts;

/** Encodes text as inline SVG at the requested pixel size, without an XML declaration. */
interface QrSvgGenerator
{
    public function svg(string $text, int $size = 200): string;
}
