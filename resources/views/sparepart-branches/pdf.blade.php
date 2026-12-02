@extends('layouts.print')
@section('report-title', 'Master Sparepart')
@section('filter-summary', $filterSummary)
@section('note')
    @if ($truncated)
        <p class="print-note">Data melebihi 1.000 baris, ditampilkan sebagian. Gunakan Export Excel untuk data lengkap.</p>
    @endif
@endsection
@section('table')
    <table class="print-table">
        <thead>
            <tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Rak</th><th>Harga Jual</th><th>Stok Min</th><th>Stok Tersedia</th><th>Status</th></tr>
        </thead>
        <tbody>
            @forelse ($sparepartBranches as $sparepartBranch)
                <tr>
                    <td>{{ $sparepartBranch->sparepart->code }}</td>
                    <td>{{ $sparepartBranch->sparepart->name }}</td>
                    <td>{{ optional($sparepartBranch->sparepart->category)->name ?? '-' }}</td>
                    <td>{{ optional($sparepartBranch->rack)->code ?? '-' }}</td>
                    <td style="text-align: right;">{{ number_format($sparepartBranch->selling_price, 0, ',', '.') }}</td>
                    <td style="text-align: right;">{{ number_format($sparepartBranch->minimum_stock, 0, ',', '.') }}</td>
                    <td style="text-align: right;">{{ number_format((float) optional($sparepartBranch->stock)->available_qty, 0, ',', '.') }}</td>
                    <td>{{ $sparepartBranch->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                </tr>
            @empty
                <tr><td colspan="8">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
