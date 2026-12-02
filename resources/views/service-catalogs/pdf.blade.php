@extends('layouts.print')
@section('report-title', 'Master Jasa Service')
@section('filter-summary', $filterSummary)
@section('note')
    @if ($truncated)
        <p class="print-note">Data melebihi 1.000 baris, ditampilkan sebagian. Gunakan Export Excel untuk data lengkap.</p>
    @endif
@endsection
@section('table')
    <table class="print-table">
        <thead>
            <tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Harga Default</th><th>Status</th></tr>
        </thead>
        <tbody>
            @forelse ($serviceCatalogs as $serviceCatalog)
                <tr>
                    <td>{{ $serviceCatalog->code }}</td>
                    <td>{{ $serviceCatalog->name }}</td>
                    <td>{{ optional($serviceCatalog->category)->name ?? '-' }}</td>
                    <td style="text-align: right;">{{ number_format($serviceCatalog->default_price, 0, ',', '.') }}</td>
                    <td>{{ $serviceCatalog->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
