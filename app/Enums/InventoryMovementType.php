<?php

namespace App\Enums;

enum InventoryMovementType: string
{
    case InitialStock = 'initial_stock';
    case StockIn = 'stock_in';
    case StockAdjustment = 'stock_adjustment';
    case OrderDeduction = 'order_deduction';
    case OrderRelease = 'order_release';

    public function label(): string
    {
        return match ($this) {
            self::InitialStock => 'Stok awal',
            self::StockIn => 'Stok masuk',
            self::StockAdjustment => 'Penyesuaian stok',
            self::OrderDeduction => 'Pengurangan pesanan',
            self::OrderRelease => 'Pengembalian stok',
        };
    }
}
