@extends('admin.layouts.master')
@section('title', 'Claim Request')
@section('page_title', 'Guest Faculty TA Claim Requests')
@section('page_subtitle', 'Manage and track all TA claim requests submitted by guest faculty.')
@php
    $tabs = ['all' => 'All'] + collect(\Modules\GuestTaClaim\Enums\ClaimStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all();
    $canBill = $claims->isNotEmpty() && app(\Modules\GuestTaClaim\Services\PermissionService::class)->hasAny(auth()->user(), ['claim.create']);
@endphp
@section('content')
@include('guesttaclaim::partials.style')
<div class="container-fluid profile-page">
    <x-breadcrum
      title="Claim Request"
      :items="[
          'Home',
          ['label' => 'Guest TA Claim', 'url' => route('protocol.dashboard')],
          'Claim Request',
        ]"
  />

    <div class="gtc-card">
        <h2>All claims</h2>
        <p class="gtc-sub">Open a claim to see its sessions, amounts and history.</p>
        <form method="GET" action="{{ route('guest-ta-claim.claims.index') }}" class="d-flex flex-wrap gap-2 align-items-end mt-3 no-print">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div>
                <label class="form-label" for="gtc-course-filter">Course</label>
                <select class="form-select" id="gtc-course-filter" name="course" aria-describedby="gtc-course-filter-help">
                    <option value="">All courses</option>
                    @foreach ($courses as $c)
                        <option value="{{ $c->course_id }}" @selected($course === (string) $c->course_id)>{{ $c->course_name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-outline-secondary">Filter</button>
            <p id="gtc-course-filter-help" class="form-text w-100 mb-0">Pick a course to list up to {{ \Modules\GuestTaClaim\Http\Controllers\ClaimController::TA_BILL_MAX_CLAIMS }} of its claims on one page for a TA Bill.</p>
        </form>
        <ul class="nav gtc-tabs mt-3 no-print">
            @foreach ($tabs as $key => $label)
                <li class="nav-item"><a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('guest-ta-claim.claims.index', array_filter(['tab' => $key, 'course' => $course])) }}">{{ $label }}
                    <span class="badge rounded-pill ms-1">{{ $key === 'all' ? $counts->sum() : ($counts[$key] ?? 0) }}</span></a></li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('guest-ta-claim.claims.ta-bill') }}">
            @csrf
            @if ($canBill)
                <div class="d-flex justify-content-end mt-3">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-file-earmark-pdf me-1"></i>Generate TA Bill
                    </button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger mt-3" role="alert">{{ $errors->first() }}</div>
            @endif
            @include('guesttaclaim::partials.claim-table', [
                'claims' => $claims,
                'actions' => 'guesttaclaim::claims._actions',
                'selectable' => $canBill,
            ])
        </form>
    </div>
</div>
@endsection
