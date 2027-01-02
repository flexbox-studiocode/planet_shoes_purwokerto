<?php

namespace App\Services\Backup;

use App\Models\User;

/**
 * Central registry for all 16 supported Planet Shoes CMS backup modules.
 *
 * Maps each logical module to its real database tables, archive folder,
 * dependency graph, authorization ability, branch scoping rules, and
 * deterministic import execution order.
 */
class BackupModuleRegistry
{
    public const GROUP_CATALOG = 'katalog';

    public const GROUP_TRANSACTION = 'transaksi';

    public const GROUP_SHIPPING = 'pengiriman';

    public const GROUP_CONTENT = 'layanan_konten';

    /** @return array<string, string> */
    public static function groups(): array
    {
        return [
            self::GROUP_CATALOG => 'Katalog',
            self::GROUP_TRANSACTION => 'Transaksi',
            self::GROUP_SHIPPING => 'Pengiriman',
            self::GROUP_CONTENT => 'Layanan & Konten',
        ];
    }

    /**
     * Exact dependency-safe import order.
     *
     * @return list<string>
     */
    public static function importOrder(): array
    {
        return [
            'categories',
            'brands',
            'products',
            'stock',
            'customers',
            'promotions',
            'orders',
            'payments',
            'shipments',
            'instant_delivery',
            'shipment_history',
            'memberships',
            'events',
            'complaints',
            'returns',
            'website_content',
        ];
    }

    /**
     * @return array<string, array{
     *     key: string,
     *     label: string,
     *     unit: string,
     *     group: string,
     *     folder: string,
     *     description: string,
     *     ability: string,
     *     tables: list<string>,
     *     required_dependencies: list<string>,
     *     optional_dependencies: list<string>,
     *     branch_scoped: bool,
     *     super_admin_only: bool,
     *     has_private_media: bool,
     *     has_public_media: bool,
     *     supports_status_filter: bool,
     *     supports_date_filter: bool,
     *     supports_category_filter: bool,
     *     supports_brand_filter: bool
     * }>
     */
    public static function all(): array
    {
        return [
            'products' => [
                'key' => 'products',
                'label' => 'Produk',
                'unit' => 'item',
                'group' => self::GROUP_CATALOG,
                'folder' => 'products',
                'description' => 'Produk, varian ukuran/warna, harga, dan foto produk.',
                'ability' => 'view-catalog',
                'tables' => ['products', 'product_variants', 'product_images'],
                'required_dependencies' => ['categories'],
                'optional_dependencies' => ['brands'],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => true,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => true,
                'supports_brand_filter' => true,
            ],
            'categories' => [
                'key' => 'categories',
                'label' => 'Kategori',
                'unit' => 'item',
                'group' => self::GROUP_CATALOG,
                'folder' => 'categories',
                'description' => 'Hierarki kategori dan gambar kategori.',
                'ability' => 'view-catalog',
                'tables' => ['categories'],
                'required_dependencies' => [],
                'optional_dependencies' => [],
                'branch_scoped' => false,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => true,
                'supports_status_filter' => true,
                'supports_date_filter' => false,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'brands' => [
                'key' => 'brands',
                'label' => 'Brand',
                'unit' => 'item',
                'group' => self::GROUP_CATALOG,
                'folder' => 'brands',
                'description' => 'Daftar brand sepatu dan logo brand.',
                'ability' => 'view-catalog',
                'tables' => ['brands'],
                'required_dependencies' => [],
                'optional_dependencies' => [],
                'branch_scoped' => false,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => true,
                'supports_status_filter' => true,
                'supports_date_filter' => false,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'stock' => [
                'key' => 'stock',
                'label' => 'Stok',
                'unit' => 'varian',
                'group' => self::GROUP_CATALOG,
                'folder' => 'stock',
                'description' => 'Stok per cabang, stok tereservasi, dan mutasi stok.',
                'ability' => 'view-inventory',
                'tables' => ['inventories', 'inventory_movements', 'stock_reservations'],
                'required_dependencies' => ['products'],
                'optional_dependencies' => [],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => false,
                'supports_status_filter' => false,
                'supports_date_filter' => true,
                'supports_category_filter' => true,
                'supports_brand_filter' => true,
            ],
            'orders' => [
                'key' => 'orders',
                'label' => 'Pesanan',
                'unit' => 'pesanan',
                'group' => self::GROUP_TRANSACTION,
                'folder' => 'orders',
                'description' => 'Pesanan, snapshot item & harga, alamat, serta histori status.',
                'ability' => 'view-orders',
                'tables' => ['orders', 'order_items', 'order_status_histories'],
                'required_dependencies' => [],
                'optional_dependencies' => ['customers', 'products', 'promotions'],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => false,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'payments' => [
                'key' => 'payments',
                'label' => 'Pembayaran',
                'unit' => 'transaksi',
                'group' => self::GROUP_TRANSACTION,
                'folder' => 'payments',
                'description' => 'Transaksi pembayaran, metode manual, notifikasi, dan bukti bayar privat.',
                'ability' => 'view-payments',
                'tables' => ['payment_methods', 'payments', 'payment_proofs', 'payment_notifications'],
                'required_dependencies' => ['orders'],
                'optional_dependencies' => [],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => true,
                'has_public_media' => false,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'customers' => [
                'key' => 'customers',
                'label' => 'Pelanggan',
                'unit' => 'pelanggan',
                'group' => self::GROUP_TRANSACTION,
                'folder' => 'customers',
                'description' => 'Profil pelanggan dan buku alamat (tanpa password atau token).',
                'ability' => 'view-customers',
                'tables' => ['customers', 'customer_addresses'],
                'required_dependencies' => [],
                'optional_dependencies' => [],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => false,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'shipments' => [
                'key' => 'shipments',
                'label' => 'Pengiriman Reguler',
                'unit' => 'pengiriman',
                'group' => self::GROUP_SHIPPING,
                'folder' => 'shipments',
                'description' => 'Data pengiriman reguler (Biteship/ekspedisi), resi, dan snapshot tujuan.',
                'ability' => 'view-orders',
                'tables' => ['shipments'],
                'required_dependencies' => ['orders'],
                'optional_dependencies' => [],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => false,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'instant_delivery' => [
                'key' => 'instant_delivery',
                'label' => 'Instant Planet Shoes',
                'unit' => 'pengiriman',
                'group' => self::GROUP_SHIPPING,
                'folder' => 'instant-delivery',
                'description' => 'Pengaturan Instant Purwokerto, pengantaran instant, dan bukti serah terima.',
                'ability' => 'view-instant-delivery',
                'tables' => ['branches_instant_settings', 'instant_shipments', 'instant_tracking_histories'],
                'required_dependencies' => ['orders'],
                'optional_dependencies' => [],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => true,
                'has_public_media' => false,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'shipment_history' => [
                'key' => 'shipment_history',
                'label' => 'Histori Pengiriman',
                'unit' => 'riwayat',
                'group' => self::GROUP_SHIPPING,
                'folder' => 'shipments',
                'description' => 'Tracking history, log API ekspedisi teredaksi, dan webhook pengiriman.',
                'ability' => 'view-orders',
                'tables' => ['shipment_tracking_histories', 'shipment_api_logs', 'shipping_webhook_events'],
                'required_dependencies' => ['shipments'],
                'optional_dependencies' => ['instant_delivery'],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => false,
                'supports_status_filter' => false,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'memberships' => [
                'key' => 'memberships',
                'label' => 'Membership',
                'unit' => 'entitas',
                'group' => self::GROUP_CONTENT,
                'folder' => 'memberships',
                'description' => 'Pendaftaran member, bukti bayar member, histori, poin loyalitas, dan benefit.',
                'ability' => 'manage-members',
                'tables' => [
                    'membership_applications',
                    'membership_histories',
                    'loyalty_points_entries',
                    'loyalty_settings',
                    'member_benefit_programs',
                    'member_benefit_claims',
                ],
                'required_dependencies' => ['customers'],
                'optional_dependencies' => ['orders', 'products'],
                'branch_scoped' => false,
                'super_admin_only' => true,
                'has_private_media' => true,
                'has_public_media' => false,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'events' => [
                'key' => 'events',
                'label' => 'Event',
                'unit' => 'event',
                'group' => self::GROUP_CONTENT,
                'folder' => 'events',
                'description' => 'Data event, galeri gambar, banner event, dan riwayat slug.',
                'ability' => 'manage-content',
                'tables' => ['events', 'event_images', 'event_slug_histories'],
                'required_dependencies' => [],
                'optional_dependencies' => [],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => true,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'complaints' => [
                'key' => 'complaints',
                'label' => 'Pengaduan',
                'unit' => 'tiket',
                'group' => self::GROUP_CONTENT,
                'folder' => 'complaints',
                'description' => 'Tiket pengaduan, pesan percakapan, dan lampiran privat.',
                'ability' => 'manage-support',
                'tables' => ['complaints', 'complaint_messages', 'complaint_attachments'],
                'required_dependencies' => [],
                'optional_dependencies' => ['customers', 'orders'],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => true,
                'has_public_media' => false,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'returns' => [
                'key' => 'returns',
                'label' => 'Retur & Penukaran',
                'unit' => 'pengajuan',
                'group' => self::GROUP_CONTENT,
                'folder' => 'returns',
                'description' => 'Kebijakan retur, pengajuan retur/tukar, item, dan hasil inspeksi.',
                'ability' => 'manage-support',
                'tables' => ['return_policies', 'return_requests', 'return_items', 'return_inspections'],
                'required_dependencies' => ['orders'],
                'optional_dependencies' => ['customers', 'complaints', 'products'],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => false,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'promotions' => [
                'key' => 'promotions',
                'label' => 'Promo & Voucher',
                'unit' => 'promo',
                'group' => self::GROUP_CONTENT,
                'folder' => 'promotions',
                'description' => 'Kode voucher, aturan diskon, batas penggunaan, dan histori pemakaian.',
                'ability' => 'manage-promotions',
                'tables' => ['promotions', 'promotion_usages'],
                'required_dependencies' => [],
                'optional_dependencies' => ['orders'],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => false,
                'supports_status_filter' => true,
                'supports_date_filter' => true,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
            'website_content' => [
                'key' => 'website_content',
                'label' => 'Konten Website',
                'unit' => 'konten',
                'group' => self::GROUP_CONTENT,
                'folder' => 'website-content',
                'description' => 'Banner, sertifikat, ulasan produk, dan pengaturan toko non-rahasia.',
                'ability' => 'manage-content',
                'tables' => ['banners', 'certificates', 'store_settings', 'reviews'],
                'required_dependencies' => [],
                'optional_dependencies' => ['products'],
                'branch_scoped' => true,
                'super_admin_only' => false,
                'has_private_media' => false,
                'has_public_media' => true,
                'supports_status_filter' => true,
                'supports_date_filter' => false,
                'supports_category_filter' => false,
                'supports_brand_filter' => false,
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public static function allowedForUser(User $user): array
    {
        return array_filter(self::all(), function (array $module) use ($user): bool {
            if ($module['super_admin_only'] && ! $user->isSuperAdmin()) {
                return false;
            }

            return $user->canManage($module['ability']);
        });
    }

    /**
     * Resolve missing required dependencies and enforce dependency mode.
     *
     * @param  list<string>  $selectedModules
     * @param  array<string, array<string, mixed>>  $availableModules
     * @return array{modules: list<string>, added: list<string>, missing: list<array{module: string, depends_on: string}>}
     */
    public static function resolveDependencies(array $selectedModules, string $mode = 'include', ?array $availableModules = null): array
    {
        $all = self::all();
        $selected = array_values(array_unique(array_filter($selectedModules, fn ($m) => isset($all[$m]))));
        $added = [];
        $missing = [];

        $queue = $selected;
        $visited = [];

        while ($queue !== []) {
            $module = array_shift($queue);
            if (isset($visited[$module])) {
                continue;
            }
            $visited[$module] = true;

            foreach ($all[$module]['required_dependencies'] as $dep) {
                if (in_array($dep, $selected, true)) {
                    continue;
                }

                $missing[] = ['module' => $module, 'depends_on' => $dep];

                if ($mode === 'include' && ($availableModules === null || isset($availableModules[$dep]))) {
                    $selected[] = $dep;
                    $added[] = $dep;
                    $queue[] = $dep;
                }
            }
        }

        // Return in deterministic import order.
        $ordered = array_values(array_filter(
            self::importOrder(),
            fn (string $key): bool => in_array($key, $selected, true),
        ));

        return [
            'modules' => $ordered,
            'added' => array_values(array_unique($added)),
            'missing' => $missing,
        ];
    }

    /**
     * @param  list<string>  $modules
     * @return list<string>
     */
    public static function orderModules(array $modules): array
    {
        return array_values(array_filter(
            self::importOrder(),
            fn (string $key): bool => in_array($key, $modules, true),
        ));
    }

    public static function isSensitiveSettingKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (config('backup.blocked_setting_patterns', []) as $pattern) {
            if (str_contains($lower, strtolower((string) $pattern))) {
                return true;
            }
        }

        return false;
    }
}
