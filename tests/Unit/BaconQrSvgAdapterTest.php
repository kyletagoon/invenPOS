<?php

namespace Tests\Unit;

use App\Adapters\BaconQrSvgAdapter;
use App\Contracts\QrSvgGenerator;
use App\Services\QrCode;
use BaconQrCode\Exception\InvalidArgumentException;
use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BaconQrSvgAdapterTest extends TestCase
{
    public static function sizes(): array
    {
        return ['receipt' => [130], 'label' => [140], 'default' => [200], 'scanner fixture' => [290]];
    }

    #[DataProvider('sizes')]
    public function test_adapter_returns_inline_svg_at_requested_dimensions(int $size): void
    {
        $generator = new BaconQrSvgAdapter;
        $this->assertInstanceOf(QrSvgGenerator::class, $generator);
        $svg = $generator->svg('R-000046', $size);
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringNotContainsString('<?xml', $svg);
        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($svg));
        $this->assertSame('svg', $document->documentElement->localName);
        $this->assertSame((string) $size, $document->documentElement->getAttribute('width'));
        $this->assertSame((string) $size, $document->documentElement->getAttribute('height'));
        $this->assertSame("0 0 {$size} {$size}", $document->documentElement->getAttribute('viewBox'));
        $this->assertGreaterThan(0, $document->getElementsByTagName('path')->length);
    }

    public function test_reused_adapter_does_not_keep_a_previous_size(): void
    {
        $generator = new BaconQrSvgAdapter;
        $this->assertStringContainsString('width="130"', $generator->svg('R-000001', 130));
        $this->assertStringContainsString('width="290"', $generator->svg('SKU-000002', 290));
        $this->assertStringContainsString('width="200"', $generator->svg('DEFAULT-SIZE'));
    }

    public function test_empty_payload_keeps_the_library_error_instead_of_making_a_blank_code(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new BaconQrSvgAdapter)->svg('');
    }

    public function test_legacy_standalone_helper_keeps_its_default_and_explicit_size_api(): void
    {
        $this->assertSame((new BaconQrSvgAdapter)->svg('LEGACY'), QrCode::svg('LEGACY'));
        $this->assertSame((new BaconQrSvgAdapter)->svg('LEGACY', 140), QrCode::svg('LEGACY', 140));
    }
}
