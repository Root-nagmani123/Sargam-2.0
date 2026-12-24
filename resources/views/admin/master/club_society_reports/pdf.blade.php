{{-- Reports → Nomination Summary as PDF (BRD Addendum v1.1 H-08), A4 landscape through mPDF.
     Either the matrix ($summary) or one list ($list). --}}
<style>
    body { font-family: dejavusans, "DejaVu Sans", Arial, sans-serif; font-size: 8.5pt; color: #111; }
    h1 { font-size: 12pt; margin: 0 0 2pt; }
    .sub { color: #555; margin-bottom: 8pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 0.6pt solid #666; padding: 3pt 4pt; vertical-align: top; }
    th { background: #004384; color: #fff; text-align: left; }
    td.n, th.n { text-align: center; }
    .short { color: #c00000; font-weight: bold; }
    tr.total td { font-weight: bold; background: #eef1f5; }
    .note { color: #555; font-size: 7.5pt; }
</style>

@if ($summary)
    <h1>Nomination Summary · {{ $course->name }}</h1>
    <div class="sub">
        Exported {{ $exportDate }}
        @if ($summary->closeAt) · nominations closed {{ $summary->closeAt->format('d/m/Y, h:i A') }} @endif
        · {{ $summary->cards->total }} nominations from {{ $summary->cards->ots }} OTs
        ({{ $summary->cards->twoPosts }} for 2 posts) · DN/ADN {{ $summary->cards->dnAdn }} · by another OT {{ $summary->cards->peer }}
    </div>
    <table>
        <thead>
            <tr>
                <th>House</th>
                @foreach ($summary->posts as $p)
                    <th class="n">{{ $p->title }}<br>{{ $p->seats }} {{ $p->seats === 1 ? 'seat' : 'seats' }}</th>
                @endforeach
                <th class="n">Total nominations</th><th class="n">OTs who nominated</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($summary->houses as $h)
                @php $c = $summary->cells[$h->pk]; @endphp
                <tr>
                    <td>{{ $h->name }} House</td>
                    @foreach ($summary->posts as $p)
                        @php $n = (int) ($c->posts[$p->pk] ?? 0); @endphp
                        <td class="n {{ $n < $p->seats ? 'short' : '' }}">{{ $n }}</td>
                    @endforeach
                    <td class="n">{{ $c->total }}</td><td class="n">{{ $c->ots }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td>All houses</td>
                @foreach ($summary->posts as $p)
                    <td class="n">{{ (int) ($summary->all->posts[$p->pk] ?? 0) }}</td>
                @endforeach
                <td class="n">{{ $summary->all->total }}</td><td class="n">{{ $summary->all->ots }}</td>
            </tr>
        </tbody>
    </table>
    <p class="note">A red number means fewer nominations than seats. Self, DN/ADN and accepted OT nominations are counted; declined, withdrawn and expired requests are not.</p>
@else
    <h1>{{ $list->title }} · {{ $course->name }}</h1>
    <div class="sub">
        Exported {{ $exportDate }} · seats {{ $list->cards->seats }} · {{ $list->cards->nominations }} nominations from {{ $list->cards->ots }} OTs
        · women {{ $list->cards->women }}, men {{ $list->cards->men }} · self {{ $list->cards->self }}, by OT {{ $list->cards->peer }}, DN/ADN {{ $list->cards->dnAdn }}
    </div>
    <table>
        <thead>
            <tr>
                <th>S No.</th><th>Officer Trainee</th><th>OT Code</th><th>Gender</th>
                @if (! $list->house)<th>House</th>@endif
                @if (! $list->post)<th>Post</th>@endif
                <th>Source</th><th>Also nominated for</th><th>Nominated on</th><th>Result</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($list->items as $r)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $r->name }}</td>
                    <td>{{ $r->code }}</td>
                    <td>{{ $r->gender }}</td>
                    @if (! $list->house)<td>{{ $r->house }}</td>@endif
                    @if (! $list->post)<td>{{ $r->post }}</td>@endif
                    <td>{{ $r->sourceLabel }}</td>
                    <td>{{ $r->also ?: '—' }}</td>
                    <td>{{ $r->on ? $r->on->format('d/m/Y') : '' }}</td>
                    <td>{{ $r->result }}@if ($r->note)<br><span class="note">{{ $r->note }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="10">No nominations.</td></tr>
            @endforelse
        </tbody>
    </table>
@endif
