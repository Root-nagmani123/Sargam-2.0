@extends('admin.coe.medal_prize.layout', [
    'title' => 'List of Prize Winners – 101st FC',
    'crumb' => 'List of Prize Winners',
    'subtitle' => 'Generated from the award drive on 22/11/2026. Download it for the ceremony, or publish it to notify the winners.',
])

{{-- Figma "M3 · List of Prize Winners – 101st FC (generated)", sample data (design only).
     Publish & Notify opens the designed "List published" dialog (O3) only: nothing is published or sent. --}}
@php
    $rows = [ // [award, description, winners (one per line), rank / marks (one per line)]
        ['DIRECTOR’S GOLD MEDAL / RUNNING TROPHY AND CERTIFICATE', 'Highest marks in written examination (out of 450)', ['Ishita Rao (A01)'], ['360.00']],
        ['DIRECTOR’S GOLD MEDAL AND CERTIFICATE', 'Top 5 – highest marks in Order of Merit (out of 622.50)',
            ['Ishita Rao (A01)', 'Tara Singh (D01)', 'Arjun Pillai (A04)', 'Rohan Das (B01)', 'Sana Qureshi (C01)'],
            ['1st · 513.50', '2nd · 512.00', '3rd · 510.00', '4th · 500.50', '5th · 496.50']],
        ['DIRECTOR’S GOLD MEDAL AND CERTIFICATE FOR HIGHEST MARKS IN DIRECTOR’S ASSESSMENT', 'Top 5 – highest marks in Director’s Assessment (out of 172.50)',
            ['Arjun Pillai (A04)', 'Ishita Rao (A01)', 'Tara Singh (D01)', 'Sana Qureshi (C01)', 'Priya Menon (F01)'],
            ['1st · 154.50', '2nd · 153.50', '2nd · 153.50', '4th · 152.50', '4th · 152.50']],
        ['DIRECTOR’S GOLD MEDAL, RUNNING TROPHY & CERTIFICATE', 'Highest marks in “Management & Behavioural Science” (out of 60)', ['Tara Singh (D01)'], ['53.00']],
        ['DIRECTOR’S GOLD MEDAL & CERTIFICATE', 'Highest marks in “Information Technology” – individual (out of 50)', ['Arjun Pillai (A04)'], ['47.50']],
        ['PRESIDENT OF INDIA GOLD MEDAL & CERTIFICATE FOR THE BEST OFFICER TRAINEE OF THE 101st FOUNDATION COURSE', 'Best all-round record of an Officer Trainee in the Academy (out of 967.50)', ['Ishita Rao (A01)'], ['820.50']],
        ['AWARDS FOR BEST FIELD STUDY AND RESEARCH PROGRAMME (FSRP GROUP ASSIGNMENTS)', '1st best – sub-group that visited Village: Kotgarh, District: Shimla (06 Gold Medals & Certificates)',
            ['Sub-group 07: Kabir Malhotra (A05), Nikhil Reddy (B02), Meera Nair (E01), Farhan Ali (D02), Aditya Sen (A02), Priya Menon (F01)'], ['1st']],
        ['DIRECTOR’S RUNNING TROPHY', 'Best in sports, house-wise (points out of 25)', ['Kangchenjunga House'], ['21 / 25']],
        ['DIRECTOR’S GOLD MEDAL & CERTIFICATE', 'Best performance in riding (Men / Women)', ['To be announced'], ['—']],
    ];
@endphp

@section('header_action')
    <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#mpPublishedModal">
        <i class="bi bi-plus-lg" aria-hidden="true"></i><span>Publish &amp; Notify</span>
    </button>
@endsection

@section('page')
    <div class="rep-card rep-toolbar">
        <span class="rep-toolbar-label">Filter</span>
        @foreach ([['Award drive', 'Prize Distribution – 101st FC', 260], ['Version', 'v2 · 22/11/2026', 170]] as [$label, $value, $width])
            <label class="rep-filter" style="width: {{ $width }}px">
                <span>{{ $label }}</span>
                <select class="form-select" aria-label="{{ $label }}"><option>{{ $value }}</option></select>
            </label>
        @endforeach
        <div class="rep-actions">
            <button type="button" class="rep-btn" data-rep-soon>Download Word</button>
            <button type="button" class="rep-btn" data-rep-soon>Download PDF</button>
            <button type="button" class="rep-btn" data-rep-print>Print</button>
        </div>
    </div>

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', [
            'heading' => 'Document preview',
            'chips' => [['18 awards · 34 OTs', ''], ['1 award to be announced', 'amber'], ['Not published', 'grey']],
        ])
        <div class="rep-stage">
            <div class="rep-sheet rep-print mp-sheet">
                <div class="mp-sheet-head">
                    <img src="{{ asset('images/ashoka.png') }}" alt="National Emblem of India" width="24" height="40">
                    <span>No. T-23020/1/2026-COE</span>
                    <b>Lal Bahadur Shastri National Academy of Administration, Mussoorie</b>
                    <b>101st Foundation Course</b>
                    <span>(24 August to 27 November, 2026)</span>
                    <h3>LIST OF PRIZE WINNERS</h3>
                </div>
                <div class="mp-sheet-venue">Venue: Main Convention Hall<br>Date: 28 November, 2026 · 09:45 AM</div>

                <table class="rep-table mp-sheet-table">
                    <thead>
                        <tr><th>Sl. No.</th><th>Name of the Award</th><th>Description</th><th>Name of the Officer Trainee (Mr./Ms./Dr.)</th><th>Rank / Marks</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as [$award, $about, $winners, $marks])
                            <tr>
                                <td>{{ $loop->iteration }}.</td>
                                <td class="strong">{{ $award }}</td>
                                <td>{{ $about }}</td>
                                <td>{!! collect($winners)->map(fn ($w) => e($w))->implode('<br>') !!}</td>
                                <td class="text-nowrap">{!! collect($marks)->map(fn ($m) => e($m))->implode('<br>') !!}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="rep-foot mt-0">… 9 more awards on pages 2–3</div>

                <div class="rep-signs rep-signs--end">
                    <div class="rep-sign mp-sign">
                        <img src="{{ asset('images/coe-reports/signature-sample.svg') }}" alt="" width="130" height="34">
                        <b>(Kerry Anderson)</b>
                        <span>Deputy Director &amp; Controller of Examinations</span>
                        <small class="rep-sign-ok">Digitally signed · 22/11/2026</small>
                    </div>
                </div>
                <div class="rep-foot">Generated from Sargam 2.0 › COE › Medal &amp; Prize Management. Names and order are as approved by the COE. Page 1 of 3</div>
            </div>
        </div>
    </section>
@endsection

@section('modals')
{{-- Figma "O3 · List Published". --}}
<div class="modal fade" id="mpPublishedModal" tabindex="-1" aria-labelledby="mpPublishedTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mp-dialog-560">
        <div class="modal-content coe-modal coe-mp-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="mpPublishedTitle">List of Prize Winners published</h5>
                    <p class="mp-modal-sub">Prize Distribution – 101st FC · Order no. T-23020/1/2026-COE</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <div class="mp-success"><i class="bi bi-check-lg" aria-hidden="true"></i>Published on 22/11/2026 at 04:10 PM and locked. Changes now need a revised list.</div>
                <dl class="mp-kv mt-3 mb-0">
                    <div><dt>Winners notified</dt><dd>34 OTs (SMS + email)</dd></div>
                    <div><dt>Copied to</dt><dd>Training Induction, CRS, Director’s Office</dd></div>
                    <div><dt>Ceremony</dt><dd>28/11/2026, 09:45 AM · Main Convention Hall</dd></div>
                </dl>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" data-rep-soon>Download PDF</button>
                <button type="button" class="btn coe-btn coe-btn-primary mp-btn-auto" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>
@endsection
