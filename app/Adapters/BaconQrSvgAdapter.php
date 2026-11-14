<?php

namespace App\Adapters;

use App\Contracts\QrSvgGenerator;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Translates the application's inline-SVG request into BaconQrCode's writer API. */
class BaconQrSvgAdapter implements QrSvgGenerator
{
    private Writer $writer;

    public function svg(string $text, int $size = 200): string
    {
        // Bacon's renderer size is immutable: configure a fresh writer for this call.
        $renderer = new ImageRenderer(new RendererStyle($size, 0), new SvgImageBackEnd);
        $this->writer = new Writer($renderer);
        $svg = $this->writer->writeString($text);

        return preg_replace('/^<\?xml.*?\?>\s*/s', '', $svg);
    }
}
