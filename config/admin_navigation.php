<?php

/**
 * Figma admin sidebar sections, primary routes and related pages.
 * Each entry uses the same permission ability as its actual route.
 */
return [
    [
        'label' => 'Operasional Toko',
        'items' => [
            ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'ability' => 'dashboard', 'icon' => '9e393c78529580d3.svg', 'active_icon' => '699609f53b0ac986.svg'],
            ['label' => 'Produk', 'route' => 'admin.products.index', 'ability' => 'view-catalog', 'icon' => '889684a9d68f3b18.svg', 'active_icon' => 'b23c97beb53db9c8.svg', 'matches' => ['admin.products.*']],
            ['label' => 'Kategori', 'route' => 'admin.categories.index', 'ability' => 'view-catalog', 'icon' => '67758af4d6f5f15b.svg', 'matches' => ['admin.categories.*']],
            ['label' => 'Brand', 'route' => 'admin.brands.index', 'ability' => 'view-catalog', 'icon' => '6e77f9a0c4f0845c.svg', 'matches' => ['admin.brands.*']],
            ['label' => 'Stok', 'route' => 'admin.inventory.index', 'ability' => 'view-inventory', 'icon' => '6e77f9a0c4f0845c.svg', 'matches' => ['admin.inventory.*']],
            ['label' => 'Pesanan', 'route' => 'admin.orders.index', 'ability' => 'view-orders', 'icon' => 'ce3880847a640233.svg', 'matches' => ['admin.orders.*'], 'badge' => 'orders'],
            ['label' => 'Pembayaran', 'route' => 'admin.payments.index', 'ability' => 'view-payments', 'icon' => '3950f02efc49b0ce.svg', 'matches' => ['admin.payments.*']],
            ['label' => 'Metode Pembayaran', 'route' => 'admin.payment-methods.index', 'ability' => 'manage-settings', 'icon' => '3950f02efc49b0ce.svg', 'matches' => ['admin.payment-methods.*']],
            ['label' => 'Pelanggan', 'route' => 'admin.customers.index', 'ability' => 'view-customers', 'icon' => 'bb6026095dad04ff.svg', 'matches' => ['admin.customers.*']],
        ],
    ],
    [
        'label' => 'Pengiriman',
        'items' => [
            ['label' => 'Pengiriman Reguler', 'route' => 'admin.shipments.index', 'ability' => 'view-orders', 'icon' => 'ce3880847a640233.svg', 'matches' => ['admin.shipments.index']],
            ['label' => 'Instant Planet Shoes', 'route' => 'admin.instant.index', 'ability' => 'view-instant-delivery', 'icon' => '0e800cc7065ba7f6.svg', 'matches' => ['admin.instant.*']],
            ['label' => 'Histori Pengiriman', 'route' => 'admin.shipments.history', 'ability' => 'view-orders', 'icon' => '6e77f9a0c4f0845c.svg', 'matches' => ['admin.shipments.history']],
        ],
    ],
    [
        'label' => 'Layanan & Konten',
        'items' => [
            ['label' => 'Membership', 'route' => 'admin.members.index', 'ability' => 'manage-members', 'icon' => 'bb6026095dad04ff.svg', 'matches' => ['admin.members.*']],
            ['label' => 'Event', 'route' => 'admin.events.index', 'ability' => 'manage-content', 'icon' => '0e800cc7065ba7f6.svg', 'matches' => ['admin.events.*']],
            ['label' => 'Pengaduan', 'route' => 'admin.complaints.index', 'ability' => 'manage-support', 'icon' => 'a869eae8eaaafff6.svg', 'matches' => ['admin.complaints.*', 'admin.reviews.*'], 'badge' => 'complaints'],
            ['label' => 'Retur & Penukaran', 'route' => 'admin.returns.index', 'ability' => 'manage-support', 'icon' => 'ce3880847a640233.svg', 'matches' => ['admin.returns.*']],
            ['label' => 'Promo & voucher', 'route' => 'admin.promotions.index', 'ability' => 'manage-promotions', 'icon' => '3950f02efc49b0ce.svg', 'matches' => ['admin.promotions.*']],
            ['label' => 'Konten website', 'route' => 'admin.content.index', 'ability' => 'manage-content', 'icon' => 'b46a0bb4bf73217a.svg', 'matches' => ['admin.content.*', 'admin.banners.*', 'admin.branches.*']],
        ],
    ],
    [
        'label' => 'Menu AI',
        'items' => [
            ['label' => 'Pengaturan AI', 'route' => 'admin.ai.settings.index', 'ability' => 'manage-ai', 'icon' => 'bb6026095dad04ff.svg', 'matches' => ['admin.ai.settings.*']],
        ],
    ],
    [
        'label' => 'Pengelolaan',
        'items' => [
            ['label' => 'Super Admin Control Center', 'route' => 'admin.control-center', 'ability' => 'manage-settings', 'super_admin_only' => true, 'icon' => 'bb6026095dad04ff.svg', 'matches' => ['admin.control-center']],
            ['label' => 'Laporan', 'route' => 'admin.reports.index', 'ability' => 'view-order-reports', 'icon' => '3950f02efc49b0ce.svg', 'matches' => ['admin.reports.*']],
            ['label' => 'Backup & Restore', 'route' => 'admin.backups.index', 'ability' => 'view-backups', 'icon' => '6e77f9a0c4f0845c.svg', 'matches' => ['admin.backups.*']],
            ['label' => 'Pengaturan', 'route' => 'admin.settings.index', 'ability' => 'manage-settings', 'icon' => 'bb6026095dad04ff.svg', 'matches' => ['admin.settings.*'], 'fallback' => ['route' => 'admin.settings.activity', 'ability' => 'view-order-logs']],
        ],
    ],
];
