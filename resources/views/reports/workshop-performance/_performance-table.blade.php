<div class="table-responsive mb-4">
    <table class="table table-sm table-bordered align-middle mb-0">
        <thead>
            <tr>
                <th rowspan="2" class="text-center align-middle">KETERANGAN</th>
                <th class="text-center">{{ $heading[0] }}</th>
                <th colspan="{{ max(count($columns), 1) }}" class="text-center">{{ $groupLabel }}</th>
            </tr>
            <tr>
                <th class="text-center">{{ $heading[1] }}</th>
                @forelse ($columns as $column)
                    <th class="text-center">{{ $column['name'] }}</th>
                @empty
                    <th class="text-center text-muted">-</th>
                @endforelse
            </tr>
        </thead>
        <tbody>
            @foreach (array_merge($rows, [$total]) as $row)
                <tr class="{{ $loop->last ? 'fw-semibold' : '' }}">
                    <td class="py-1">{{ $row['label'] }}</td>
                    <td class="py-1 text-center">{{ \App\Reports\WorkshopPerformanceByCategory::formatValue($row['entry'], $measure) }}</td>
                    @forelse ($columns as $column)
                        <td class="py-1 text-center">{{ \App\Reports\WorkshopPerformanceByCategory::formatValue($row['cells'][$column['key']] ?? 0, $measure) }}</td>
                    @empty
                        <td class="py-1"></td>
                    @endforelse
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
