<?php

namespace App\Imports;

use App\Models\SparepartBranch;
use App\Support\PurchaseRequestStockRule;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Reads the purchase request form's Excel file. Nothing is saved; the form saves the lines. */
class PurchaseRequestLinesImport implements ToCollection, WithHeadingRow, WithMultipleSheets
{
    public const MAX_ROWS = 100;
    public const MAX_QTY = 999999999;

    /** @var array<int, array{sparepart_branch_id:int, sparepart_code:string, sparepart_name:string, qty:int, available_qty:float, minimum_stock:float}> */
    public array $lines = [];

    /** @var array<int, string> */
    public array $errors = [];

    protected int $branchId;

    public function __construct(int $branchId)
    {
        $this->branchId = $branchId;
    }

    /** Only the first sheet holds the lines; extra sheets (notes, lists) are ignored. */
    public function sheets(): array
    {
        return [0 => $this];
    }

    public function collection(Collection $rows)
    {
        $isBlank = function ($row) {
            return trim((string) ($row['kode_sparepart'] ?? '')) === ''
                && trim((string) ($row['qty_diminta'] ?? '')) === '';
        };

        $meaningfulCount = $rows->reject($isBlank)->count();

        if ($meaningfulCount === 0) {
            $this->errors[] = 'File tidak berisi baris sparepart yang bisa diimport.';

            return;
        }

        if ($meaningfulCount > self::MAX_ROWS) {
            $this->errors[] = 'Jumlah baris (' . $meaningfulCount . ') melebihi batas maksimal ' . self::MAX_ROWS . ' baris.';

            return;
        }

        $seenCodes = [];

        foreach ($rows as $index => $row) {
            if ($isBlank($row)) {
                continue;
            }

            $rowNumber = $index + 2;
            $code = trim((string) ($row['kode_sparepart'] ?? ''));
            $qtyRaw = $row['qty_diminta'] ?? null;

            if ($code === '') {
                $this->errors[] = "Baris {$rowNumber}: Kode sparepart harus diisi.";

                continue;
            }

            if ($message = $this->qtyViolation($qtyRaw)) {
                $this->errors[] = "Baris {$rowNumber}: {$message}";

                continue;
            }

            $key = mb_strtolower($code);
            if (isset($seenCodes[$key])) {
                $this->errors[] = "Baris {$rowNumber}: Kode sparepart \"{$code}\" dobel (sudah ada di baris {$seenCodes[$key]}).";

                continue;
            }
            $seenCodes[$key] = $rowNumber;

            $sparepartBranch = SparepartBranch::where('branch_id', $this->branchId)
                ->where('is_active', true)
                ->whereHas('sparepart', fn ($query) => $query->where('code', $code))
                ->with(['sparepart', 'stock'])
                ->first();

            if (! $sparepartBranch) {
                $this->errors[] = "Baris {$rowNumber}: Sparepart dengan kode \"{$code}\" tidak ditemukan atau tidak aktif di cabang ini.";

                continue;
            }

            $available = $sparepartBranch->stock ? (float) $sparepartBranch->stock->available_qty : 0.0;
            $minimum = (float) $sparepartBranch->minimum_stock;

            if ($message = PurchaseRequestStockRule::violation($available, $minimum)) {
                $this->errors[] = "Baris {$rowNumber} ({$sparepartBranch->sparepart->code}): {$message}";

                continue;
            }

            $this->lines[] = [
                'sparepart_branch_id' => $sparepartBranch->id,
                'sparepart_code' => $sparepartBranch->sparepart->code,
                'sparepart_name' => $sparepartBranch->sparepart->name,
                'qty' => (int) $qtyRaw,
                'available_qty' => $available,
                'minimum_stock' => $minimum,
            ];
        }
    }

    /** @param mixed $raw the cell value: a number for numeric cells, a string for text cells */
    private function qtyViolation($raw): ?string
    {
        $qty = trim((string) $raw);

        if ($qty === '') {
            return 'Qty diminta harus diisi.';
        }
        // In a text cell "1.000" means a thousand to the person typing it but 1 to PHP: refuse, never guess.
        if (is_string($raw) && preg_match('/^-?\d+([.,]\d+)+$/', $qty)) {
            return 'Qty diminta harus ditulis tanpa titik atau koma (mis. 1000).';
        }
        if (! is_numeric($qty) || (is_string($raw) && ! preg_match('/^-?\d+$/', $qty))) {
            return 'Qty diminta harus berupa angka.';
        }
        if (floor((float) $qty) !== (float) $qty) {
            return 'Qty diminta harus berupa bilangan bulat, tidak boleh desimal.';
        }
        if ((float) $qty < 1) {
            return 'Qty diminta minimal 1.';
        }
        if ((float) $qty > self::MAX_QTY) {
            return 'Qty diminta maksimal ' . self::MAX_QTY . '.';
        }

        return null;
    }
}
