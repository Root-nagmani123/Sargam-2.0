@extends('admin.layouts.master')
@section('title', 'My Peer Evaluation | Sargam')

@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
<style>
    /* One compact size for both row actions. ds-btn-submit is a FORM button
       (40px tall, 140px wide), so in a table row it stood taller than My Report
       with its label stuck to the top edge. */
    .pe-page .pe-row-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--ds-space-1);
        min-width: 0;
        min-height: 0;
        height: var(--ds-control-h-sm);
        padding: 0 0.75rem;
        border-radius: var(--ds-radius-1);
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1;
        white-space: nowrap;
    }
    .pe-page .pe-row-btn--outline {
        border: 1px solid var(--ds-primary);
        background: var(--ds-surface);
        color: var(--ds-primary);
    }
    .pe-page .pe-row-btn--outline:hover,
    .pe-page .pe-row-btn--outline:focus-visible {
        background: var(--ds-primary);
        border-color: var(--ds-primary);
        color: #fff;
    }
</style>
@endpush

@section('setup_content')
<div class="container-fluid pe-page">
    <x-breadcrum :title="'My Peer Evaluation'"
                 :items="[
                     ['label' => 'Home', 'url' => route('admin.dashboard')],
                     ['label' => 'My Peer Evaluation', 'url' => null],
                 ]" />

    {{-- user_report() turns somebody away by redirecting here with 'error' -
         a group they are not in. Without this the redirect looked like a dead link. --}}
    @if (session('error'))
        <div class="alert alert-warning alert-dismissible fade show d-flex gap-2 rounded-1 mb-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <div class="flex-grow-1">{{ session('error') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="card ds-card">
        <div class="card-body p-3 p-md-4">
            @if ($groups->isEmpty())
                <div class="ds-empty-state">
                    <i class="bi bi-people fs-2 d-block mb-2" aria-hidden="true"></i>
                    <h2 class="h6 fw-semibold text-body mb-1">No evaluation groups</h2>
                    <p class="mb-0">You are not in any peer evaluation group yet.</p>
                </div>
            @else
                <div class="programme-dt-panel">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                            <thead>
                                <tr>
                                    <th scope="col">S. No.</th>
                                    <th scope="col">Group Name</th>
                                    <th scope="col">Course Name</th>
                                    <th scope="col">Event Name</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($groups as $group)
                                    <tr>
                                        <td>{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                        <td>{{ $group->group_name }}</td>
                                        <td>{{ $group->course_name ?? '-' }}</td>
                                        <td>{{ $group->event_name ?? '-' }}</td>
                                        {{-- The reason is the same sentence the form and store()
                                             give, so all three agree on what happened. Groups an
                                             admin DEACTIVATED are not listed at all - groupsFor()
                                             drops them. --}}
                                        <td>
                                            @if ($group->closed_reason)
                                                <span class="ds-status ds-status--danger">Closed</span>
                                                <div class="small text-body-secondary mt-1 text-wrap" style="max-width: 280px;">{{ $group->closed_reason }}</div>
                                            @else
                                                <span class="ds-status ds-status--success">Open</span>
                                            @endif
                                        </td>
                                        {{-- My Report is on every row, open or closed: an OT can
                                             read what they have been scored while the evaluation
                                             is still running. --}}
                                        <td>
                                            <div class="d-flex flex-wrap flex-lg-nowrap align-items-center gap-2">
                                                @unless ($group->closed_reason)
                                                    <a href="{{ route('peer.index', ['group_id' => $group->id]) }}"
                                                       class="btn ds-btn-submit pe-row-btn">
                                                        <i class="bi bi-pencil-square" aria-hidden="true"></i> Submit Evaluation
                                                    </a>
                                                @endunless
                                                <a href="{{ route('peer.user_report', ['groupId' => $group->id]) }}"
                                                   class="btn pe-row-btn pe-row-btn--outline">
                                                    <i class="bi bi-bar-chart-line" aria-hidden="true"></i> My Report
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
