@extends('admin.layouts.master')

@section('title', 'Nomination Randomisation')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .nd-page .nd-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .nd-page .nd-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .nd-page .nd-chip { display: inline-flex; align-items: center; padding: .2rem .65rem; border-radius: .375rem; font-size: .8125rem; font-weight: 500; background: var(--bs-secondary-bg); }
    .nd-page .nd-chip-PUBLISHED { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
    .nd-page .nd-chip-IN_PROGRESS { background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
    .nd-page .nd-chip-COPIED { background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); }
    .nd-page .nd-action { display: inline-flex; flex-direction: column; align-items: center; gap: .125rem; font-size: .8125rem; text-decoration: none; min-width: 4.5rem; }
    .nd-page .nd-action.disabled { color: var(--bs-secondary-color); pointer-events: none; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid nd-page">
    <x-breadcrum title="Nomination Randomisation" />
    <x-session_message />

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <ul class="nav nav-pills gap-2" aria-label="Course status">
            <li class="nav-item"><a class="nav-link {{ $status === 'active' ? 'active' : '' }}" @if ($status === 'active') aria-current="page" @endif href="{{ route('master.election.draw.index') }}">Active</a></li>
            <li class="nav-item"><a class="nav-link {{ $status === 'archive' ? 'active' : '' }}" @if ($status === 'archive') aria-current="page" @endif href="{{ route('master.election.draw.index', ['status' => 'archive']) }}">Archived</a></li>
        </ul>
    </div>

    <div class="nd-card p-3 p-md-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <caption class="visually-hidden">Election drives, one per course</caption>
                <thead class="table-light">
                    <tr>
                        <th scope="col">S.No.</th><th scope="col">Election Drive</th><th scope="col">Course</th>
                        <th scope="col">Schedule Status</th><th scope="col">Houses / Societies</th><th scope="col">Nominations</th>
                        <th scope="col">Randomisation</th><th scope="col" class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($drives as $d)
                        @php
                            $view   = $d->copied ? route('master.office.bearer.course', ['course' => $d->coursePk]) : route('master.election.draw.index', ['course' => $d->coursePk]);
                            $result = $d->copied ? $view : ($d->orderReady ? route('master.election.draw.order.show', ['course' => $d->coursePk]) : null);
                        @endphp
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><a href="{{ $view }}">{{ $d->drive }}</a></td>
                            <td>{{ $d->course }}@if ($d->year) <span class="nd-sub">{{ $d->year }}</span>@endif</td>
                            <td>{{ $d->schedule }}</td>
                            <td>{{ $d->bodies }}</td>
                            <td>{{ $d->nominations ?? '—' }}</td>
                            <td><span class="nd-chip nd-chip-{{ $d->state }}">{{ $d->label }}</span></td>
                            <td class="text-center text-nowrap">
                                <a class="nd-action" href="{{ $view }}" aria-label="View {{ $d->drive }}"><i class="bi bi-eye" aria-hidden="true"></i>View</a>
                                @if ($result)
                                    <a class="nd-action" href="{{ $result }}" aria-label="{{ $d->copied ? 'View result of' : 'Appointment order of' }} {{ $d->drive }}"><i class="bi bi-list-ol" aria-hidden="true"></i>{{ $d->copied ? 'View Result' : 'Appointment Order' }}</a>
                                @else
                                    <span class="nd-action disabled" aria-disabled="true" title="Available after Stage 2"><i class="bi bi-list-ol" aria-hidden="true"></i>Appointment Order</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="nd-sub text-center py-4">No course has Election Rules yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
