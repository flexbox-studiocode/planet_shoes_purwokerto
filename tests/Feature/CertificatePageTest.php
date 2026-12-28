<?php

namespace Tests\Feature;

use App\Models\Certificate;
use Database\Seeders\CertificateSeeder;
use Tests\TestCase;

class CertificatePageTest extends TestCase
{
    public function test_about_page_renders_redesigned_certificates_with_detail_links(): void
    {
        $this->withoutVite();
        $this->seed(CertificateSeeder::class);

        $this->get('/tentang')
            ->assertOk()
            ->assertSee('Sertifikat Dan Penghargaan')
            ->assertSee('about-cert-carousel', false)
            ->assertSee('data-certificate-carousel', false)
            ->assertSee('Lihat Selengkapnya')
            ->assertSee('href="/sertifikat/mitra-resmi-produk-original"', false)
            ->assertSee('href="/sertifikat/legalitas-usaha-operasional"', false)
            ->assertSee('href="/sertifikat/apresiasi-komunitas-olahraga"', false)
            ->assertSee('href="/sertifikat/kepercayaan-pelanggan-toko"', false);
    }

    public function test_certificate_detail_page_renders_database_record_and_navigation(): void
    {
        $this->withoutVite();
        $this->seed(CertificateSeeder::class);

        $this->get('/sertifikat/mitra-resmi-produk-original')
            ->assertOk()
            ->assertSee('Sertifikat Kemitraan Resmi')
            ->assertSee('Mitra Distribusi Brand Resmi')
            ->assertSee('2024')
            ->assertSee('Brand / Mitra')
            ->assertSee('rel="next"', false)
            ->assertSee('href="/tentang#sertifikat"', false);
    }

    public function test_custom_database_certificate_record_is_rendered(): void
    {
        $this->withoutVite();

        Certificate::query()->create([
            'slug' => 'penghargaan-partner-terbaik-2026',
            'name' => 'Partner Terbaik Jawa Tengah',
            'issuer' => 'Brand Olahraga Nasional',
            'year' => '2026',
            'type' => 'Penghargaan',
            'description' => 'Diberikan atas pelayanan terbaik dan penjualan produk original sepanjang tahun.',
            'image_path' => 'certificates/partner-2026.webp',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->get('/tentang')
            ->assertOk()
            ->assertSee('Partner Terbaik Jawa Tengah')
            ->assertSee('/storage/certificates/partner-2026.webp', false);

        $this->get('/sertifikat/penghargaan-partner-terbaik-2026')
            ->assertOk()
            ->assertSee('Partner Terbaik Jawa Tengah')
            ->assertSee('Brand Olahraga Nasional')
            ->assertSee('2026')
            ->assertSee('Diberikan atas pelayanan terbaik dan penjualan produk original sepanjang tahun.')
            ->assertSee('/storage/certificates/partner-2026.webp', false);
    }

    public function test_unknown_certificate_slug_returns_404(): void
    {
        $this->withoutVite();

        $this->get('/sertifikat/tidak-ada-sertifikat')
            ->assertNotFound();
    }
}
