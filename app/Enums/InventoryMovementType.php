<?php

namespace App\Enums;

enum InventoryMovementType: string
{
    case InitialStock = 'initial_stock';
    case StockIn = 'stock_in';
    case StockAdjustment = 'stock_adjustment';
    case OrderReservation = 'order_reservation';
    case OrderReservationRelease = 'order_reservation_release';
    case OrderDeduction = 'order_deduction';
    case OrderRelease = 'order_release';
    case ReturnRestock = 'return_restock';
    case ExchangeReservation = 'exchange_reservation';
    case ExchangeDeduction = 'exchange_deduction';
    case ExchangeRelease = 'exchange_release';
    case GiftAllocation = 'gift_allocation';

    public function label(): string
    {
        return match ($this) {
            self::InitialStock => 'Stok awal',
            self::StockIn => 'Stok masuk',
            self::StockAdjustment => 'Penyesuaian stok',
            self::OrderReservation => 'Reservasi pesanan',
            self::OrderReservationRelease => 'Pelepasan reservasi',
            self::OrderDeduction => 'Pengurangan pesanan',
            self::OrderRelease => 'Pengembalian stok',
            self::ReturnRestock => 'Restock barang retur',
            self::ExchangeReservation => 'Reservasi penukaran',
            self::ExchangeDeduction => 'Pengurangan penukaran',
            self::ExchangeRelease => 'Pelepasan reservasi penukaran',
            self::GiftAllocation => 'Hadiah member',
        };
    }
}
