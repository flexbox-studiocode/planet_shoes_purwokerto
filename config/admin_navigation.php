<?php

/**
 * Admin CMS sidebar navigation — single source of truth.
 *
 * Each parent group has a label, an icon, and a list of children. A child is
 * either a direct link (`route`) or a nested group (`children`). Every entry
 * declares the permission ability required to see and open it; the sidebar and
 * the route middleware both enforce the same abilities.
 *
 * Icons reference hashed SVG files in public/assets/.
 */
return [
    [
        'label' => 'Dashboard',
        'icon' => '699609f53b0ac986.svg',
        'ability' => 'dashboard',
        'children' => [
            ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'ability' => 'dashboard', 'icon' => '699609f53b0ac986.svg'],
        ],
    ],
    [
        'label' => 'Katalog Produk',
        'icon' => '889684a9d68f3b18.svg',
        'ability' => 'view-catalog',
        'children' => [
            ['label' => 'Produk', 'route' => 'admin.products.index', 'ability' => 'view-catalog', 'icon' => '889684a9d68f3b18.svg'],
            ['label' => 'Kategori', 'route' => 'admin.categories.index', 'ability' => 'view-catalog', 'icon' => '8a0de8bd55c1d8c9.svg'],
            ['label' => 'Brand', 'route' => 'admin.brands.index', 'ability' => 'view-catalog', 'icon' => '00a7190f115b1bed.svg'],
        ],
    ],
    [
        'label' => 'Inventaris',
        'icon' => '00a7190f115b1bed.svg',
        'ability' => 'view-inventory',
        'children' => [
            ['label' => 'Stok', 'route' => 'admin.inventory.index', 'ability' => 'view-inventory', 'icon' => '00a7190f115b1bed.svg'],
            ['label' => 'Riwayat Perubahan Stok', 'route' => 'admin.inventory.movements', 'ability' => 'manage-inventory', 'icon' => '8a0de8bd55c1d8c9.svg'],
        ],
    ],
    [
        'label' => 'Transaksi',
        'icon' => '889684a9d68f3b18.svg',
        'ability' => 'view-orders',
        'children' => [
            ['label' => 'Pesanan', 'route' => 'admin.orders.index', 'ability' => 'view-orders', 'icon' => '889684a9d68f3b18.svg'],
            ['label' => 'Pembayaran', 'route' => 'admin.payments.index', 'ability' => 'view-payments', 'icon' => '00a7190f115b1bed.svg'],
            ['label' => 'Pengiriman', 'route' => 'admin.shipments.index', 'ability' => 'view-orders', 'icon' => '6e77f9a0c4f0845c.svg'],
        ],
    ],
    [
        'label' => 'Pelanggan',
        'icon' => '330c9a5d0cf57e46.svg',
        'ability' => 'view-customers',
        'children' => [
            ['label' => 'Data Pelanggan', 'route' => 'admin.customers.index', 'ability' => 'view-customers', 'icon' => '330c9a5d0cf57e46.svg'],
        ],
    ],
    [
        'label' => 'Membership',
        'icon' => '330c9a5d0cf57e46.svg',
        'ability' => 'manage-members',
        'children' => [
            ['label' => 'Data Member', 'route' => 'admin.members.index', 'ability' => 'manage-members', 'icon' => '330c9a5d0cf57e46.svg'],
            ['label' => 'Diskon Member', 'route' => 'admin.members.discount', 'ability' => 'manage-members', 'icon' => '6e77f9a0c4f0845c.svg'],
            ['label' => 'Hadiah Aksesoris', 'route' => 'admin.members.accessories', 'ability' => 'manage-members', 'icon' => '67758af4d6f5f15b.svg'],
        ],
    ],
    [
        'label' => 'Layanan Pelanggan',
        'icon' => '30c320f76d8571a1.svg',
        'ability' => 'manage-support',
        'children' => [
            ['label' => 'Pengaduan', 'route' => 'admin.complaints.index', 'ability' => 'manage-support', 'icon' => '30c320f76d8571a1.svg'],
            ['label' => 'Support Ticket', 'route' => 'admin.tickets.index', 'ability' => 'manage-support', 'icon' => '30c320f76d8571a1.svg'],
        ],
    ],
    [
        'label' => 'Pemasaran',
        'icon' => '6e77f9a0c4f0845c.svg',
        'ability' => 'manage-promotions',
        'children' => [
            ['label' => 'Promo & Voucher', 'route' => 'admin.promotions.index', 'ability' => 'manage-promotions', 'icon' => '6e77f9a0c4f0845c.svg'],
            ['label' => 'Ulasan', 'route' => 'admin.reviews.index', 'ability' => 'manage-reviews', 'icon' => '8a0de8bd55c1d8c9.svg'],
        ],
    ],
    [
        'label' => 'Konten Website',
        'icon' => '67758af4d6f5f15b.svg',
        'ability' => 'manage-content',
        'children' => [
            ['label' => 'Banner', 'route' => 'admin.banners.index', 'ability' => 'manage-content', 'icon' => '67758af4d6f5f15b.svg'],
            ['label' => 'Produk Unggulan', 'route' => 'admin.content.index', 'ability' => 'manage-content', 'icon' => '889684a9d68f3b18.svg'],
            ['label' => 'Profil Toko', 'route' => 'admin.branches.index', 'ability' => 'manage-branches', 'icon' => '330c9a5d0cf57e46.svg'],
            ['label' => 'Event', 'route' => 'admin.events.index', 'ability' => 'manage-content', 'icon' => '1857f64e0538c303.svg'],
        ],
    ],
    [
        'label' => 'Laporan',
        'icon' => '6e77f9a0c4f0845c.svg',
        'ability' => 'view-order-reports',
        'children' => [
            ['label' => 'Laporan Penjualan', 'route' => 'admin.reports.index', 'ability' => 'view-order-reports', 'icon' => '6e77f9a0c4f0845c.svg'],
            ['label' => 'Ekspor Laporan', 'route' => 'admin.reports.export', 'ability' => 'view-order-reports', 'icon' => '8a0de8bd55c1d8c9.svg'],
        ],
    ],
    [
        'label' => 'Pengaturan',
        'icon' => 'fe65a24ac4be4493.svg',
        'ability' => 'manage-settings',
        'children' => [
            ['label' => 'Pengaturan Toko', 'route' => 'admin.settings.index', 'ability' => 'manage-settings', 'icon' => 'fe65a24ac4be4493.svg'],
            ['label' => 'Integrasi', 'route' => 'admin.settings.integrations', 'ability' => 'manage-settings', 'icon' => '00a7190f115b1bed.svg'],
            ['label' => 'Hak Akses Admin', 'route' => 'admin.settings.roles', 'ability' => 'manage-settings', 'icon' => '330c9a5d0cf57e46.svg'],
            ['label' => 'Log Aktivitas', 'route' => 'admin.settings.activity', 'ability' => 'view-order-logs', 'icon' => '8a0de8bd55c1d8c9.svg'],
        ],
    ],
];
