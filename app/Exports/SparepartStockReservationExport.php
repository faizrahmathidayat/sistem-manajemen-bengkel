<?php

namespace App\Exports;

use App\Reports\StockReservationReportQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Events\AfterSheet;

class SparepartStockReservationExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithEvents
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

    public function headings(): array
    {
        return ['Kode', 'Nama Sparepart', 'Cabang', 'Tgl PKB', 'Umur (hari)', 'No PKB', 'Status PKB', 'Nopol', 'Kendaraan', 'Customer', 'Qty Reservasi'];
    }

    public function map($row): array
    {
        return [
            $row->sparepart_code,
            $row->sparepart_name,
            $row->branch_name,
            Carbon::parse($row->work_order_date)->format('d/m/Y'),
            StockReservationReportQuery::ageInDays($row->reserved_at),
            $row->work_order_number,
            StockReservationReportQuery::statusLabel($row->work_order_status),
            $row->plate_number ?: '-',
            StockReservationReportQuery::vehicleName($row),
            $row->customer_name,
            (float) $row->reserved_qty,
        ];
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
            },
        ];
    }
}
