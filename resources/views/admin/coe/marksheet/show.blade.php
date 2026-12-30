@extends('admin.layouts.master')

@section('title', 'View Marksheet')

@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<style>
.ms-sheet { max-width: 640px; margin: 0 auto; background: #fff; padding: 28px 24px; color: #000;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .08); border-radius: 6px; font-size: 12px; }
.ms-head { text-align: center; line-height: 1.35; }
.ms-head img { width: 64px; height: auto; margin-bottom: 6px; }
.ms-head .ms-hi { font-size: 15px; font-weight: 700; }
.ms-head .ms-en { font-size: 14px; font-weight: 700; margin-top: 6px; }
.ms-head .ms-sub { font-style: italic; font-weight: 600; margin-top: 10px; }
.ms-who { display: flex; justify-content: space-between; gap: 12px; margin: 14px 0 8px; font-weight: 700; }
.ms-who span { font-weight: 400; }
.ms-table { width: 100%; border-collapse: collapse; }
.ms-table th, .ms-table td { border: 1px solid #555; padding: 5px 7px; vertical-align: middle; }
.ms-table th { font-weight: 500; text-align: center; }
.ms-table td.ms-num { text-align: center; white-space: nowrap; }
.ms-table tr.ms-total td { font-weight: 700; }
/* Marks not qualified ("*"): red, on paper too; !important as styles.css forces every td black. */
.ms-table td.ms-fail { color: #c00000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.ms-signs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 28px; text-align: center; }
.ms-sign-cap { text-align: left; margin-bottom: 6px; }
.ms-sign img { max-width: 120px; max-height: 44px; object-fit: contain; display: block; margin: 0 auto 4px; }
.ms-sign-empty { height: 44px; display: flex; align-items: center; justify-content: center; color: #b54708; font-size: 11px; }
/* LBSNAA logo watermark, 12% opacity, behind the text (isolation keeps z-index -1 inside the sheet). */
.ms-sheet { position: relative; isolation: isolate; }
.ms-watermark { position: absolute; left: 50%; top: 50%; width: 55%; max-width: 340px; height: auto;
                transform: translate(-50%, -50%); opacity: .12; z-index: -1; pointer-events: none; user-select: none;
                -webkit-print-color-adjust: exact; print-color-adjust: exact; }
/* FC / Phase-I / Phase-II templates (2026-12-08, as the printed LBSNAA marksheets). */
.mt-sheet { font-size: 12.5px; }
.mt-sheet .ms-head img { width: 70px; }
.mt-name { font-size: 18px; line-height: 1.3; }
.mt-course { font-size: 14px; font-weight: 700; margin-top: 8px; }
.mt-dates { font-weight: 600; }
.mt-title { font-size: 15px; font-weight: 700; margin: 12px 0 4px; }
.mt-who { margin: 8px 0 12px; border-collapse: collapse; }
.mt-who th { font-weight: 700; padding: 2px 28px 2px 0; white-space: nowrap; }
.mt-who td { font-weight: 600; padding: 2px 0; }
.mt-table th, .mt-table tr.mt-band td { font-weight: 700; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.mt-fc .mt-table th, .mt-fc .mt-table tr.mt-band td { background: #c4bd97; }
.mt-phase1 .mt-table th, .mt-phase1 .mt-table tr.mt-band td { background: #d9d9d9; }
.mt-table td { padding: 7px; }
.mt-note { display: flex; justify-content: space-between; gap: 12px; margin-top: 10px; font-weight: 600; }
.mt-signs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 36px; text-align: center; font-weight: 600; }
.mt-sign-cap { text-align: left; margin-bottom: 6px; }
.mt-sign img { max-width: 120px; max-height: 44px; object-fit: contain; display: block; margin: 0 auto 4px; }
.mt-screen-note { margin-top: 6px; color: #b54708; font-size: 11px; }
@media print { .mt-screen-note { display: none !important; } }
@media print {
    /* No page margin: the browser then has nowhere to print its header / footer (date, title,
       server address); the sheet keeps its 12mm inside instead (tester 2026-12-03). */
    @page { size: A4; margin: 0; }
    body * { visibility: hidden !important; }
    .ms-sheet, .ms-sheet * { visibility: visible !important; }
    .ms-sheet { position: absolute; left: 0; top: 0; width: 100%; max-width: none; box-shadow: none; padding: 12mm; box-sizing: border-box; }
}
</style>
@endpush

@section('setup_content')
<div class="container-fluid coe-page">
    <x-breadcrum title="View Marksheet" :showBack="true"
                 :items="['Setup', 'COE', 'Document Management', 'View Marksheet']">
        @if ($verifying && ! $m['published'])
            <button type="button" class="btn coe-btn-header" id="msPublish"><span>Verify &amp; Publish</span></button>
        @endif
        @isset($pdfUrl)
            {{-- Download = the PDF file (MarksheetDocument); Print = the browser print of the sheet. My Marksheet (no $pdfUrl) keeps print-only Download. --}}
            <div class="d-flex align-items-center gap-2 ms-2">
                <a href="{{ $pdfUrl }}" class="btn coe-btn-header" id="msDownloadPdf" title="Download PDF">
                    <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
                </a>
                <button type="button" class="btn coe-btn-header" onclick="window.print()" title="Print">
                    <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
                </button>
            </div>
        @else
            <button type="button" class="btn coe-btn-header" onclick="window.print()">
                <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
            </button>
        @endisset
    </x-breadcrum>

    <div class="ms-sheet">
        <img class="ms-watermark" src="{{ asset('images/lbsnaa_logo.jpg') }}" alt="" aria-hidden="true">
        {{-- The course's layout: fc / phase1 / phase2 / dummy (MarksheetService::templateFor(), 2026-12-08). --}}
        @include(\App\Services\COE\MarksheetService::templateView($m))
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    'use strict';
    // Verify puts the logged-in UDC / AAO / COE signature on the marksheet; the COE's publishes it (MarksheetService::verify()).
    $('#msPublish').on('click', function () {
        Swal.fire({
            icon: 'question', title: 'Verify', text: 'Verify this marksheet? Your signature will be added to it.',
            showCancelButton: true, confirmButtonText: 'Verify'
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            $.ajax({
                url: @json(route('admin.coe.marksheet-generation.publish')), method: 'POST', contentType: 'application/json',
                data: JSON.stringify({ sheet: @json($m['sheet_key']), ots: [@json($m['code'])] }),
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
            }).done(function (res) {
                Swal.fire({ icon: 'success', title: 'Verified', text: res.message }).then(function () { window.location.reload(); });
            }).fail(function (xhr) {
                Swal.fire({ icon: 'error', title: 'Not verified', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Something went wrong. Please try again.' });
            });
        });
    });
    @if (request()->boolean('print'))
    // Opened from a Download link: wait for the signature images, then print.
    if (document.readyState === 'complete') { window.print(); } else { $(window).on('load', function () { window.print(); }); }
    @endif
});
</script>
@endpush
