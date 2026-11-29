<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Purchase requests are only for items that ran low, judged on AVAILABLE stock (on hand minus what
 * PKBs reserved): below the branch's minimum stock, or - for items with no minimum (0) - used up.
 * The PHP check (form validation, re-check inside the saving transaction, Excel import) and the
 * SQL filter (sparepart search) live together here so they always give the same answer.
 */
class PurchaseRequestStockRule
{
    /** @return string|null the refusal message, or null when the item may be requested */
    public static function violation(float $available, float $minimum): ?string
    {
        if ($available < $minimum || ($minimum <= 0 && $available <= 0)) {
            return null;
        }

        if ($minimum <= 0) {
            return 'Stok tersedia ' . self::plain($available) . ' belum habis. Barang dengan stok minimal 0 hanya dapat diminta saat stok tersedianya habis.';
        }

        return 'Stok tersedia ' . self::plain($available) . ' belum di bawah stok minimal ' . self::plain($minimum)
            . '. Permintaan hanya untuk barang yang stok tersedianya di bawah stok minimal.';
    }

    /** The same rule as violation(), for use inside whereHas('stock', ...) on SparepartBranch. */
    public static function constrain(Builder $stockQuery): void
    {
        $available = 'sparepart_branch_stocks.on_hand_qty - sparepart_branch_stocks.reserved_qty';

        // One pair of brackets around the whole OR: it sits next to the relation's join condition.
        $stockQuery->whereRaw(
            "({$available} < sparepart_branches.minimum_stock"
            . " OR (sparepart_branches.minimum_stock <= 0 AND {$available} <= 0))"
        );
    }

    private static function plain(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
