@extends('layouts.print')
@section('report-title', 'Laporan Stok')
@section('filter-summary', $filterSummary)
@section('note')
    @if ($truncated)
        <p class="print-note">Data melebihi 1.000 baris, ditampilkan sebagian. Gunakan Export Excel untuk data lengkap.</p>
    @endif
@endsection
@section('table')
    <table class="print-table">
        @if ($mode === 'reservasi')
            {{-- Full class names on purpose: a one-line php directive here would be paired by Blade with the end of the php blocks further down. --}}
            {{-- One block per sparepart: a header row (Kode / Nama Sparepart / Cabang), then its PKB rows, indented. --}}
            <tbody>
                @foreach ($reservations->groupBy('sparepart_branch_id') as $lines)
                    <tr>
                        <th colspan="2">{{ $lines->first()->sparepart_code }}</th><th colspan="4">{{ $lines->first()->sparepart_name }}</th><th colspan="3">{{ $lines->first()->branch_name }}</th>
                    </tr>
                    <tr>
                        <td style="border: none; width: 12px;"></td>
                        <td><strong>Tgl PKB</strong></td><td><strong>Umur (hari)</strong></td><td><strong>No PKB</strong></td><td><strong>Status PKB</strong></td>
                        <td><strong>Nopol</strong></td><td><strong>Kendaraan</strong></td><td><strong>Customer</strong></td><td><strong>Qty Reservasi</strong></td>
                    </tr>
                    @foreach ($lines as $reservation)
                        <tr>
                            <td style="border: none;"></td>
                            <td>{{ \Illuminate\Support\Carbon::parse($reservation->work_order_date)->format('d/m/Y') }}</td><td>{{ \App\Reports\StockReservationReportQuery::ageInDays($reservation->reserved_at) }}</td>
                            <td>{{ $reservation->work_order_number }}</td><td>{{ \App\Reports\StockReservationReportQuery::statusLabel($reservation->work_order_status) }}</td>
                            <td>{{ $reservation->plate_number ?: '-' }}</td><td>{{ \App\Reports\StockReservationReportQuery::vehicleName($reservation) }}</td><td>{{ $reservation->customer_name }}</td>
                            <td>{{ number_format((float) $reservation->reserved_qty, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        @elseif ($mode === 'detail')
            <thead>
                <tr><th>Kode</th><th>Nama Sparepart</th><th>Cabang</th><th>Rak</th><th>Stok Min</th><th>On-Hand</th><th>Reserved</th><th>Available</th><th>Harga Jual</th><th>Nilai Total</th><th>Status</th></tr>
            </thead>
            <tbody>
                @foreach ($sparepartBranches as $sparepartBranch)
                    @php
                        $onHand = (float) $sparepartBranch->on_hand_qty;
                        $reserved = (float) $sparepartBranch->reserved_qty;
                        $available = $onHand - $reserved;
                        $minimumStock = (float) $sparepartBranch->minimum_stock;
                        $sellingPrice = (float) $sparepartBranch->selling_price;
                        if ($onHand == 0.0) { $status = 'Habis'; }
                        elseif ($minimumStock > 0.0 && $available < $minimumStock) { $status = 'Kritis'; }
                        else { $status = 'Tersedia'; }
                    @endphp
                    <tr>
                        <td>{{ $sparepartBranch->sparepart->code }}</td><td>{{ $sparepartBranch->sparepart->name }}</td><td>{{ $sparepartBranch->branch->name }}</td><td>{{ optional($sparepartBranch->rack)->code ?? '-' }}</td>
                        <td>{{ number_format($minimumStock, 0, ',', '.') }}</td><td>{{ number_format($onHand, 0, ',', '.') }}</td><td>{{ number_format($reserved, 0, ',', '.') }}</td>
                        <td>{{ number_format($available, 0, ',', '.') }}</td><td>{{ number_format($sellingPrice, 0, ',', '.') }}</td><td>{{ number_format($onHand * $sellingPrice, 0, ',', '.') }}</td><td>{{ $status }}</td>
                    </tr>
                @endforeach
            </tbody>
        @else
            <thead>
                <tr><th>Kode</th><th>Nama Sparepart</th><th>Cabang</th><th>Rak</th><th>Stok Min</th><th>Stok On-Hand</th><th>Harga Jual</th><th>Nilai Inventaris</th><th>Status</th></tr>
            </thead>
            <tbody>
                @foreach ($sparepartBranches as $sparepartBranch)
                    @php
                        $onHand = (float) $sparepartBranch->on_hand_qty;
                        $reserved = (float) $sparepartBranch->reserved_qty;
                        $available = $onHand - $reserved;
                        $minimumStock = (float) $sparepartBranch->minimum_stock;
                        $sellingPrice = (float) $sparepartBranch->selling_price;
                        if ($onHand == 0.0) { $status = 'Habis'; }
                        elseif ($minimumStock > 0.0 && $available < $minimumStock) { $status = 'Kritis'; }
                        else { $status = 'Tersedia'; }
                    @endphp
                    <tr>
                        <td>{{ $sparepartBranch->sparepart->code }}</td><td>{{ $sparepartBranch->sparepart->name }}</td><td>{{ $sparepartBranch->branch->name }}</td><td>{{ optional($sparepartBranch->rack)->code ?? '-' }}</td>
                        <td>{{ number_format($minimumStock, 0, ',', '.') }}</td><td>{{ number_format($onHand, 0, ',', '.') }}</td>
                        <td>{{ number_format($sellingPrice, 0, ',', '.') }}</td><td>{{ number_format($onHand * $sellingPrice, 0, ',', '.') }}</td><td>{{ $status }}</td>
                    </tr>
                @endforeach
            </tbody>
        @endif
    </table>
@endsection
