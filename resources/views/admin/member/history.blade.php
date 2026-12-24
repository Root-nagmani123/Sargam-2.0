@extends('admin.layouts.master')
@section('title', 'Employee Change History')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/member-admin.css') }}?v={{ @filemtime(public_path('css/member-admin.css')) ?: time() }}">
@endpush

{{-- View All History: every Change History entry of one member, newest first, paginated
     (MemberController::history()). The entries use the same timeline as the Member View page
     and the Faculty Change History. --}}
@section('setup_content')
@php
    $fullName = trim(collect([
        optional($member->appellationMaster)->appettation_name,
        $member->first_name, $member->middle_name, $member->last_name,
    ])->map(fn ($part) => trim((string) $part))->filter()->implode(' '));
@endphp
<div class="container-fluid member-admin-page member-view-page">
    <x-breadcrum title="Employee Change History">
        <a href="{{ route('member.show', ['id' => encrypt($member->pk)]) }}"
           class="btn btn-outline-primary d-inline-flex align-items-center gap-2 px-3 rounded-1 fw-semibold">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Back to Member Details</span>
        </a>
    </x-breadcrum>

    <div class="mbrw-card">
        <div class="mbrw-section align-items-start">
            <div>
                <h2 class="mbrw-section-title mb-1">
                    {{ $fullName !== '' ? $fullName : 'Member' }}
                    @if(filled($member->emp_id))
                        <span class="text-muted fw-normal">({{ $member->emp_id }})</span>
                    @endif
                </h2>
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
                    <a href="{{ route('member.history.print', ['id' => encrypt($member->pk)]) }}"
                       target="_blank" rel="noopener"
                       class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                        <i class="bi bi-printer" aria-hidden="true"></i>
                        <span>Print History</span>
                    </a>
                    <a href="{{ route('member.history.pdf', ['id' => encrypt($member->pk)]) }}"
                       class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                        <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
                        <span>Download PDF</span>
                    </a>
                </div>
            @endif
        </div>

        @if($historyEntries->total() === 0)
            <div class="mbrw-fact__value is-empty">No changes recorded</div>
        @elseif($historyEntries->isEmpty())
            <div class="mbrw-fact__value is-empty">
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
    </div>
</div>
@endsection
