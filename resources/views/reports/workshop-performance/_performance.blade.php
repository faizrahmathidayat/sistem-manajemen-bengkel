{{-- "Performance Bengkel" view: laid out like the workshop's own spreadsheet (title, filter block, two tables). --}}
<div class="card">
    <div class="card-body">
        <h2 class="h4 fw-bold mb-1">{{ $performanceTitle }}</h2>
        <h3 class="h5 fw-bold mb-3">Laporan Performance Bengkel</h3>

        <table class="table table-sm table-bordered w-auto mb-4">
            <tbody>
                @foreach ($performanceMeta as $label => $value)
                    <tr>
                        <td class="py-1 pe-5 {{ $loop->first ? 'fw-semibold' : '' }}">{{ $label }}</td>
                        <td class="py-1 pe-5">{{ $value }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @include('reports.workshop-performance._performance-table', [
            'columns' => $performanceReport['serviceColumns'],
            'rows' => $performanceReport['jobRows'],
            'total' => $performanceReport['jobTotal'],
            'heading' => $entryHeading,
            'groupLabel' => 'Type Of Job',
        ])

        @include('reports.workshop-performance._performance-table', [
            'columns' => $performanceReport['sparepartColumns'],
            'rows' => $performanceReport['partRows'],
            'total' => $performanceReport['partTotal'],
            'heading' => ['TOTAL', 'PART'],
            'groupLabel' => 'Kelompok Sparepart',
        ])
    </div>
</div>
