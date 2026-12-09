{{-- House Nominations of one House, every post, A4 landscape through mPDF. --}}
<style>
    body { font-family: dejavusans, "DejaVu Sans", Arial, sans-serif; font-size: 8.5pt; color: #111; }
    h1 { font-size: 12pt; margin: 0 0 2pt; }
    h2 { font-size: 10pt; margin: 10pt 0 3pt; }
    .sub { color: #555; margin-bottom: 4pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 0.6pt solid #666; padding: 3pt 4pt; vertical-align: top; }
    th { background: #004384; color: #fff; text-align: left; }
    tr.withdrawn td { color: #777; }
</style>

<h1>House Nominations · {{ $info->house }} · {{ $info->course }}</h1>
<div class="sub">Exported {{ $exportDate }} · submitted nominations: self, peer nominations the OT accepted, and DN/ADN nominations</div>

@foreach ($posts as $post)
    <h2>{{ $post->title }}</h2>
    <div class="sub">
        {{ $post->submitted }} nominated · {{ $post->seats }} seat{{ $post->seats > 1 ? 's' : '' }}@if ($post->submitted < $post->seats) · short by {{ $post->seats - $post->submitted }}@endif
        · Women {{ $post->women }} · Men {{ $post->men }}@if ($post->min) · needs {{ $post->min }} each @endif
    </div>
    <table>
        <thead>
            <tr>
                <th>S No.</th><th>Officer Trainee</th><th>OT Code</th><th>Gender</th><th>Also nominated for</th>
                <th>Source</th><th>Submitted on</th><th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($post->rows->values() as $i => $row)
                @php $c = \App\Exports\HouseNominationExport::cells($post, $row, $i + 1); @endphp
                <tr class="{{ $row->status === 'WITHDRAWN' ? 'withdrawn' : '' }}">
                    @foreach (array_slice($c, 1) as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="8">No nominations.</td></tr>
            @endforelse
        </tbody>
    </table>
@endforeach
