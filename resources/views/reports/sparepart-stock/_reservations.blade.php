@php($reportQuery = \App\Reports\StockReservationReportQuery::class)
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div>
                <div class="stat-value">{{ number_format($reservationSummary->total_pkb, 0, ',', '.') }}</div>
                <div class="stat-label">PKB Menahan Stok</div>
            </div>
            <i class="bi bi-clipboard-check stat-icon"></i>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div>
                <div class="stat-value">{{ number_format((float) $reservationSummary->total_qty, 0, ',', '.') }}</div>
                <div class="stat-label">Total Qty Direservasi</div>
            </div>
            <i class="bi bi-lock stat-icon"></i>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div>
                <div class="stat-value">{{ $reservationSummary->oldest_reserved_at ? number_format($reportQuery::ageInDays($reservationSummary->oldest_reserved_at), 0, ',', '.') : '-' }}</div>
                <div class="stat-label">Reservasi Tertua (hari)</div>
            </div>
            <i class="bi bi-hourglass-split stat-icon"></i>
        </div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Kode</th>
                    <th>Nama Sparepart</th>
                    <th>Cabang</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reservationGroups as $group)
                    <tr>
                        <td class="text-nowrap fw-semibold"><code>{{ $group->sparepart_code }}</code></td>
                        <td class="fw-semibold">{{ $group->sparepart_name }}</td>
                        <td>{{ $group->branch_name }}</td>
                    </tr>
                    <tr>
                        <td colspan="3" class="bg-body-tertiary ps-4 ps-md-5 pe-3 pt-2 pb-3">
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered bg-body align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Tgl PKB</th>
                                            <th>Umur (hari)</th>
                                            <th>No PKB</th>
                                            <th>Status PKB</th>
                                            <th>Nopol</th>
                                            <th>Kendaraan</th>
                                            <th>Customer</th>
                                            <th class="text-end">Qty Reservasi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($group->lines as $reservation)
                                            <tr>
                                                <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($reservation->work_order_date)->format('d/m/Y') }}</td>
                                                <td>{{ number_format($reportQuery::ageInDays($reservation->reserved_at), 0, ',', '.') }}</td>
                                                <td class="text-nowrap"><a href="{{ route('work-orders.show', $reservation->work_order_id) }}">{{ $reservation->work_order_number }}</a></td>
                                                <td class="text-nowrap">{{ $reportQuery::statusLabel($reservation->work_order_status) }}</td>
                                                <td class="text-nowrap"><code>{{ $reservation->plate_number ?: '-' }}</code></td>
                                                <td>{{ $reportQuery::vehicleName($reservation) }}</td>
                                                <td>{{ $reservation->customer_name }}</td>
                                                <td class="text-end">{{ number_format((float) $reservation->reserved_qty, 0, ',', '.') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="p-0">
                            @include('partials.empty-state', [
                                'icon' => 'bi-lock',
                                'title' => 'Tidak ada stok yang direservasi PKB',
                                'description' => 'Tidak ada reservasi aktif yang cocok dengan filter saat ini.',
                                'ctaVisible' => false,
                                'ctaRoute' => '',
                                'ctaLabel' => '',
                            ])
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3">
    {{ $reservationGroups->links() }}
</div>
