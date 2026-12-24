{{-- Change History timeline: one card per change, newest first, listing only the fields that
     change modified as Field | Previous Value | Updated Value.

     $entries  FacultyController::facultyHistoryEntries() or MemberController::memberHistoryEntries()
               output (a collection or a paginator page)

     Shared by the Faculty and Member View pages (latest five) and their View All History pages.
     Display only. --}}
@once
    @push('styles')
    <style>
        .fh-timeline { position: relative; margin: 0; padding: 0 0 0 1.5rem; list-style: none; }
        .fh-timeline::before {
            content: ""; position: absolute; left: .45rem; top: .4rem; bottom: .4rem;
            width: 2px; background: var(--ds-line, #dee2e6);
        }
        .fh-entry { position: relative; margin-bottom: 1rem; }
        .fh-entry:last-child { margin-bottom: 0; }
        .fh-entry::before {
            content: ""; position: absolute; left: -1.5rem; top: .85rem;
            width: .75rem; height: .75rem; margin-left: .1rem; border-radius: 50%;
            background: var(--bs-primary, #004a93); box-shadow: 0 0 0 3px #fff;
        }
        .fh-entry__card {
            border: 1px solid var(--ds-line, #dee2e6); border-radius: .5rem;
            background: #fff; overflow: hidden;
        }
        .fh-entry__head {
            display: flex; flex-wrap: wrap; align-items: center; gap: .35rem 1.25rem;
            padding: .6rem .9rem; background: var(--ds-surface-2, #f6f8fb);
            border-bottom: 1px solid var(--ds-line, #dee2e6); font-size: .875rem;
        }
        .fh-entry__count { margin-left: auto; background: #e8ecfb; color: #1f3a8a; font-weight: 600; }
        .fh-diff { width: 100%; table-layout: fixed; margin: 0; font-size: .875rem; }
        .fh-diff th, .fh-diff td {
            padding: .5rem .9rem; vertical-align: top;
            overflow-wrap: anywhere; word-break: break-word; white-space: normal;
            border-bottom: 1px solid var(--ds-line, #eef0f3);
        }
        .fh-diff tbody tr:last-child > * { border-bottom: 0; }
        .fh-diff thead th {
            font-size: .75rem; text-transform: uppercase; letter-spacing: .03em;
            color: #5b6474; font-weight: 600; background: #fff;
        }
        .fh-diff .fh-col-field { width: 26%; }
        .fh-diff tbody th { font-weight: 600; color: #1f2937; }
        .fh-diff td.fh-old { background: #fdf3f2; color: #6b2a24; }
        .fh-diff td.fh-new { background: #eef8f1; color: #14532d; font-weight: 600; }
        .fh-muted { color: #6c757d; font-weight: 400; }
        .fh-list-item + .fh-list-item { margin-top: .15rem; }

        /* Phones: each field becomes a small block, so nothing scrolls sideways. */
        @media (max-width: 575.98px) {
            .fh-timeline { padding-left: 1.1rem; }
            .fh-timeline::before { left: .25rem; }
            .fh-entry::before { left: -1.1rem; margin-left: 0; }
            .fh-entry__count { margin-left: 0; }
            .fh-diff thead { display: none; }
            .fh-diff, .fh-diff tbody, .fh-diff tr, .fh-diff th, .fh-diff td { display: block; width: 100%; }
            .fh-diff tbody tr { border-bottom: 1px solid var(--ds-line, #dee2e6); }
            .fh-diff tbody tr:last-child { border-bottom: 0; }
            .fh-diff th, .fh-diff td { border-bottom: 0; padding: .35rem .9rem; }
            .fh-diff tbody th { padding-top: .6rem; }
            .fh-diff td::before {
                content: attr(data-label); display: block; font-size: .7rem; font-weight: 600;
                text-transform: uppercase; letter-spacing: .03em; color: #5b6474;
            }
            .fh-diff td:last-child { padding-bottom: .6rem; }
        }

        /* The page's own Print button prints the cards too; keep each change in one piece. */
        @media print {
            .fh-entry { break-inside: avoid; page-break-inside: avoid; }
            .fh-entry::before { box-shadow: none; }
            .fh-diff td.fh-old, .fh-diff td.fh-new, .fh-entry__head {
                -webkit-print-color-adjust: exact; print-color-adjust: exact;
            }
        }
    </style>
    @endpush
@endonce

<ol class="fh-timeline">
    @foreach($entries as $entry)
        @php $count = count($entry['fields']); @endphp
        <li class="fh-entry">
            <article class="fh-entry__card">
                <header class="fh-entry__head">
                    <span>
                        <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                        @if($entry['changed_at'])
                            <span class="fw-semibold">{{ $entry['changed_at']->format('d-m-Y') }}</span>
                            <span class="text-muted mx-1">|</span>{{ $entry['changed_at']->format('h:i A') }}
                        @else
                            <span class="fh-muted">Date not recorded</span>
                        @endif
                    </span>
                    <span>Changed By: <span class="fw-semibold">{{ $entry['changed_by'] ?? 'Not recorded' }}</span></span>
                    <span class="badge rounded-pill fh-entry__count">{{ $count }} {{ \Illuminate\Support\Str::plural('field', $count) }} changed</span>
                </header>

                @if($count === 0)
                    <div class="px-3 py-2 small fh-muted">No field details were recorded for this change.</div>
                @else
                    <table class="fh-diff">
                        <thead>
                            <tr>
                                <th scope="col" class="fh-col-field">Field</th>
                                <th scope="col">Previous Value</th>
                                <th scope="col">Updated Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($entry['fields'] as $field)
                                <tr>
                                    <th scope="row">{{ $field['label'] }}</th>
                                    <td class="fh-old" data-label="Previous Value">
                                        @include('admin.faculty.partials.history-value', [
                                            'value' => $field['old'], 'list' => $field['list'],
                                            'unknown' => $field['old_unknown'], 'file' => $field['file'],
                                        ])
                                    </td>
                                    <td class="fh-new" data-label="Updated Value">
                                        @include('admin.faculty.partials.history-value', [
                                            'value' => $field['new'], 'list' => $field['list'],
                                            'unknown' => false, 'file' => $field['file'],
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </article>
        </li>
    @endforeach
</ol>
