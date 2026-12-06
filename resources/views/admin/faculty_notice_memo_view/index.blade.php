@extends('admin.layouts.master')

@section('title', 'Faculty Notice / Memo View')

@push('styles')
<style>
    .fnm-page .student-card {
        background: var(--ds-surface);
        border: 1px solid var(--ds-line);
        border-left: 4px solid var(--ds-primary);
        border-radius: var(--ds-radius-2);
        box-shadow: var(--ds-shadow-sm);
        margin-bottom: var(--ds-space-3);
        padding: 1.25rem;
    }

    .fnm-page .student-header {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: var(--ds-space-2);
        margin-bottom: var(--ds-space-3);
        padding-bottom: var(--ds-space-3);
        border-bottom: 1px solid var(--ds-line);
    }

    .fnm-page .record-item {
        background: var(--ds-surface-2);
        border-left: 3px solid var(--ds-secondary);
        border-radius: var(--ds-radius-1);
        padding: var(--ds-space-3);
        margin-bottom: var(--ds-space-3);
    }

    .fnm-page .record-title {
        color: var(--ds-primary);
        font-weight: 600;
    }

    .fnm-page .record-details {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 10px;
        margin-top: 10px;
    }

    .fnm-page .detail-item {
        font-size: 0.875rem;
    }

    .fnm-page .detail-label {
        font-weight: 600;
        color: var(--ds-ink-muted);
    }

    .fnm-page .detail-value {
        color: var(--ds-ink);
    }

    .fnm-page .conversation-section {
        margin-top: var(--ds-space-3);
        padding-top: var(--ds-space-3);
        border-top: 1px solid var(--ds-line);
    }

    .fnm-page .conversation-item {
        background: var(--ds-surface);
        border: 1px solid var(--ds-line);
        border-radius: var(--ds-radius-1);
        padding: 10px;
        margin-bottom: 10px;
    }

    .fnm-page .conversation-header {
        display: flex;
        justify-content: space-between;
        margin-bottom: var(--ds-space-2);
        font-size: 0.75rem;
        color: var(--ds-ink-muted);
    }

    .fnm-page .conversation-message {
        color: var(--ds-ink);
        margin-bottom: 5px;
    }
</style>
@endpush

@section('setup_content')
<div class="container-fluid fnm-page">
    <x-breadcrum title="Faculty Notice / Memo List">
        <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold d-print-none" onclick="window.print()">
            <i class="bi bi-printer" aria-hidden="true"></i>
            <span>Print</span>
        </button>
    </x-breadcrum>

    <x-session_message />

    @php
        // Check if this is a faculty login view
        $isFacultyView = isset($isFacultyView) && $isFacultyView === true;
    @endphp

    @if($isFacultyView)
        <div class="card border-0 shadow-sm rounded-2">
            <div class="card-body">
                <!-- Faculty Login View -->
                @if(isset($hasData) && $hasData && count($studentData) > 0)
                    <!-- Total Records Summary -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <div class="text-muted fw-semibold small mb-1">Total Number of Notice/Memo</div>
                            <div class="fs-4 fw-semibold text-primary">{{ $totalRecords ?? 0 }}</div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted fw-semibold small mb-1">Total Students with Notice/Memo</div>
                            <div class="fs-4 fw-semibold text-primary">{{ count($studentData) }}</div>
                        </div>
                    </div>

                    <!-- Student Data -->
                    @foreach($studentData as $student)
                        <div class="student-card">
                            <div class="student-header">
                                <div>
                                    <h5 class="mb-1">
                                        <i class="bi bi-person me-1" aria-hidden="true"></i>
                                        <strong>{{ $student['ot_code'] }}</strong> - {{ $student['student_name'] }}
                                    </h5>
                                    <div class="mt-2 text-muted">
                                        <i class="bi bi-envelope me-1" aria-hidden="true"></i>
                                        {{ $student['email'] ?? 'N/A' }}
                                    </div>
                                </div>
                                <span class="ds-status ds-status--warning">
                                    Total Notice/Memo: {{ $student['total_record_count'] }}
                                </span>
                            </div>

                            @if(count($student['records']) > 0)
                                <div class="record-list">
                                    @foreach($student['records'] as $record)
                                        @php
                                            $fnmTypeTone = strtolower($record->type) === 'memo' ? 'ds-status--warning' : 'ds-status--info';
                                            $fnmStatusTone = $record->status == 1 ? 'ds-status--success' : 'ds-status--danger';
                                        @endphp
                                        <div class="record-item">
                                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                                <h6 class="mb-0 record-title">
                                                    <i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>
                                                    {{ $record->type }}: {{ $record->course_name ?? 'N/A' }}
                                                </h6>
                                                <div class="d-flex gap-2">
                                                    <span class="ds-status {{ $fnmTypeTone }}">{{ $record->type }}</span>
                                                    <span class="ds-status {{ $fnmStatusTone }}">{{ $record->status == 1 ? 'Open' : 'Close' }}</span>
                                                </div>
                                            </div>

                                            <div class="record-details">
                                                <div class="detail-item">
                                                    <span class="detail-label">Course Name:</span>
                                                    <span class="detail-value">{{ $record->course_name ?? 'N/A' }}</span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Faculty Name:</span>
                                                    <span class="detail-value">{{ $record->faculty_name ?? 'N/A' }}</span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Participant Name:</span>
                                                    <span class="detail-value">{{ $record->participant_name ?? 'N/A' }}</span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Type:</span>
                                                    <span class="detail-value">{{ $record->type }}</span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Session Date:</span>
                                                    <span class="detail-value">{{ $record->session_date ? \Carbon\Carbon::parse($record->session_date)->format('d/m/Y') : 'N/A' }}</span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Topic:</span>
                                                    <span class="detail-value">{{ $record->topic ?? 'N/A' }}</span>
                                                </div>
                                                @if($record->type == 'Memo')
                                                    @if(isset($record->response))
                                                    <div class="detail-item">
                                                        <span class="detail-label">Response:</span>
                                                        <span class="detail-value">{{ $record->response }}</span>
                                                    </div>
                                                    @endif
                                                    @if(isset($record->conclusion_type))
                                                    <div class="detail-item">
                                                        <span class="detail-label">Conclusion Type:</span>
                                                        <span class="detail-value">{{ $record->conclusion_type }}</span>
                                                    </div>
                                                    @endif
                                                    @if(isset($record->conclusion_remark))
                                                    <div class="detail-item">
                                                        <span class="detail-label">Conclusion Remark:</span>
                                                        <span class="detail-value">{{ $record->conclusion_remark }}</span>
                                                    </div>
                                                    @endif
                                                @endif
                                                <div class="detail-item">
                                                    <span class="detail-label">Status:</span>
                                                    <span class="detail-value">
                                                        <span class="ds-status {{ $fnmStatusTone }}">{{ $record->status == 1 ? 'Open' : 'Close' }}</span>
                                                    </span>
                                                </div>
                                            </div>

                                            <!-- Conversation Section -->
                                            @if(isset($record->conversations) && $record->conversations->count() > 0)
                                                <div class="conversation-section">
                                                    <h6 class="mb-3 record-title">
                                                        <i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>
                                                        Conversation
                                                    </h6>
                                                    @foreach($record->conversations as $conversation)
                                                        <div class="conversation-item">
                                                            <div class="conversation-header">
                                                                <span>
                                                                    @if(isset($conversation->role_type))
                                                                        @if($conversation->role_type == 'f')
                                                                            Faculty/Admin
                                                                        @elseif($conversation->role_type == 's')
                                                                            Student
                                                                        @else
                                                                            Unknown
                                                                        @endif
                                                                    @endif
                                                                </span>
                                                                <span>{{ $conversation->created_date ? \Carbon\Carbon::parse($conversation->created_date)->format('d/m/Y H:i') : 'N/A' }}</span>
                                                            </div>
                                                            <div class="conversation-message">
                                                                {{ $conversation->student_decip_incharge_msg ?? 'N/A' }}
                                                            </div>
                                                            @if(isset($conversation->doc_upload) && $conversation->doc_upload)
                                                                <div class="mt-2">
                                                                    <a href="{{ asset('storage/' . $conversation->doc_upload) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary rounded-1 d-inline-flex align-items-center gap-1">
                                                                        <i class="bi bi-download" aria-hidden="true"></i>
                                                                        View Document
                                                                    </a>
                                                                </div>
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                @else
                    <!-- No records found -->
                    <div class="ds-empty-state">
                        <i class="bi bi-inbox" aria-hidden="true"></i>
                        <p class="mb-0">No records found</p>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>

@endsection
