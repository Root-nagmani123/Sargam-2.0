@extends('admin.layouts.master')
@section('title', 'Faculty Change History')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

{{-- View All History: every Change History entry of one faculty, newest first, paginated
     (FacultyController::history()). The entries use the same timeline as the Faculty View page. --}}
@section('setup_content')
<div class="container-fluid mst-page">
    <x-breadcrum title="Faculty Change History">
        <a href="{{ route('faculty.show', ['id' => encrypt($faculty->pk)]) }}"
           class="btn btn-outline-primary d-inline-flex align-items-center gap-2 px-3 rounded-1 fw-semibold">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Back to Faculty Details</span>
        </a>
    </x-breadcrum>

    <section class="mst-card">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
            <div>
                <h3 class="mst-card__title mb-1">
                    {{ $faculty->full_name }}
                    @if(filled($faculty->faculty_code))
                        <span class="text-muted fw-normal">({{ $faculty->faculty_code }})</span>
                    @endif
                </h3>
                <div class="small text-muted">
                    @if($historyEntries->total() > 0)
                        Showing {{ $historyEntries->firstItem() }}–{{ $historyEntries->lastItem() }}
                        of {{ $historyEntries->total() }} {{ \Illuminate\Support\Str::plural('change', $historyEntries->total()) }}, newest first
                    @else
                        No changes recorded
                    @endif
                </div>
            </div>
            @if($historyEntries->total() > 0)
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('faculty.history.print', ['id' => encrypt($faculty->pk)]) }}"
                       target="_blank" rel="noopener"
                       class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                        <i class="bi bi-printer" aria-hidden="true"></i>
                        <span>Print History</span>
                    </a>
                    <a href="{{ route('faculty.history.pdf', ['id' => encrypt($faculty->pk)]) }}"
                       class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                        <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
                        <span>Download PDF</span>
                    </a>
                </div>
            @endif
        </div>

        @if($historyEntries->total() === 0)
            <div class="ds-empty-state">No changes recorded.</div>
        @elseif($historyEntries->isEmpty())
            <div class="ds-empty-state">
                This page is past the last change.
                <a href="{{ $historyEntries->url(1) }}">Go to the first page</a>.
            </div>
        @else
            @include('admin.faculty.partials.history-timeline', ['entries' => $historyEntries])

            @if($historyEntries->hasPages())
                <div class="d-flex justify-content-center mt-4">
                    {{ $historyEntries->onEachSide(1)->links('pagination::bootstrap-5') }}
                </div>
            @endif
        @endif
    </section>
</div>
@endsection
