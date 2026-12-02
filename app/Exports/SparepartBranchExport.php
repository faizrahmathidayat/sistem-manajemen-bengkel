<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Events\AfterSheet;

class SparepartBranchExport implements FromQuery, WithHeadings, WithMapping, WithChunkReading, WithColumnFormatting, ShouldAutoSize, WithEvents
{
    protected Builder $query;
    protected string $filterSummary;

    public function __construct(Builder $query, string $filterSummary)
    {
        $this->query = $query;
        $this->filterSummary = $filterSummary;
    }

    public function query()
    {
        return $this->query;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function headings(): array
    {
        return ['Kode', 'Nama', 'Kategori', 'Rak', 'Harga Jual', 'Stok Min', 'Stok Tersedia', 'Status'];
    }

    public function map($sparepartBranch): array
    {
        return [
            $sparepartBranch->sparepart->code,
            $sparepartBranch->sparepart->name,
            optional($sparepartBranch->sparepart->category)->name ?? '-',
            optional($sparepartBranch->rack)->code ?? '-',
            (float) $sparepartBranch->selling_price,
            (float) $sparepartBranch->minimum_stock,
            (float) optional($sparepartBranch->stock)->available_qty,
            $sparepartBranch->is_active ? 'Aktif' : 'Nonaktif',
        ];
    }

    public function columnFormats(): array
    {
        return ['E' => '#,##0', 'F' => '#,##0', 'G' => '#,##0'];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = $sheet->getHighestColumn();
                $sheet->insertNewRowBefore(1, 1);
                $sheet->mergeCells("A1:{$lastColumn}1");
                $sheet->setCellValue('A1', $this->filterSummary);
                $sheet->getStyle('A1')->getFont()->setBold(true);
                $sheet->getStyle("A2:{$lastColumn}2")->getFont()->setBold(true);
            },
        ];
    }
}
