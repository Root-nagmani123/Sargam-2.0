@php
    $name = \App\Http\Controllers\Admin\COE\MedalPrizeController::SECTIONS[$section][0];
@endphp
@extends('admin.coe.medal_prize.layout', [
    'title' => 'Published Lists – '.$name,
    'crumb' => 'Published Lists',
    'subtitle' => $section === 'crs'
        ? 'Lists published by the COE that include the CRS award. Read-only.'
        : 'Lists published by the COE that include Training Induction awards. Read-only.',
])

{{-- Figma "C5 · CRS – Published Lists", sample data (design only). Training Induction has no frame of its
     own: same table, its awards summed up. Download PDF says "coming soon". --}}
@php
    $lists = $section === 'crs'
        ? [ // [drive, winners, ceremony, published by]
            ['Prize Distribution – IAS Phase-II (2025–27)', 'Gold: Vikas Rao (B12) · Silver: Sneha Pillai (A63) · Bronze: Karan Bhatia (A14)', '14/08/2026 · Main Convention Hall', 'Kerry Anderson, COE · 10/08/2026'],
            ['Prize Distribution – IAS Phase-II (2024–26)', 'Gold: Meghna Iyer (B07) · Silver: Arjun Thakur (A40) · Bronze: Ritu Sharma (A18)', '13/08/2025 · Main Convention Hall', 'Kerry Anderson, COE · 08/08/2025'],
            ['Prize Distribution – IAS Phase-II (2023–25)', 'Gold: Nitin Rao (A09) · Silver: Shalini Das (B33) · Bronze: Kunal Sen (A71)', '14/08/2024 · Academy Auditorium', 'COE · 09/08/2024'],
        ]
        : [
            ['Prize Distribution – IAS Phase-II (2025–27)', '2 awards · Best Phase-II Group Project: Syndicate 04 · Director’s Trophy – Sports: Vindhya House', '14/08/2026 · Main Convention Hall', 'Kerry Anderson, COE · 10/08/2026'],
            ['Prize Distribution – 100th FC (2025)', '12 awards · Running Shield: Nanda Devi House · Esprit de Corps: Tutor Group – C · Best Athletes: Aman Gill (C07), Ritika Bose (E11)', '29/11/2025 · Main Convention Hall', 'Kerry Anderson, COE · 24/11/2025'],
        ];
@endphp

@section('page')
    @include('admin.coe.medal_prize._section_tabs', ['route' => 'admin.coe.medal-prize.published'])

    <section class="rep-card">
        <div class="rep-toolbar mb-3">
            <span class="rep-toolbar-label">Filter</span>
            @foreach ([['Course type', $section === 'crs' ? 'IAS Phase-II' : 'All', 160], ['Year', 'All', 110]] as [$label, $value, $width])
                <label class="rep-filter" style="width: {{ $width }}px">
                    <span>{{ $label }}</span>
                    <select class="form-select" aria-label="{{ $label }}"><option>{{ $value }}</option></select>
                </label>
            @endforeach
        </div>

        <div class="table-responsive">
            <table class="rep-grid-table mp-table">
                <thead>
                    <tr><th>S. No.</th><th>Award drive</th><th>{{ $name }} award winners</th><th>Ceremony</th><th>Published by</th><th>Document</th></tr>
                </thead>
                <tbody>
                    @foreach ($lists as [$drive, $winners, $ceremony, $by])
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td class="mp-strong">{{ $drive }}</td>
                            <td class="mp-small">{{ $winners }}</td>
                            <td class="mp-small">{{ $ceremony }}</td>
                            <td class="mp-small">{{ $by }}</td>
                            <td><a href="#" class="mp-link text-nowrap" role="button" data-rep-soon>Download PDF</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
