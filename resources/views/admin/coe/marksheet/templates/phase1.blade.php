{{-- IAS Professional Course Phase-I template (as the 2024 batch marksheet): Cadre; Hindi and Computer Module below the Grand Total. --}}
<div class="mt-sheet mt-phase1">
    @include('admin.coe.marksheet.templates._summary', [
        'who' => [
            'Name of the Probationer' => $m['name'],
            'Cadre' => $m['cadre'] ?? '-',
            'Examination Roll No' => $m['roll'],
        ],
        'qualifyingRows' => [
            'Hindi' => ['Hindi (Qualifying for OTs allotted to non-Hindi speaking States)', 75],
            'ICT' => ['Computer Module (Qualifying)', 50],
        ],
    ])
</div>
