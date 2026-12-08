{{-- Foundation Course template (as the 100th FC marksheet, 2025): Service; Hindi (Qualifying) and ICT below the Grand Total. --}}
<div class="mt-sheet mt-fc">
    @include('admin.coe.marksheet.templates._summary', [
        'who' => [
            'Name of the Probationer' => $m['name'],
            'Service' => $m['service'],
            'Examination Roll No' => $m['roll'],
        ],
        'qualifyingRows' => [
            'Hindi' => ['Hindi (Qualifying)', 50],
            'ICT' => ['ICT', 50],
        ],
    ])
</div>
