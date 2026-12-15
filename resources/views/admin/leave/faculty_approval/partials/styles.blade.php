<style>
    /* Leave Approval (index + show). Built on the --ds-* tokens in sargam-app.css. */

    /* ── Filter controls (programme-dt toolbar pills) ── */
    .faculty-leave-approval-page .fl-filter-select {
        width: 180px;
        min-height: var(--ds-control-h);
        height: var(--ds-control-h);
        border: 1px solid #d0d5dd;
        border-radius: var(--ds-radius-2);
        font-size: 0.9375rem;
        color: var(--ds-ink);
        padding: var(--ds-space-2) 2.25rem var(--ds-space-2) 0.875rem;
        background-position: right 0.75rem center;
    }

    .faculty-leave-approval-page .fl-filter-select:focus {
        border-color: var(--ds-primary);
        box-shadow: var(--ds-focus-ring);
    }

    .faculty-leave-approval-page .fl-daterange-wrap {
        position: relative;
    }

    .faculty-leave-approval-page .fl-daterange-input {
        width: 215px;
        padding-left: 2.25rem;
        padding-right: 0.875rem;
        cursor: pointer;
        background-image: none;
        background-color: var(--ds-surface);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .faculty-leave-approval-page .fl-daterange-input::placeholder {
        color: var(--ds-ink);
    }

    .faculty-leave-approval-page .fl-daterange-icon {
        position: absolute;
        left: 0.75rem;
        top: 50%;
        transform: translateY(-50%);
        color: var(--ds-ink-muted);
        font-size: 0.95rem;
        pointer-events: none;
    }

    /* ── Download button (same as the Attendance page) ── */
    .faculty-leave-approval-page .fl-download-btn {
        height: var(--ds-control-h);
        display: inline-flex;
        align-items: center;
        gap: var(--ds-space-2);
        padding: 0 1.1rem;
        font-size: 0.9375rem;
        font-weight: 500;
        color: var(--ds-primary);
        border: 1px solid #d0d5dd;
        border-radius: var(--ds-radius-2);
        background: var(--ds-surface);
    }

    .faculty-leave-approval-page .fl-download-btn:hover,
    .faculty-leave-approval-page .fl-download-btn.show {
        color: var(--ds-primary);
        border-color: var(--ds-primary);
        background: rgba(var(--bs-primary-rgb), 0.05);
    }

    .faculty-leave-approval-page .fl-download-btn i {
        font-size: 1rem;
        line-height: 1;
    }

    /* ── Row actions: ds-act has view/edit/del tones; approve is page-specific ── */
    .faculty-leave-approval-page .ds-act--approve {
        color: var(--bs-success, #198754);
    }

    @media (max-width: 767.98px) {
        .faculty-leave-approval-page .fl-filter-select,
        .faculty-leave-approval-page .fl-daterange-input,
        .faculty-leave-approval-page .fl-daterange-wrap {
            width: 100%;
        }
    }
</style>
