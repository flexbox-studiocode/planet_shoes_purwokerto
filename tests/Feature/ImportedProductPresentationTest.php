<?php

namespace Tests\Feature;

use App\Models\ProductVariant;
use App\Support\ProductColor;
use App\Support\ProductDescription;
use Tests\TestCase;

class ImportedProductPresentationTest extends TestCase
{
    public function test_shopee_color_names_support_multiple_colors_and_custom_hex(): void
    {
        foreach ([
            'BIRU TUA/TOSCA' => ['#172753', '#2fb8ac'],
            'BIRU/MERAH' => ['#1769c2', '#d52027'],
            'PUTIH /ABU' => ['#ffffff', '#9c9c9c'],
            'PUTIH/BIRU' => ['#ffffff', '#1769c2'],
            'PUTIH/MERAH' => ['#ffffff', '#d52027'],
            'Abu-abu' => ['#9c9c9c'],
            '#AbCdEf' => ['#abcdef'],
            'Nama khusus' => [],
        ] as $name => $expected) {
            $variant = new ProductVariant(['color' => $name]);
            $this->assertSame($expected, $variant->color_swatches);
            $this->assertSame($expected[0] ?? null, $variant->color_hex);
        }
        $this->assertSame('linear-gradient(135deg, #ffffff 0% 50%, #d52027 50% 100%)', ProductColor::background('PUTIH/MERAH'));
        $this->assertSame('transparent', ProductColor::background('url(https://example.test)'));
    }

    public function test_description_preserves_sections_line_breaks_and_untrusted_text(): void
    {
        $blocks = ProductDescription::blocks("Sepatu anak.\r\n\r\nSpesifikasi\r\n- Ukuran: 33–37\r\n- Warna: biru\r\n\r\nCatatan:\r\n<script>alert(1)</script>");
        $this->assertSame(['paragraph', 'heading', 'list', 'heading', 'paragraph'], array_column($blocks, 'type'));
        $this->assertSame(['Ukuran: 33–37', 'Warna: biru'], $blocks[2]['items']);
        $this->assertSame('<script>alert(1)</script>', $blocks[4]['text']);
        $this->assertNotEmpty(ProductDescription::blocks(null));
    }
}
