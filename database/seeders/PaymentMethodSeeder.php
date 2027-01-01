<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

/**
 * Official central Planet Shoes manual payment methods shared by both
 * Purwokerto and Purbalingga branches.
 *
 * Idempotent: uses firstOrCreate so Super Admin edits in the CMS are never
 * overwritten when the seeder runs again.
 */
class PaymentMethodSeeder extends Seeder
{
    public const DEFAULTS = [
        [
            'code' => PaymentMethod::CODE_QRIS,
            'type' => PaymentMethod::TYPE_QRIS,
            'name' => 'QRIS Planet Shoes',
            'bank_name' => 'QRIS',
            'account_number' => null,
            'account_holder' => 'PLANET SHOES',
            'merchant_name' => 'PLANET SHOES',
            'nmid' => 'ID1023269523933',
            'terminal_code' => 'A01',
            'qris_image_path' => PaymentMethod::DEFAULT_QRIS_ASSET,
            'qris_image_disk' => 'public_asset',
            'instructions' => "1. Buka aplikasi e-wallet atau mobile banking berlogo QRIS.\n2. Scan kode QRIS resmi PLANET SHOES (NMID: ID1023269523933).\n3. Pastikan nama merchant yang tampil adalah PLANET SHOES.\n4. Masukkan nominal pembayaran tepat sesuai total transaksi checkout (QRIS statis tidak mengisi nominal otomatis).\n5. Selesaikan pembayaran, lalu unggah bukti pembayaran di halaman ini.",
            'is_active' => true,
            'requires_proof' => true,
            'sort_order' => 1,
        ],
        [
            'code' => PaymentMethod::CODE_BCA,
            'type' => PaymentMethod::TYPE_BANK_TRANSFER,
            'name' => 'Transfer Bank BCA',
            'bank_name' => 'BCA',
            'account_number' => '3580631168',
            'account_holder' => 'Reno Satriyo Pambudi',
            'merchant_name' => null,
            'nmid' => null,
            'terminal_code' => null,
            'qris_image_path' => null,
            'qris_image_disk' => 'public_asset',
            'instructions' => "1. Transfer tepat sesuai total transaksi ke rekening BCA 3580631168 a.n. Reno Satriyo Pambudi.\n2. Simpan struk atau tangkapan layar bukti transfer.\n3. Unggah bukti transfer pada halaman pesanan ini.\n4. Admin cabang akan memverifikasi pembayaran Anda.",
            'is_active' => true,
            'requires_proof' => true,
            'sort_order' => 2,
        ],
        [
            'code' => PaymentMethod::CODE_BNI,
            'type' => PaymentMethod::TYPE_BANK_TRANSFER,
            'name' => 'Transfer Bank BNI',
            'bank_name' => 'BNI',
            'account_number' => '1230184464',
            'account_holder' => 'Reno Satriyo Pambudi',
            'merchant_name' => null,
            'nmid' => null,
            'terminal_code' => null,
            'qris_image_path' => null,
            'qris_image_disk' => 'public_asset',
            'instructions' => "1. Transfer tepat sesuai total transaksi ke rekening BNI 1230184464 a.n. Reno Satriyo Pambudi.\n2. Simpan struk atau tangkapan layar bukti transfer.\n3. Unggah bukti transfer pada halaman pesanan ini.\n4. Admin cabang akan memverifikasi pembayaran Anda.",
            'is_active' => true,
            'requires_proof' => true,
            'sort_order' => 3,
        ],
        [
            'code' => PaymentMethod::CODE_BRI_1,
            'type' => PaymentMethod::TYPE_BANK_TRANSFER,
            'name' => 'Transfer Bank BRI (Rekening 1)',
            'bank_name' => 'BRI',
            'account_number' => '6830-0101-1743-537',
            'account_holder' => 'Reno Satriyo Pambudi',
            'merchant_name' => null,
            'nmid' => null,
            'terminal_code' => null,
            'qris_image_path' => null,
            'qris_image_disk' => 'public_asset',
            'instructions' => "1. Transfer tepat sesuai total transaksi ke rekening BRI 6830-0101-1743-537 a.n. Reno Satriyo Pambudi.\n2. Simpan struk atau tangkapan layar bukti transfer.\n3. Unggah bukti transfer pada halaman pesanan ini.\n4. Admin cabang akan memverifikasi pembayaran Anda.",
            'is_active' => true,
            'requires_proof' => true,
            'sort_order' => 4,
        ],
        [
            'code' => PaymentMethod::CODE_BRI_2,
            'type' => PaymentMethod::TYPE_BANK_TRANSFER,
            'name' => 'Transfer Bank BRI (Rekening 2)',
            'bank_name' => 'BRI',
            'account_number' => '0077-0114-9746-500',
            'account_holder' => 'Reno Satriyo Pambudi',
            'merchant_name' => null,
            'nmid' => null,
            'terminal_code' => null,
            'qris_image_path' => null,
            'qris_image_disk' => 'public_asset',
            'instructions' => "1. Transfer tepat sesuai total transaksi ke rekening BRI 0077-0114-9746-500 a.n. Reno Satriyo Pambudi.\n2. Simpan struk atau tangkapan layar bukti transfer.\n3. Unggah bukti transfer pada halaman pesanan ini.\n4. Admin cabang akan memverifikasi pembayaran Anda.",
            'is_active' => true,
            'requires_proof' => true,
            'sort_order' => 5,
        ],
    ];

    public function run(): void
    {
        foreach (self::DEFAULTS as $item) {
            PaymentMethod::query()->firstOrCreate(
                ['code' => $item['code']],
                $item,
            );
        }
    }
}
