<?php

namespace App\Exports;

use App\Reports\WorkshopPerformanceByCategory;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * "Performance Bengkel" sheet laid out like the workshop's own spreadsheet: branch title, report
 * title, a bordered Performance By / Bulan / Nilai block, then the "Type Of Job" and
 * "Kelompok Sparepart" tables with two-row headers and a SUM-formula TOTAL row.
 */
class WorkshopPerformanceByCategoryExport implements FromArray, WithEvents
{
    protected array $data;

    /**
     * @param array $data performanceReport, performanceTitle, performanceMeta, entryHeading, measure
     */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function array(): array
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $report = $this->data['performanceReport'];

                $sheet->setCellValue('A1', $this->data['performanceTitle']);
                $sheet->setCellValue('A2', 'Laporan Performance Bengkel');
                $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(16);

                $row = 3;
                foreach ($this->data['performanceMeta'] as $label => $value) {
                    $sheet->setCellValue("A{$row}", $label);
                    $sheet->setCellValue("B{$row}", $value);
                    $row++;
                }
                $sheet->getStyle('A3')->getFont()->setBold(true);
                $this->border($sheet, 'A3:B' . ($row - 1));

                $nextRow = $this->writeTable($sheet, 7, $report['serviceColumns'], $report['jobRows'], $report['jobTotal'], $this->data['entryHeading'], 'Type Of Job');
                $this->writeTable($sheet, $nextRow + 1, $report['sparepartColumns'], $report['partRows'], $report['partTotal'], ['TOTAL', 'PART'], 'Kelompok Sparepart');

                $sheet->getColumnDimension('A')->setWidth(28);
                $lastColumn = 2 + max(count($report['serviceColumns']), count($report['sparepartColumns']), 1);
                for ($column = 2; $column <= $lastColumn; $column++) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setWidth(17);
                }
            },
        ];
    }

    /**
     * @return int the first row after the table
     */
    protected function writeTable(Worksheet $sheet, int $top, array $columns, array $rows, array $total, array $heading, string $groupLabel): int
    {
        $lastIndex = 2 + max(count($columns), 1);
        $lastColumn = Coordinate::stringFromColumnIndex($lastIndex);
        $second = $top + 1;

        $sheet->setCellValue("A{$top}", 'KETERANGAN');
        $sheet->mergeCells("A{$top}:A{$second}");
        $sheet->setCellValue("B{$top}", $heading[0]);
        $sheet->setCellValue("B{$second}", $heading[1]);
        $sheet->setCellValue("C{$top}", $groupLabel);
        $sheet->mergeCells("C{$top}:{$lastColumn}{$top}");
        foreach ($columns as $index => $column) {
            $sheet->setCellValueByColumnAndRow(3 + $index, $second, $column['name']);
        }
        $sheet->getStyle("A{$top}:{$lastColumn}{$second}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $first = $second + 1;
        $current = $first;
        foreach ($rows as $row) {
            $sheet->setCellValue("A{$current}", $row['label']);
            $sheet->setCellValue("B{$current}", (float) $row['entry']);
            foreach ($columns as $index => $column) {
                $sheet->setCellValueByColumnAndRow(3 + $index, $current, (float) ($row['cells'][$column['key']] ?? 0));
            }
            $current++;
        }

        $sheet->setCellValue("A{$current}", $total['label']);
        for ($index = 2; $index <= $lastIndex; $index++) {
            $letter = Coordinate::stringFromColumnIndex($index);
            $sheet->setCellValue("{$letter}{$current}", $current > $first ? "=SUM({$letter}{$first}:{$letter}" . ($current - 1) . ')' : 0);
        }

        $sheet->getStyle("B{$first}:{$lastColumn}{$current}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        if ($this->data['measure'] === WorkshopPerformanceByCategory::MEASURE_AMOUNT) {
            $sheet->getStyle("B{$first}:{$lastColumn}{$current}")->getNumberFormat()->setFormatCode('#,##0');
        }
        $this->border($sheet, "A{$top}:{$lastColumn}{$current}");

        return $current + 1;
    }

    protected function border(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    }
}
