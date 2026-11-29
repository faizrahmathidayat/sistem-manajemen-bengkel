<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PurchaseRequestLineImportTemplateExport implements FromArray, WithHeadings, ShouldAutoSize, WithStyles, WithColumnFormatting
{
    public function headings(): array
    {
        return ['Kode Sparepart', 'Qty Diminta'];
    }

    public function array(): array
    {
        return [
            ['SPR-00001', 10],
        ];
    }

    /** Codes stay text, so Excel does not drop the leading zeros of an all-digit code. */
    public function columnFormats(): array
    {
        // 'A:A' styles the whole column; 'A' alone would only reach the rows filled above.
        return ['A:A' => NumberFormat::FORMAT_TEXT];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
