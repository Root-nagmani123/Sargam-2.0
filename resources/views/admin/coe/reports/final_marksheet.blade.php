@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only): Ishita Rao's marksheet. --}}
@php
    $ots = [ // [name, roll no, serial, status]
        ['Vikram Joshi', 'FC101-005', '0005', 'Re-exam'], ['Rohan Das', 'FC101-006', '0006', 'Verified'],
        ['Sana Qureshi', 'FC101-009', '0009', 'Verified'], ['Ishita Rao', 'FC101-014', '0014', 'Verified'],
        ['Aditya Sen', 'FC101-017', '0017', 'Re-exam'], ['Meera Nair', 'FC101-021', '0021', 'Verified'],
        ['Arjun Pillai', 'FC101-039', '0039', 'Verified'], ['Kabir Malhotra', 'FC101-044', '0044', 'Verified'],
        ['Nikhil Reddy', 'FC101-052', '0052', 'Verified'], ['Priya Menon', 'FC101-063', '0063', 'Verified'],
        ['Farhan Ali', 'FC101-071', '0071', 'Verified'], ['Tara Singh', 'FC101-112', '0112', 'Verified'],
    ];
    $marks = [ // [#, subject, max, obtained]; '' # = a total row
        [1, 'Pub. Admin.', '90', '66.50'], [2, 'Basic Economics', '90', '73.00'], [3, 'Law', '90', '71.00'],
        [4, 'Political Concept & Constitution of India', '60', '46.25'], [5, 'Indian History & Culture', '60', '45.00'],
        [6, 'Management & Behavioural Science', '60', '49.25'], ['', 'TOTAL:', '450', '351.00'],
        [7, "Director's Assessment", '172.50', '130.50'], ['', 'GRAND TOTAL:', '622.50', '481.50'],
        [8, 'Hindi (Qualifying)', '50', 'NA'], [9, 'ICT', '50', '40.00'],
    ];
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Course', 'FC-101 · Foundation Course', 230], ['Officer Trainee', 'Ishita Rao · FC101-014', 230]],
        'actions' => ['download-all', 'pdf', 'print'],
    ])

    <div class="rep-split">
        <section class="rep-card">
            <h2 class="fs-6 fw-semibold mb-2">Officer Trainees ({{ count($ots) }})</h2>
            <input type="search" class="form-control form-control-sm" id="repOtSearch" placeholder="Search name / roll no." aria-label="Search name or roll number">
            <ul class="rep-ot-list" id="repOtList">
                @foreach ($ots as [$name, $roll, $serial, $status])
                    <li>
                        <div @class(['rep-ot', 'is-active' => $roll === 'FC101-014'])>
                            <span>{{ $name }}<small>{{ $roll }} · MS/FC101/2026/{{ $serial }}</small></span>
                            <span class="rep-chip {{ $status === 'Verified' ? 'rep-chip--green' : 'rep-chip--amber' }}">{{ $status }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="rep-card">
            @include('admin.coe.reports.partials.preview_head', ['chips' => [['Marksheet No. MS/FC101/2026/0014', ''], ['Verified', 'green']]])
            <div class="rep-stage">
                <div class="rep-sheet rep-print rep-marksheet" style="min-width: 640px">
                    <img src="{{ asset('images/lbsnaa_logo.jpg') }}" alt="LBSNAA" width="66" height="80" style="object-fit: contain">
                    <div style="font-size: 17px; line-height: 1.35">Lal Bahadur Shastri<br>National Academy of Administration<br>Mussoorie-248179</div>
                    <div class="fw-bold mt-3" style="font-size: 14px">FC-101 Foundation Course</div>
                    <div class="fw-bold">01<sup>st</sup> August to 31<sup>st</sup> December, 2026</div>
                    <div class="fw-bold my-3" style="font-size: 15px">MARKS-SHEET</div>
                    <table class="mb-3 text-start fw-bold" style="margin: 0 auto 0 0">
                        <tr><td class="pe-4">Name of the Probationer:</td><td>ISHITA RAO</td></tr>
                        <tr><td class="pe-4">Service:</td><td>IAS</td></tr>
                        <tr><td class="pe-4">Examination Roll No:</td><td>FC101-014</td></tr>
                    </table>
                    <table class="rep-table">
                        <thead><tr><th class="ctr">Sl.No</th><th class="ctr">Subject</th><th class="ctr">Maximum Marks</th><th class="ctr">Marks Obtained</th></tr></thead>
                        <tbody>
                            @foreach ($marks as [$no, $subject, $max, $got])
                                <tr @class(['rep-total' => $no === ''])>
                                    <td class="ctr">{{ $no === '' ? '' : $no.'.' }}</td>
                                    <td class="{{ $no === '' ? 'text-end' : 'text-start' }}">{{ $subject }}</td>
                                    <td class="ctr">{{ $max }}</td>
                                    <td class="ctr">{{ $got }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="d-flex justify-content-between fw-bold"><span>Note: Pass marks 50% in each subject.</span><span>Result: Pass</span></div>
                    <div class="d-flex justify-content-between fw-bold text-start" style="margin-top: 40px">
                        <span style="width: 33%">Prepared By:</span><span style="width: 33%">Compared By:</span><span style="width: 33%"></span>
                    </div>
                    <div class="d-flex justify-content-between fw-bold" style="margin-top: 50px">
                        <span style="width: 33%">Upper Division Clerk</span><span style="width: 33%">Assistant Administrative Officer</span><span style="width: 33%">Controller of Examinations</span>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
<script>
document.getElementById('repOtSearch').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    document.querySelectorAll('#repOtList li').forEach(function (li) {
        li.hidden = q !== '' && li.textContent.toLowerCase().indexOf(q) === -1;
    });
});
</script>
@endpush
