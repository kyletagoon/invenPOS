<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCode
{
    /** A QR code as inline SVG, made on the server (works offline, prints sharp). */
    public static function svg(string $text, int $size = 200): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 0), new SvgImageBackEnd());
        $svg = (new Writer($renderer))->writeString($text);

        // Remove the XML declaration line at the top so the SVG can sit inside a page.
        return preg_replace('/^<\?xml.*?\?>\s*/s', '', $svg);
    }
}