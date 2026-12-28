{{-- House wise Champion tables: a lead column, then clickable Gold / Silver / Bronze counts and a totals row.
     $lead (heading), $rows (label, gold, silver, bronze, total), $totals, $noun (singular), $medalLink (fn(row, medal): url). --}}
@php $count = $rows->count(); @endphp
<div class="table-responsive">
    <table class="table align-middle mb-0 am-report-table am-total-table">
        <thead>
            <tr>
                <th scope="col" style="width:40%">{{ $lead }}</th>
                <th scope="col" class="text-center">Gold</th>
                <th scope="col" class="text-center">Silver</th>
                <th scope="col" class="text-center">Bronze</th>
                <th scope="col" class="text-center">Total Medals</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->label }}</td>
                    @include('admin.athletics.partials.medal_cells', ['row' => $row, 'link' => fn ($medal) => $medalLink($row, $medal)])
                </tr>
            @empty
                <tr><td colspan="5" class="text-center am-fact__label py-4">No results recorded yet.</td></tr>
            @endforelse
        </tbody>
        @if ($count)
            <tfoot>
                <tr>
                    <th scope="row">All {{ $count }} {{ \Illuminate\Support\Str::plural($noun, $count) }}</th>
                    <th class="text-center">{{ $totals->gold }}</th>
                    <th class="text-center">{{ $totals->silver }}</th>
                    <th class="text-center">{{ $totals->bronze }}</th>
                    <th class="text-center">{{ $totals->total }}</th>
                </tr>
            </tfoot>
        @endif
    </table>
</div>
@if ($count)
    <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 am-fact__label">
        <span>Showing {{ $count }} of {{ $count }} {{ \Illuminate\Support\Str::plural($noun, $count) }}</span>
        <span class="text-primary">Medal counts are clickable</span>
    </div>
@endif
