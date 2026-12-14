{{-- Styling for the cascading target-audience picker (create + edit forms). --}}
<style>
    .audience-panel {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
    }

    /* Target Audience cards: the checkbox sits on the card, before its label, so
       :checked + label can style the whole card. */
    .audience-target-wrap {
        position: relative;
        height: 100%;
    }

    .audience-target {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        height: 100%;
        padding: 0.75rem 2.75rem 0.75rem 0.875rem;
        background: #fff;
        border: 1px solid #cbd5e1;
        border-radius: 0.5rem;
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
    }

    .audience-target:hover {
        border-color: #004384;
    }

    .audience-target-input {
        position: absolute;
        top: 50%;
        right: 1rem;
        margin: -0.5em 0 0;
        z-index: 1;
        cursor: pointer;
    }

    .audience-target-input:checked + .audience-target {
        background: #f0f6fc;
        border-color: #004384;
        box-shadow: inset 0 0 0 1px #004384;
    }

    .audience-target-input:focus-visible + .audience-target {
        box-shadow: 0 0 0 0.2rem rgba(0, 67, 132, 0.2);
    }

    .audience-target-input.is-invalid + .audience-target {
        border-color: #dc2626;
    }

    .audience-target-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        width: 2.25rem;
        height: 2.25rem;
        border-radius: 0.5rem;
        background: #e8f0f8;
        color: #004384;
        font-size: 1.05rem;
        transition: background-color 0.15s ease, color 0.15s ease;
    }

    .audience-target-input:checked + .audience-target .audience-target-icon {
        background: #004384;
        color: #fff;
    }

    .audience-target-title {
        display: block;
        font-size: 0.875rem;
        font-weight: 600;
        color: #1f2937;
    }

    .audience-target-desc {
        display: block;
        font-size: 0.75rem;
        color: #64748b;
    }

    .audience-panel-title {
        font-size: 0.8125rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: #004384;
        margin-bottom: 0.75rem;
    }

    .audience-preview {
        max-height: 180px;
        overflow-y: auto;
        padding: 0.5rem;
        background: #fff;
        border: 1px solid #cbd5e1;
        border-radius: 0.375rem;
    }

    .audience-chip {
        display: inline-block;
        margin: 0.125rem;
        padding: 0.125rem 0.5rem;
        font-size: 0.75rem;
        border-radius: 999px;
        background: #e2e8f0;
        color: #1e293b;
        white-space: nowrap;
    }

    /* Choices.js sits inside .form-control-styled rows — match the form's borders. */
    .audience-panel .choices__inner {
        border-color: #cbd5e1;
        border-radius: 0.375rem;
        background: #fff;
        font-size: 0.875rem;
        min-height: 2.5rem;
    }

    /* Choices' own padding made a multi-select ~48px tall beside a 40px dropdown
       (Group Type(s) next to Recipients); these keep it at the form's control height. */
    .audience-panel .choices__inner {
        padding: 0.1875rem 0.5rem;
    }

    .audience-panel .choices__list--multiple .choices__item {
        margin: 0.125rem 0.25rem 0.125rem 0;
    }

    /* Choices gives its search box a grey fill of its own; the field is already white. */
    .audience-panel .choices__input {
        background: transparent;
        margin: 0;
        padding: 0.25rem 0 0.25rem 0.125rem;
    }

    /* Same label height whether or not the label carries a count badge and links,
       so fields side by side start on one line. */
    .audience-panel .ds-form-label {
        min-height: 1.5rem;
        line-height: 1.5rem;
    }

    .audience-panel .choices.is-focused .choices__inner {
        border-color: #004384;
        box-shadow: 0 0 0 0.2rem rgba(0, 67, 132, 0.12);
    }

    .audience-panel .choices__list--multiple .choices__item {
        background-color: #004384;
        border-color: #004384;
        font-size: 0.75rem;
    }

    .audience-panel .choices__list--dropdown {
        z-index: 30;
    }

    .audience-panel .js-audience-select-all,
    .audience-panel .js-audience-clear {
        font-size: 0.75rem;
        text-decoration: none;
    }
</style>
