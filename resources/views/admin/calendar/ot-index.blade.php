{{-- Dedicated OT (Officer Trainee / Student-OT) calendar view. Always renders in the timetable layout. --}}
@extends('admin.layouts.timetable')

@section('title', 'Academic TimeTable')

@section('setup_content')

@php
    // Debug: Check if courseMaster is available
    if (!isset($courseMaster) || $courseMaster->isEmpty()) {
        \Log::error('Calendar view: courseMaster is empty or not set');
    }
@endphp

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css" />
<style>
        :root {
        --primary: #004384;
        --primary-color: #004384;
        --primary-dark: #003366;
        --accent: #eef5ff;
        --bg-light: #f4f6f9;
        --text-main: #1f2937;
        --text-muted: #6b7280;
        --border: #e5e7eb;
    }
        .course-header {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: #fff;
        padding: 2.75rem 1.5rem;
        border-radius: 1rem 1rem 1rem 1rem;
        text-align: center;
    }

    .course-header h1 {
        font-size: 1.85rem;
        font-weight: 600;
        color: #fff;
    }

    .course-header .badge {
        background: #ffffff;
        color: #000;
    }

    /* Responsive Design for Smaller Screens */
    @media (max-width: 768px) {
        .course-header {
            padding: 1.5rem 1rem;
        }

        .course-header h1 {
            font-size: 1.25rem;
        }

        .course-header p {
            font-size: 0.9rem;
        }
    }
    /* Accessibility improvements */
.visually-hidden {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}

/* Calendar styling */
.fc {
    font-size: 0.95rem;
}

.fc-daygrid-day {
    transition: background-color 0.2s ease;
    position: relative;
    overflow: visible !important;
    min-height: auto;
}

.fc-daygrid-day:hover {
    background-color: rgba(0, 67, 132, 0.03);
}

.fc-daygrid-day.fc-day-today {
    background-color: #CCDBE9 !important;
}

.fc-col-header-cell {
    background: var(--primary-color);
    color: #fff;
    font-weight: 600;
    padding: 1rem 0.5rem;
}

/* Ensure FullCalendar header text is white */
.fc .fc-col-header-cell-cushion,
.fc .fc-scrollgrid-section-header .fc-col-header-cell a,
.fc .fc-col-header-cell a {
    color: #ffffff !important;
}

.fc-event-card {
    padding: 1rem 1.1rem;
    border-radius: 0.875rem;
    margin: 0.4rem 0;
    transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
    border-left: 6px solid var(--primary-color);
    background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%) !important;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.09), 0 2px 6px rgba(0, 0, 0, 0.06);
    white-space: normal;
    word-break: break-word;
    overflow: visible;
    position: relative;
    cursor: pointer;
    border-top-right-radius: 0.875rem;
    border-bottom-right-radius: 0.875rem;
    min-height: fit-content;
}

/* Choices.js + Bootstrap look for course filter */
.calendar-choices-bootstrap .choices__inner.form-select {
    background-color: var(--bs-body-bg);
    border: var(--bs-border-width) solid var(--bs-border-color);
    min-height: calc(1.5em + 0.75rem + var(--bs-border-width) * 2);
    padding-top: 0.375rem;
    padding-bottom: 0.375rem;
    background-image: none !important;
    padding-inline-end: 2.25rem;
}

.calendar-choices-bootstrap .choices.is-focused .choices__inner.form-select,
.calendar-choices-bootstrap .choices.is-open .choices__inner.form-select {
    border-color: var(--bs-focus-border-color);
    box-shadow: 0 0 0 0.25rem rgba(var(--bs-focus-ring-rgb), 0.25);
}

.calendar-choices-bootstrap .choices__list--dropdown.dropdown-menu,
.calendar-choices-bootstrap .choices__list[aria-expanded].dropdown-menu {
    border: var(--bs-border-width) solid var(--bs-border-color);
}

.calendar-choices-bootstrap .choices {
    position: relative;
    z-index: 1200;
}

.calendar-choices-bootstrap .choices.is-open .choices__list--dropdown,
.calendar-choices-bootstrap .choices.is-open .choices__list[aria-expanded] {
    z-index: 1250;
}

/*
 * Dropdowns clipped / behind chrome: theme .page-wrapper { overflow-x: hidden }
 * forces overflow-y to behave like auto and clips portaled-out content. Lift the
 * control strip when open; relax page-wrapper only on this page (:has).
 */
#main-wrapper .page-wrapper:has(.calendar-admin-page) {
    overflow-x: clip;
    overflow-y: visible;
}

@supports not (overflow: clip) {
    #main-wrapper .page-wrapper:has(.calendar-admin-page) {
        overflow: visible;
    }
}

.control-panel:has(.choices.is-open) {
    position: relative;
    z-index: 10800;
}

.calendar-choices-bootstrap .choices.is-open {
    z-index: 10850;
}

.calendar-choices-bootstrap .choices.is-open .choices__list--dropdown,
.calendar-choices-bootstrap .choices.is-open .choices__list[aria-expanded] {
    z-index: 10860;
}

/* While Add/Edit Event modal is open, never show the course filter list above it */
body.calendar-suppress-course-filter-dropdown .calendar-choices-bootstrap .choices__list--dropdown,
body.calendar-suppress-course-filter-dropdown .calendar-choices-bootstrap .choices__list[aria-expanded] {
    display: none !important;
    visibility: hidden !important;
    opacity: 0 !important;
    pointer-events: none !important;
    z-index: 0 !important;
}

body.calendar-suppress-course-filter-dropdown .control-panel {
    z-index: auto !important;
}

body.calendar-suppress-course-filter-dropdown .calendar-choices-bootstrap .choices,
body.calendar-suppress-course-filter-dropdown .calendar-choices-bootstrap .choices.is-open {
    z-index: auto !important;
}

.fc-event-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--primary-color) 0%, rgba(78, 115, 223, 0.5) 70%, transparent 100%);
    border-radius: 0.875rem 0.875rem 0 0;
    opacity: 0;
    transition: opacity 0.35s ease;
}

.fc-event-card::after {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 40px;
    height: 40px;
    background: radial-gradient(circle at top right, rgba(78, 115, 223, 0.08) 0%, transparent 70%);
    border-radius: 0 0.875rem 0 0;
    pointer-events: none;
}

.fc-event-card:hover {
    transform: translateY(-4px) scale(1.02);
    box-shadow: 0 10px 32px rgba(0, 67, 132, 0.18), 0 6px 12px rgba(0, 0, 0, 0.12);
    background: linear-gradient(135deg, #ffffff 0%, #eef5ff 100%) !important;
    border-left-width: 7px;
}

.fc-event-card:hover::before {
    opacity: 1;
}

.fc-event-card:hover::after {
    background: radial-gradient(circle at top right, rgba(78, 115, 223, 0.15) 0%, transparent 70%);
}

/* Event card content improvements */
.fc-event-card .event-title {
    font-weight: 700;
    font-size: 1.05rem;
    line-height: 1.5;
    margin-bottom: 0.6rem;
    color: #1f2937;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: visible;
    word-wrap: break-word;
    letter-spacing: -0.015em;
    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
    min-height: fit-content;
}

.fc-event-card .event-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.65rem 1.1rem;
    margin-top: 0.65rem;
    padding-top: 0.65rem;
    border-top: 1.5px solid rgba(78, 115, 223, 0.12);
    min-height: fit-content;
}

.fc-event-card .meta-item {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.875rem;
    color: #4b5563;
    font-weight: 500;
    transition: all 0.2s ease;
    padding: 0.25rem 0.5rem;
    background: rgba(255, 255, 255, 0.7);
    border-radius: 6px;
    white-space: nowrap;
}

.fc-event-card .meta-item i {
    font-size: 1rem;
    opacity: 0.9;
}

.fc-event-card .meta-item--time i {
    color: #4e73df;
}

.fc-event-card .meta-item--venue i {
    color: #1cc88a;
}

.fc-event-card .meta-item--faculty i {
    color: #f6c23e;
}

.fc-event-card:hover .meta-item {
    color: #1f2937;
    background: rgba(255, 255, 255, 0.95);
    transform: translateY(-1px);
}

.fc-event-card:hover .meta-item i {
    opacity: 1;
}

/* Dense mode for days with many events */
.fc-daygrid-day.dense-day .fc-event-card {
    padding: 0.5rem 0.65rem;
    border-radius: 0.625rem;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.09);
    margin: 0.25rem 0;
    min-height: fit-content;
}

.fc-daygrid-day.dense-day .fc-event-card .event-title {
    font-size: 0.9rem;
    font-weight: 700;
    -webkit-line-clamp: 2;
    line-height: 1.4;
    margin-bottom: 0.4rem;
}

.fc-daygrid-day.dense-day .fc-event-card .event-meta { 
    margin-top: 0.35rem;
    padding-top: 0.35rem;
    gap: 0.4rem 0.6rem;
}

.fc-daygrid-day.dense-day .fc-event-card .event-meta .meta-item { 
    font-size: 0.75rem;
    padding: 0.2rem 0.4rem;
}

.fc-daygrid-day.dense-day .fc-event-card .event-meta .meta-item--time { 
    display: inline-flex;
}

.fc-daygrid-day.dense-day .fc-event-card .event-meta .meta-item--venue { 
    display: inline-flex;
}

.fc-daygrid-day.dense-day .fc-event-card .event-meta .meta-item--faculty { 
    display: none;
}

.fc-daygrid-day.dense-day .fc-event-card .event-badge {
    font-size: 0.65rem;
    padding: 0.2rem 0.5rem;
}

/* Popover styling for "+ more" */
.fc-popover {
    border-radius: 18px !important;
    box-shadow: 0 16px 64px rgba(0, 0, 0, 0.18), 0 6px 20px rgba(0, 0, 0, 0.12) !important;
    border: 2px solid #4e73df !important;
    overflow: hidden;
    max-height: 650px;
    display: flex;
    flex-direction: column;
    backdrop-filter: blur(12px);
}

.fc-popover .fc-popover-title {
    background: linear-gradient(135deg, #4e73df 0%, #3a5bc7 100%);
    color: white;
    font-weight: 700;
    flex-shrink: 0;
    position: sticky;
    top: 0;
    z-index: 10;
    padding: 1.1rem 1.4rem;
    font-size: 1rem;
    letter-spacing: 0.4px;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.15);
    text-transform: uppercase;
}

/* Make popover body scrollable for many events */
.fc-popover .fc-popover-body {
    max-height: 450px;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 1rem;
    scrollbar-width: thin;
    scrollbar-color: #4e73df #f3f4f6;
    background: linear-gradient(to bottom, #ffffff 0%, #f8fbff 100%);
}

/* Custom scrollbar for popover body */
.fc-popover .fc-popover-body::-webkit-scrollbar {
    width: 12px;
}

.fc-popover .fc-popover-body::-webkit-scrollbar-track {
    background: #f3f4f6;
    border-radius: 12px;
    margin: 0.5rem 0;
}

.fc-popover .fc-popover-body::-webkit-scrollbar-thumb {
    background: linear-gradient(180deg, #4e73df 0%, #3a5bc7 100%);
    border-radius: 12px;
    border: 3px solid #f3f4f6;
    transition: background 0.2s ease;
}

.fc-popover .fc-popover-body::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(180deg, #3a5bc7 0%, #2d4aa7 100%);
    border-width: 2px;
}

.fc-popover .fc-popover-body .fc-event-card {
    margin: 0.6rem 0;
    padding: 1rem 1.1rem;
    border-left: 6px solid var(--primary-color);
    background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%) !important;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.09);
    border-radius: 0.875rem;
}

/* Ensure default popover events look like cards */
.fc-popover .fc-popover-body .fc-event {
    padding: 0.9rem;
    margin: 0.6rem 0;
    background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
    border-radius: 14px;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.09);
    border-left: 5px solid var(--primary-color);
    transition: all 0.25s ease;
}

.fc-popover .fc-popover-body .fc-event:hover {
    transform: translateX(6px);
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.14);
}

/* Mobile popover adjustments */
@media (max-width: 575.98px) {
    .fc-popover {
        max-width: 95vw !important;
        left: 2.5vw !important;
        max-height: 70vh !important;
    }

    .fc-popover .fc-popover-body {
        max-height: 60vh !important;
    }

    .fc-popover .fc-popover-body .fc-event-card {
        padding: 0.5rem 0.4rem;
        font-size: 0.8rem;
    }

    .fc-popover .fc-popover-body .fc-event-card .event-title {
        font-size: 0.75rem !important;
    }
}

@media (max-width: 767.98px) {
    .fc-popover {
        max-width: 90vw !important;
    }

    .fc-popover .fc-popover-body {
        max-height: 65vh !important;
    }
}

/* Event badges within cards */
.fc-event-card .event-badge {
    display: inline-flex;
    align-items: center;
    font-size: 0.72rem;
    padding: 0.3rem 0.75rem;
    border-radius: 999px;
    background: linear-gradient(135deg, #4e73df 0%, #3a5bc7 100%);
    color: #fff;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    box-shadow: 0 2px 6px rgba(78, 115, 223, 0.25), 0 1px 3px rgba(0, 0, 0, 0.1);
    transition: all 0.25s ease;
    white-space: nowrap;
    position: relative;
    overflow: hidden;
}

.fc-event-card .event-badge::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
    transition: left 0.5s ease;
}

.fc-event-card:hover .event-badge {
    transform: scale(1.08) translateY(-1px);
    box-shadow: 0 4px 10px rgba(78, 115, 223, 0.35), 0 2px 5px rgba(0, 0, 0, 0.15);
}

.fc-event-card:hover .event-badge::before {
    left: 100%;
}

/* Optional type-based accents */
.fc-event-card[data-event-type="lecture"] {
    border-left-color: #4e73df;
    background: linear-gradient(135deg, #ffffff 0%, #f0f5ff 100%) !important;
}

.fc-event-card[data-event-type="lecture"]::after {
    background: radial-gradient(circle at top right, rgba(78, 115, 223, 0.12) 0%, transparent 70%);
}

.fc-event-card[data-event-type="exam"] {
    border-left-color: #e74a3b;
    background: linear-gradient(135deg, #ffffff 0%, #fff6f5 100%) !important;
}

.fc-event-card[data-event-type="exam"]::after {
    background: radial-gradient(circle at top right, rgba(231, 74, 59, 0.12) 0%, transparent 70%);
}

.fc-event-card[data-event-type="meeting"] {
    border-left-color: #1cc88a;
    background: linear-gradient(135deg, #ffffff 0%, #f0fdf8 100%) !important;
}

.fc-event-card[data-event-type="meeting"]::after {
    background: radial-gradient(circle at top right, rgba(28, 200, 138, 0.12) 0%, transparent 70%);
}

.fc-event-card[data-event-type="workshop"] {
    border-left-color: #f6c23e;
    background: linear-gradient(135deg, #ffffff 0%, #fffcf2 100%) !important;
}

.fc-event-card[data-event-type="workshop"]::after {
    background: radial-gradient(circle at top right, rgba(246, 194, 62, 0.12) 0%, transparent 70%);
}

.fc-event-card[data-event-type="lecture"]:hover {
    background: linear-gradient(135deg, #fafcff 0%, #e3edff 100%) !important;
}

.fc-event-card[data-event-type="lecture"]:hover::after {
    background: radial-gradient(circle at top right, rgba(78, 115, 223, 0.2) 0%, transparent 70%);
}

.fc-event-card[data-event-type="exam"]:hover {
    background: linear-gradient(135deg, #fffafa 0%, #ffe8e8 100%) !important;
}

.fc-event-card[data-event-type="exam"]:hover::after {
    background: radial-gradient(circle at top right, rgba(231, 74, 59, 0.2) 0%, transparent 70%);
}

.fc-event-card[data-event-type="meeting"]:hover {
    background: linear-gradient(135deg, #fafffe 0%, #e0f9ef 100%) !important;
}

.fc-event-card[data-event-type="meeting"]:hover::after {
    background: radial-gradient(circle at top right, rgba(28, 200, 138, 0.2) 0%, transparent 70%);
}

.fc-event-card[data-event-type="workshop"]:hover {
    background: linear-gradient(135deg, #fffef9 0%, #fff2d0 100%) !important;
}

.fc-event-card[data-event-type="workshop"]:hover::after {
    background: radial-gradient(circle at top right, rgba(246, 194, 62, 0.2) 0%, transparent 70%);
}

/* Improved stacking for multiple events in same day */
.fc-daygrid-day-frame {
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.fc-daygrid-day-frame .fc-event-card {
    margin: 0.25rem 0;
    background: #fff !important;
    box-shadow: var(--shadow-sm);
    flex-shrink: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}

.fc-daygrid-day-frame .fc-event-card .event-title { 
    font-size: 0.9rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.fc-daygrid-day-frame .fc-event-card .meta-item { 
    font-size: 0.8rem;
    display: none;
}

/* Focus visibility on events (GIGW) */
.fc-event-card:focus-visible,
.fc-timegrid-event:focus-visible {
    outline: 3px solid var(--primary-color);
    outline-offset: 2px;
    box-shadow: 0 0 0 4px rgba(0, 67, 132, 0.2);
}

/* Timetable styling */
.timetable-grid {
    border-collapse: separate;
    border-spacing: 0;
}

.timetable-grid th {
    font-weight: 600;
    color: #ffffff;
    background: var(--primary-color);
    padding: 1rem 0.75rem;
    border-bottom: 2px solid var(--primary-color);
}

.timetable-grid td {
    padding: 0.75rem;
    border: 1px solid var(--border-color);
    vertical-align: top;
    transition: background-color 0.2s ease;
    max-height: 300px;
    overflow-y: auto;
    position: relative;
}

/* Scrollbar styling for timetable cells */
.timetable-grid td::-webkit-scrollbar {
    width: 8px;
}

.timetable-grid td::-webkit-scrollbar-track {
    background: rgba(0, 67, 132, 0.05);
    border-radius: 4px;
}

.timetable-grid td::-webkit-scrollbar-thumb {
    background: var(--primary-color);
    border-radius: 4px;
    transition: background 0.2s ease;
}

.timetable-grid td::-webkit-scrollbar-thumb:hover {
    background: var(--primary-dark);
}

/* Firefox scrollbar styling */
.timetable-grid td {
    scrollbar-width: thin;
    scrollbar-color: var(--primary-color) rgba(0, 67, 132, 0.05);
}

.timetable-grid td:hover {
    background-color: rgba(0, 67, 132, 0.02);
}

/* Visual indicator for scrollable content */
.timetable-grid td.has-scroll::after {
    content: '';
    position: sticky;
    bottom: 0;
    left: 0;
    right: 0;
    height: 30px;
    background: linear-gradient(to top, rgba(255, 255, 255, 0.95), transparent);
    pointer-events: none;
    opacity: 0;
    transition: opacity 0.3s ease;
}

.timetable-grid td.has-scroll:not(.scrolled-bottom)::after {
    opacity: 1;
}

/* Scroll indicator icon */
.timetable-grid td.has-scroll:not(.scrolled-bottom)::before {
    content: '⌄';
    position: sticky;
    bottom: 5px;
    left: 50%;
    transform: translateX(-50%);
    display: block;
    width: 24px;
    height: 24px;
    line-height: 24px;
    text-align: center;
    color: var(--primary-color);
    font-size: 1.2rem;
    font-weight: bold;
    background: white;
    border-radius: 50%;
    box-shadow: 0 2px 8px rgba(0, 67, 132, 0.3);
    z-index: 10;
    animation: bounce 2s infinite;
    pointer-events: none;
}

@keyframes bounce {
    0%, 20%, 50%, 80%, 100% {
        transform: translateX(-50%) translateY(0);
    }
    40% {
        transform: translateX(-50%) translateY(-5px);
    }
    60% {
        transform: translateX(-50%) translateY(-3px);
    }
}

.timetable-grid .time-column {
    min-width: 120px;
    font-weight: 600;
    color: var(--secondary-color);
    background-color: rgba(175, 41, 16, 0.05);
}

/* List Event Cards */
.list-event-card {
    background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
    border: 1.5px solid #e5e7eb;
    border-radius: 16px;
    transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
    border-left: 6px solid var(--primary-color) !important;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.09), 0 2px 6px rgba(0, 0, 0, 0.06);
    position: relative;
    cursor: pointer;
    overflow: visible;
    min-height: fit-content;
    padding: 1rem 1.25rem;
}

.list-event-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--primary-color) 0%, rgba(78, 115, 223, 0.5) 70%, transparent 100%);
    opacity: 0;
    transition: opacity 0.35s ease;
    border-radius: 16px 16px 0 0;
}

.list-event-card::after {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 50px;
    height: 50px;
    background: radial-gradient(circle at top right, rgba(78, 115, 223, 0.08) 0%, transparent 70%);
    border-radius: 0 16px 0 0;
    pointer-events: none;
}

.list-event-card:hover {
    transform: translateX(8px) translateY(-3px);
    box-shadow: 0 10px 32px rgba(0, 67, 132, 0.18), 0 6px 12px rgba(0, 0, 0, 0.12);
    z-index: 10;
    background: linear-gradient(135deg, #ffffff 0%, #eef5ff 100%);
    border-left-width: 7px;
}

.list-event-card:hover::before {
    opacity: 1;
}

.list-event-card:hover::after {
    background: radial-gradient(circle at top right, rgba(78, 115, 223, 0.15) 0%, transparent 70%);
}

.list-event-card:focus-visible {
    outline: 3px solid var(--primary-color);
    outline-offset: 4px;
    box-shadow: 0 0 0 6px rgba(0, 67, 132, 0.15);
}

/* Hover tooltip for full details */
.list-event-card .event-tooltip {
    position: absolute;
    top: 100%;
    left: 0;
    min-width: 320px;
    background: white;
    border: 2px solid #4e73df;
    border-radius: 14px;
    box-shadow: 0 12px 48px rgba(0, 0, 0, 0.15), 0 4px 16px rgba(0, 0, 0, 0.1);
    padding: 1.25rem;
    margin-top: 0.75rem;
    opacity: 0;
    visibility: hidden;
    transform: translateY(-15px);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    z-index: 1000;
    pointer-events: none;
    backdrop-filter: blur(10px);
}

.list-event-card:hover .event-tooltip {
    opacity: 1;
    visibility: visible;
    transform: translateY(0);
}

/* Show tooltip on keyboard focus for accessibility */
.list-event-card:focus-within .event-tooltip,
.list-event-card:focus .event-tooltip {
    opacity: 1;
    visibility: visible;
    transform: translateY(0);
}

.event-tooltip .tooltip-title {
    font-weight: 700;
    font-size: 1.1rem;
    color: #1f2937;
    margin-bottom: 1rem;
    padding-bottom: 0.75rem;
    border-bottom: 3px solid #4e73df;
    background: linear-gradient(135deg, #4e73df 0%, #3a5bc7 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.event-tooltip .tooltip-row {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    margin-bottom: 0.75rem;
    font-size: 0.9rem;
}

.event-tooltip .tooltip-row i {
    color: #4e73df;
    margin-top: 0.15rem;
    flex-shrink: 0;
    font-size: 1.1rem;
}

.event-tooltip .tooltip-label {
    font-weight: 600;
    color: #374151;
    min-width: 70px;
}

.event-tooltip .tooltip-value {
    color: #6b7280;
    flex: 1;
    line-height: 1.5;
}

.list-event-card .group-badge {
    display: inline-flex;
    align-items: center;
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.3rem 0.75rem;
    border-radius: 999px;
    color: white;
    background: linear-gradient(135deg, #4e73df 0%, #3a5bc7 100%);
    margin-bottom: 0.5rem;
    box-shadow: 0 2px 6px rgba(78, 115, 223, 0.25);
    text-transform: uppercase;
    letter-spacing: 0.6px;
    white-space: nowrap;
}

.list-event-card .title {
    font-weight: 700;
    font-size: 1.1rem;
    line-height: 1.6;
    color: #1f2937;
    margin-bottom: 0.65rem;
    word-wrap: break-word;
    overflow: visible;
    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
}

.list-event-card .meta {
    color: #4b5563;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    gap: 0.6rem;
    font-weight: 500;
    margin-top: 0.4rem;
    padding: 0.3rem 0.6rem;
    background: rgba(255, 255, 255, 0.7);
    border-radius: 8px;
    width: fit-content;
}

.list-event-card .meta i {
    color: #4e73df;
    font-size: 1rem;
}

.list-event-card:hover .meta {
    background: rgba(255, 255, 255, 0.95);
    color: #1f2937;
}

/* Group-specific backgrounds */
.list-event-card[data-group="Group A"],
.list-event-card[data-group*="Group A"] {
    background: #e8e4f3;
    border-left-color: #8b7ab8 !important;
}

.list-event-card[data-group="Group B"],
.list-event-card[data-group*="Group B"] {
    background: #d4edda;
    border-left-color: #5cb85c !important;
}

.list-event-card[data-group*="Group A"] .group-badge {
    background: #b8a9d6;
    color: #5a4a7d;
}

.list-event-card[data-group*="Group B"] .group-badge {
    background: #8fd19e;
    color: #2d5f37;
}

/* Break / Lunch rows */
.timetable-grid tr.break-row th,
.timetable-grid tr.break-row td {
    background: #fff7ec;
}

.timetable-grid tr.lunch-row th,
.timetable-grid tr.lunch-row td {
    background: #fff2f0;
}

/* Institution name styling */
.institution-name.hindi-text {
    font-family: 'Noto Sans Devanagari', 'Arial', sans-serif;
    font-weight: 600;
    font-size: 1.25rem;
}

.institution-name.english-text {
    font-family: 'Montserrat', 'Noto Sans', 'Noto Sans Devanagari', system-ui, sans-serif;
    font-weight: 600;
    font-size: 1.1rem;
}

/* Form styling */
.form-label {
    font-weight: 600;
    color: var(--text-dark);
    margin-bottom: 0.5rem;
}

.form-label.required::after {
    content: " *";
    color: var(--danger-color);
}

.form-control,
.form-select {
    border: 2px solid var(--border-color);
    border-radius: 8px;
    padding: 0.625rem 0.875rem;
    transition: var(--transition);
    font-size: 0.95rem;
}

.form-control:focus,
.form-select:focus {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 0.25rem rgba(0, 67, 132, 0.15);
    outline: none;
}

.form-control:hover:not(:focus):not(:disabled),
.form-select:hover:not(:focus):not(:disabled) {
    border-color: var(--primary-color);
}

.readonly-checkbox {
    opacity: 0.6;
    cursor: not-allowed;
}

/* Custom Checkbox/Radio - GIGW Compliant */
.form-check-input {
    width: 1.25rem;
    height: 1.25rem;
    border: 2px solid var(--primary-color);
    cursor: pointer;
}

.form-check-input:checked {
    background-color: var(--primary-color);
    border-color: var(--primary-color);
}

.form-check-input:focus {
    box-shadow: 0 0 0 0.25rem rgba(0, 67, 132, 0.25);
    border-color: var(--primary-color);
}

/* Modal improvements */
.modal-header {
    padding: 1.5rem;
    background: linear-gradient(135deg, rgba(0, 67, 132, 0.05), rgba(175, 41, 16, 0.05));
    border-bottom: 2px solid var(--primary-color);
}

.modal-header .modal-title {
    font-weight: 600;
    color: white;
}

.modal-body {
    padding: 1.5rem;
}

.modal-footer {
    padding: 1rem 1.5rem;
    background-color: var(--light-bg);
}

.control-panel {
    /* backdrop-filter creates a stacking context; dropdown then stays under fixed chrome */
    border: 1px solid rgba(0, 67, 132, 0.1) !important;
    overflow: visible !important;
    position: relative;
}

.bg-gradient {
    background: linear-gradient(135deg, rgba(0, 67, 132, 0.03), rgba(175, 41, 16, 0.03));
}

.logo-wrapper {
    transition: var(--transition);
}

.logo-wrapper:hover {
    transform: scale(1.05);
}

.week-controls {
    transition: var(--transition);
}

.week-badge {
    margin-top: 0.5rem;
}

.badge {
    font-weight: 600;
    letter-spacing: 0.5px;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .timetable-header .institution-name {
        font-size: 1rem;
    }

    .modal-dialog {
        margin: 0.5rem;
    }

    .btn-group {
        width: 100%;
        justify-content: center;
    }

    .control-panel {
        flex-direction: column;
        align-items: stretch !important;
    }

    .control-panel .btn-group {
        width: 100%;
    }

    .control-panel .btn {
        flex: 1;
    }
}

/* Empty State Styling */
.empty-state {
    padding: 3rem 2rem;
    text-align: center;
}

.empty-state i {
    opacity: 0.3;
}

.empty-state p {
    font-size: 1.1rem;
}

/* Loading State */
.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255, 255, 255, 0.9);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
}

.loading-spinner {
    width: 3rem;
    height: 3rem;
    border: 4px solid var(--border-color);
    border-top-color: var(--primary-color);
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

/* Auto-hide the calendar loading overlay after 2 seconds */
#calendarLoadingOverlay {
    animation: fadeOut 0.5s ease-in-out 2s forwards;
}

@keyframes fadeOut {
    to {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
    }
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

/* Focus indicators for accessibility */
:focus-visible {
    outline: 2px solid var(--primary-color);
    outline-offset: 2px;
}

/* High contrast mode support */
@media (prefers-contrast: high) {
    .btn-outline-primary {
        border-width: 2px;
    }

    .fc-event-card {
        border-width: 2px;
    }
    .list-event-card { border-width: 2px; }
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {

    .fc-event-card,
    .btn {
        transition: none;
    }
}

/* Compact density mode */
body.compact-mode .fc { font-size: 0.85rem; }
body.compact-mode .fc-event-card {
    padding: 0.35rem 0.5rem;
    border-left-width: 3px;
    border-radius: 0.375rem;
}
body.compact-mode .fc-event-card .event-title { font-size: 0.85rem; }
body.compact-mode .fc-event-card .event-meta .meta-item { display: none; }
body.compact-mode .fc-event-card .event-meta .meta-item--time { display: inline-flex; }
body.compact-mode .fc-popover .fc-popover-body .fc-event-card { padding: 0.5rem 0.625rem; }

body.compact-mode .list-event-card { padding: 0.5rem 0.625rem !important; border-radius: 10px; }
body.compact-mode .list-event-card .title { font-size: 0.95rem; }
body.compact-mode .list-event-card .meta:not(:first-of-type) { display: none; }
body.compact-mode .list-event-card .event-tooltip { display: none; }

/* Compact mode - reduce cell height for better fit */
body.compact-mode .timetable-grid td {
    max-height: 200px;
}

body.compact-mode .timetable-grid td.has-scroll:not(.scrolled-bottom)::before {
    width: 20px;
    height: 20px;
    line-height: 20px;
    font-size: 1rem;
}

/* FullCalendar "+ more" text styling */
.fc-daygrid-day-more-link {
    font-size: 1.25rem !important;
    font-weight: 700 !important;
    color: #ffffff !important;
    background-color: var(--primary-color) !important;
    padding: 0.5rem 0.75rem !important;
    border-radius: 0.375rem !important;
    display: inline-block !important;
    transition: all 0.2s ease !important;
    text-decoration: none !important;
    background: linear-gradient(135deg, var(--primary-color), #0066cc) !important;
}

.fc-daygrid-day-more-link:hover {
    background: linear-gradient(135deg, var(--primary-dark), #004384) !important;
    transform: scale(1.08);
    box-shadow: 0 4px 12px rgba(0, 67, 132, 0.4) !important;
    color: #ffffff !important;
}

/* Fallback for other FullCalendar versions */
.fc-more-link {
    font-size: 1.25rem !important;
    font-weight: 700 !important;
    color: #ffffff !important;
    background-color: var(--primary-color) !important;
    padding: 0.5rem 0.75rem !important;
    border-radius: 0.375rem !important;
    display: inline-block !important;
    transition: all 0.2s ease !important;
}

.fc-more-link:hover {
    background-color: var(--primary-dark) !important;
    transform: scale(1.08);
    color: #ffffff !important;
}

/* TimeGrid "+ more" links for week and day views */
.fc-timegrid-more-link,
.fc-timegrid .fc-more-link {
    font-size: 1rem !important;
    font-weight: 700 !important;
    color: #ffffff !important;
    background: linear-gradient(135deg, var(--primary-color), #0066cc) !important;
    padding: 0.4rem 0.6rem !important;
    border-radius: 0.375rem !important;
    display: inline-block !important;
    transition: all 0.2s ease !important;
    text-decoration: none !important;
    box-shadow: 0 2px 4px rgba(0, 67, 132, 0.2) !important;
}

.fc-timegrid-more-link:hover,
.fc-timegrid .fc-more-link:hover {
    background: linear-gradient(135deg, var(--primary-dark), #004384) !important;
    transform: scale(1.05) !important;
    box-shadow: 0 4px 8px rgba(0, 67, 132, 0.4) !important;
    color: #ffffff !important;
}

/* Timeline View - Modern Design */
.timeline-container {
    display: flex;
    gap: 2rem;
    padding: 2rem;
    background: white;
    border-radius: 12px;
    box-shadow: var(--shadow);
}

.timeline-times {
    width: 120px;
    flex-shrink: 0;
    padding-right: 1rem;
    border-right: 2px solid var(--border-color);
}

.timeline-time-label {
    height: 80px;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    font-weight: 600;
    color: var(--primary-color);
    font-size: 0.95rem;
    position: relative;
}

.timeline-time-label::after {
    content: '';
    position: absolute;
    right: -1rem;
    top: 50%;
    width: 8px;
    height: 8px;
    background: var(--primary-color);
    border-radius: 50%;
    transform: translateY(-50%);
}

.timeline-slots {
    flex: 1;
    position: relative;
    min-height: 600px;
}

.timeline-slot {
    position: relative;
    height: 80px;
    border-bottom: 1px solid var(--border-color);
    transition: background-color 0.2s ease;
}

.timeline-slot:hover {
    background-color: rgba(0, 67, 132, 0.02);
}

.timeline-slot:last-child {
    border-bottom: none;
}

.timeline-event-card {
    position: absolute;
    left: 0;
    right: 0;
    background: white;
    border-radius: 8px;
    padding: 1rem;
    border-left: 4px solid var(--primary-color);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    transition: var(--transition);
    cursor: pointer;
    overflow: hidden;
}

.timeline-event-card:hover {
    transform: translateX(4px);
    box-shadow: 0 4px 16px rgba(0, 67, 132, 0.2);
    border-left-width: 6px;
}

.timeline-event-card .event-title {
    font-weight: 600;
    color: var(--text-dark);
    margin-bottom: 0.5rem;
    font-size: 1rem;
    line-height: 1.4;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.timeline-event-card .event-time {
    font-size: 0.875rem;
    color: var(--text-muted);
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 0.25rem;
}

.timeline-event-card .event-time i {
    font-size: 1rem;
}

.timeline-event-card .event-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-top: 0.75rem;
}

.timeline-event-card .event-badge {
    font-size: 0.75rem;
    padding: 0.25rem 0.625rem;
    border-radius: 12px;
    background-color: #4e73df;
    color: var(--primary-color);
    font-weight: 600;
    letter-spacing: 0.3px;
}

/* Event Type Colors */
.timeline-event-card[data-event-type="lecture"] {
    border-left-color: #4e73df;
}

.timeline-event-card[data-event-type="exam"] {
    border-left-color: #e74a3b;
}

.timeline-event-card[data-event-type="meeting"] {
    border-left-color: #1cc88a;
}

.timeline-event-card[data-event-type="workshop"] {
    border-left-color: #f6c23e;
}

/* Timeline Responsive Design */
@media (max-width: 768px) {
    .timeline-container {
        padding: 1rem;
        gap: 1rem;
    }

    .timeline-times {
        width: 80px;
    }

    .timeline-time-label {
        font-size: 0.85rem;
    }

    .timeline-event-card {
        padding: 0.75rem;
    }

    .timeline-event-card .event-title {
        font-size: 0.9rem;
    }
}

/* ========== COMPREHENSIVE RESPONSIVE DESIGN ========== */

/* Extra Small Devices (< 576px) */
@media (max-width: 575.98px) {
    /* General Layout */
    .container-fluid {
        padding: 0.5rem;
    }

    /* Course Header */
    .course-header {
        padding: 1rem 0.75rem;
        margin-bottom: 1rem !important;
    }

    .course-header h1 {
        font-size: 1.15rem;
        margin-bottom: 0.5rem;
    }

    .course-header p {
        font-size: 0.8rem;
    }

    .course-header .badge {
        font-size: 0.75rem;
        padding: 0.25rem 0.5rem;
    }

    /* Control Panel */
    .control-panel {
        flex-direction: column !important;
        align-items: stretch !important;
        padding: 1rem 0.75rem !important;
        gap: 0.75rem !important;
    }

    .view-toggle-section {
        flex-direction: column !important;
        width: 100%;
        gap: 0.75rem !important;
    }

    .view-toggle-section .text-muted {
        display: none !important;
    }

    .btn-group {
        display: flex;
        width: 100%;
        gap: 0.5rem;
    }

    .btn-group .btn {
        flex: 1;
        font-size: 0.8rem;
        padding: 0.4rem 0.5rem;
    }

    .btn-group .btn i {
        margin-right: 0.25rem;
    }

    .density-toggle {
        width: 100%;
    }

    .density-toggle .btn {
        width: 100%;
        font-size: 0.8rem;
    }

    #courseFilter {
        width: 100% !important;
        min-width: unset !important;
        font-size: 0.9rem;
        padding: 0.5rem;
    }

    #createEventButton {
        width: 100%;
        font-size: 0.85rem;
        padding: 0.6rem !important;
    }

    /* Calendar Container */
    .card {
        border-left-width: 3px !important;
    }

    .card-body {
        padding: 1rem !important;
    }

    .calendar-container {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior-x: contain;
    }

    #calendar .fc-view-harness {
        min-height: 320px;
    }

    /* FullCalendar Adjustments */
    .fc {
        font-size: 0.8rem;
    }

    .fc-col-header-cell {
        padding: 0.5rem 0.25rem !important;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .fc-daygrid-day-number {
        font-size: 0.75rem;
        padding: 0.35rem;
    }

    .fc-event-card {
        padding: 0.35rem 0.4rem !important;
        border-radius: 0.3rem;
        margin: 0.15rem 0 !important;
        font-size: 0.7rem;
        background: #fff !important;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .fc-event-card .event-title {
        font-size: 0.75rem !important;
        line-height: 1.2 !important;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 100%;
    }

    .fc-event-card .event-meta {
        gap: 0.3rem 0.5rem !important;
        margin-top: 0.15rem;
        flex-wrap: wrap;
    }

    .fc-event-card .meta-item {
        font-size: 0.7rem !important;
        display: none !important;
        white-space: nowrap;
    }

    .fc-event-card .event-badge {
        font-size: 0.65rem !important;
        padding: 0.1rem 0.35rem !important;
        white-space: nowrap;
    }

    .fc-daygrid-day-more-link {
        font-size: 0.8rem !important;
        padding: 0.3rem 0.5rem !important;
    }

    /* List View / Timetable */
    .timetable-header {
        padding: 1rem !important;
        border-radius: 0.75rem !important;
    }

    .timetable-header .row {
        gap: 1rem !important;
    }

    .timetable-header .col-md-2,
    .timetable-header .col-md-6,
    .timetable-header .col-md-4 {
        text-align: center !important;
    }

    .logo-wrapper {
        padding: 0.5rem !important;
    }

    .logo-wrapper img {
        width: 50px !important;
        height: 50px !important;
    }

    .timetable-header h1 {
        font-size: 1rem !important;
        margin-bottom: 0.5rem !important;
    }

    .timetable-header p {
        font-size: 0.75rem;
    }

    .week-controls {
        padding: 0.75rem !important;
    }

    .week-controls .btn-group {
        margin-bottom: 0.75rem;
        gap: 0.25rem;
    }

    .week-controls .btn {
        font-size: 0.75rem;
        padding: 0.4rem 0.5rem;
    }

    .week-badge .badge {
        font-size: 0.75rem !important;
        padding: 0.35rem 0.75rem !important;
    }

    /* Week Cards */
    .week-cards .row {
        gap: 0.75rem !important;
    }

    .week-cards .row > * {
        flex: 0 0 100%;
        max-width: 100%;
    }

    .week-card {
        padding: 0.75rem !important;
    }

    .week-card-date {
        font-size: 0.8rem;
    }

    .week-card-day {
        font-size: 0.7rem;
    }

    /* Timetable Grid */
    .timetable-container {
        border-radius: 0.5rem;
        overflow: hidden;
    }

    .timetable-container .table-responsive {
        -webkit-overflow-scrolling: touch;
        overflow-x: auto;
        overscroll-behavior-x: contain;
    }

    .table-responsive {
        font-size: 0.8rem;
    }

    .timetable-grid th,
    .timetable-grid td {
        padding: 0.5rem 0.35rem !important;
        font-size: 0.75rem;
    }

    .timetable-grid .time-column {
        min-width: 70px;
        font-size: 0.7rem;
    }

    .timetable-grid td {
        max-height: 200px;
    }

    /* List Event Cards */
    .list-event-card {
        padding: 0.65rem !important;
        border-radius: 0.5rem;
        margin-bottom: 0.5rem;
    }

    .list-event-card .title {
        font-size: 0.85rem;
    }

    .list-event-card .meta {
        font-size: 0.75rem;
    }

    .list-event-card .event-tooltip {
        min-width: 200px;
        font-size: 0.75rem;
        padding: 0.65rem;
    }

    .list-event-card .group-badge {
        font-size: 0.65rem;
        padding: 0.1rem 0.35rem;
    }

    /* Form Elements */
    .form-label {
        font-size: 0.85rem;
    }

    .form-control,
    .form-select {
        font-size: 0.85rem;
        padding: 0.5rem 0.65rem;
    }

    .form-check-input {
        width: 1.1rem;
        height: 1.1rem;
    }

    /* Modal */
    .modal-dialog {
        margin: 0.5rem !important;
    }

    .modal-content {
        border-radius: 0.75rem;
    }

    .modal-header {
        padding: 1rem !important;
    }

    .modal-header .modal-title {
        font-size: 1rem;
    }

    .modal-body {
        padding: 1rem !important;
        font-size: 0.85rem;
    }

    .modal-footer {
        padding: 0.75rem 1rem !important;
    }

    .modal-footer .btn {
        font-size: 0.8rem;
        padding: 0.5rem 0.75rem;
    }

    /* Buttons */
    .btn {
        font-size: 0.85rem;
        padding: 0.5rem 0.75rem;
    }

    .btn-lg {
        padding: 0.6rem 0.9rem;
        font-size: 0.9rem;
    }

    /* Badges */
    .badge {
        font-size: 0.65rem;
    }

    /* Utility Classes */
    .p-3 {
        padding: 0.75rem !important;
    }

    .p-4 {
        padding: 1rem !important;
    }

    .p-md-4 {
        padding: 1rem !important;
    }

    .mb-3 {
        margin-bottom: 0.75rem !important;
    }

    .mb-4 {
        margin-bottom: 1rem !important;
    }

    .gap-3 {
        gap: 0.75rem !important;
    }

    .gap-4 {
        gap: 1rem !important;
    }
}

/* Small Devices (576px to 767px) */
@media (max-width: 767.98px) {
    .course-header {
        padding: 1.5rem 1rem;
    }

    .course-header h1 {
        font-size: 1.35rem;
    }

    .control-panel {
        flex-direction: column;
        align-items: stretch !important;
    }

    .view-toggle-section {
        flex-direction: column;
        width: 100%;
    }

    .btn-group {
        width: 100%;
    }

    .btn-group .btn {
        flex: 1;
        font-size: 0.85rem;
    }

    #courseFilter {
        width: 100% !important;
        min-width: unset !important;
    }

    #createEventButton {
        width: 100%;
    }

    .fc {
        font-size: 0.85rem;
    }

    .fc-col-header-cell {
        padding: 0.75rem 0.4rem !important;
        font-size: 0.8rem;
    }

    .fc-daygrid-day-number {
        font-size: 0.8rem;
        padding: 0.4rem;
    }

    .fc-event-card {
        padding: 0.65rem 0.75rem !important;
        border-radius: 0.625rem;
        margin: 0.3rem 0 !important;
        font-size: 0.8rem;
        background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%) !important;
        overflow: visible;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.09);
        min-height: fit-content;
    }

    .fc-event-card .event-title {
        font-size: 0.9rem !important;
        line-height: 1.4 !important;
        overflow: visible;
        -webkit-line-clamp: 3;
        display: -webkit-box;
        -webkit-box-orient: vertical;
        margin-bottom: 0.45rem !important;
        word-break: break-word;
    }

    .fc-event-card .event-meta {
        gap: 0.4rem 0.6rem !important;
        margin-top: 0.35rem;
        padding-top: 0.4rem;
        flex-wrap: wrap;
        border-top-width: 1px;
    }

    .fc-event-card .meta-item {
        font-size: 0.75rem !important;
        padding: 0.2rem 0.4rem !important;
        gap: 0.3rem;
    }
    
    .fc-event-card .meta-item--time {
        display: inline-flex !important;
    }
    
    .fc-event-card .meta-item--venue {
        display: inline-flex !important;
    }
    
    .fc-event-card .meta-item--faculty {
        display: none !important;
    }

    .fc-event-card .event-badge {
        font-size: 0.65rem !important;
        padding: 0.25rem 0.5rem !important;
        white-space: nowrap;
    }

    .timetable-header .row {
        flex-direction: column;
        text-align: center;
    }

    .timetable-header .col-md-2,
    .timetable-header .col-md-6,
    .timetable-header .col-md-4 {
        flex: 0 0 100%;
    }

    .timetable-grid th,
    .timetable-grid td {
        padding: 0.65rem 0.4rem;
        font-size: 0.8rem;
    }

    .timetable-grid .time-column {
        min-width: 90px;
    }

    .timetable-container .table-responsive {
        -webkit-overflow-scrolling: touch;
        overflow-x: auto;
        overscroll-behavior-x: contain;
    }

    .calendar-container {
        -webkit-overflow-scrolling: touch;
        overscroll-behavior-x: contain;
    }

    .list-event-card {
        padding: 0.75rem;
    }

    .list-event-card .title {
        font-size: 0.9rem;
    }

    .list-event-card .event-tooltip {
        min-width: 220px;
    }
}

/* Medium Devices (768px to 991px) */
@media (min-width: 768px) and (max-width: 991.98px) {
    .course-header {
        padding: 2rem 1.25rem;
    }

    .course-header h1 {
        font-size: 1.5rem;
    }

    .fc {
        font-size: 0.9rem;
    }

    .fc-event-card {
        padding: 0.75rem 0.875rem;
        background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%) !important;
        overflow: visible;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.09);
        min-height: fit-content;
    }

    .fc-event-card .event-title {
        overflow: visible;
        -webkit-line-clamp: 3;
        display: -webkit-box;
        -webkit-box-orient: vertical;
        font-size: 0.98rem;
        line-height: 1.45;
        word-break: break-word;
    }

    .fc-event-card .event-meta {
        flex-wrap: wrap;
        gap: 0.5rem 0.8rem;
    }
    
    .fc-event-card .meta-item {
        font-size: 0.82rem;
        padding: 0.25rem 0.45rem;
    }
    
    .fc-event-card .meta-item--time,
    .fc-event-card .meta-item--venue {
        display: inline-flex !important;
    }

    .timetable-grid th,
    .timetable-grid td {
        padding: 0.75rem;
        font-size: 0.85rem;
    }

    .timetable-grid .time-column {
        min-width: 100px;
    }

    .list-event-card {
        padding: 0.75rem;
    }
}

/* Desktop Devices (992px and up) - Keep Original Styling */
@media (min-width: 992px) {
    .course-header {
        padding: 2.75rem 1.5rem;
    }

    .course-header h1 {
        font-size: 1.85rem;
    }

    .control-panel {
        flex-direction: row;
        align-items: center;
    }

    .view-toggle-section {
        flex-direction: row;
    }

    #courseFilter {
        min-width: 200px;
    }

    .fc {
        font-size: 0.95rem;
    }

    .fc-event-card {
        padding: 1rem 1.1rem;
        background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%) !important;
        min-height: fit-content;
    }

    .fc-event-card .event-title {
        white-space: normal;
        font-size: 1.05rem;
        overflow: visible;
        word-break: break-word;
        -webkit-line-clamp: 3;
        line-height: 1.5;
    }

    .fc-event-card .event-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 0.65rem 1.1rem;
    }
    
    .fc-event-card .meta-item {
        font-size: 0.875rem;
        display: inline-flex !important;
    }

    .timetable-grid th,
    .timetable-grid td {
        padding: 0.75rem;
    }

    .timetable-grid .time-column {
        min-width: 120px;
    }

    .list-event-card {
        padding: 0.75rem 1rem;
    }
}

/* Print Styles */
@media print {
    .control-panel,
    #createEventButton,
    .btn,
    button {
        display: none !important;
    }

    .calendar-container {
        box-shadow: none;
    }

    .fc {
        font-size: 0.95rem;
    }
}
.control-panel:focus-within {
    outline: 2px solid #004384;
    outline-offset: 2px;
}

.btn:focus-visible,
.form-select:focus-visible {
    box-shadow: 0 0 0 0.2rem rgba(0, 67, 132, 0.25);
}

</style>

<!-- Debug: Page is loading -->
<script>console.log('Calendar view is rendering...', {
    courseMasterExists: {{ isset($courseMaster) ? 'true' : 'false' }},
    courseMasterCount: {{ isset($courseMaster) ? $courseMaster->count() : 0 }}
});</script>

<div class="container-fluid calendar-admin-page p-0 px-2 py-2">
    @if(!isset($courseMaster) || $courseMaster->isEmpty())
        <div class="alert alert-warning m-4">
            <h4><i class="bi bi-exclamation-triangle me-2"></i>No Courses Available</h4>
            <p>No active courses found. Please contact the administrator.</p>
        </div>
    @endif
    
    <!-- Page Header with ARIA landmark -->
    @if(hasRole('Admin'))
        <header aria-label="Page header">
            <x-breadcrum title="Academic TimeTable" />
        </header>
    @endif
        {{-- OT timetable header (Time Table card + course info cards + Download) --}}
        <style>
            .tt-title-card {
                background: #fff;
                border: 1px solid var(--border, #e5e7eb);
                border-radius: 0.75rem;
            }
            .tt-title-card h1 {
                font-size: 1.5rem;
                font-weight: 700;
                color: #1f2937;
            }
            .tt-info-card {
                background: #fff;
                border: 1px solid var(--border, #e5e7eb);
                border-left: 4px solid var(--primary-color, #004384);
                border-radius: 0.5rem;
                padding: 0.85rem 1.1rem;
                height: 100%;
                display: flex;
                flex-direction: column;
                gap: 0.25rem;
            }

            .tt-info-card .tt-info-label {
                font-size: 0.78rem;
                color: var(--text-muted, #6b7280);
                font-weight: 500;
            }
            .tt-info-card .tt-info-value {
                font-size: 0.98rem;
                font-weight: 700;
                color: #1f2937;
                line-height: 1.3;
            }
            #downloadTimetableBtn {
                border-color: var(--border, #e5e7eb);
                color: #374151;
                background: #fff;
            }
            #downloadTimetableBtn:hover {
                border-color: var(--primary-color, #004384);
                color: var(--primary-color, #004384);
            }
            /* Calendar toolbar: clean arrows + icon view toggles (mockup look) */
            #calendar .fc-toolbar-title { font-size: 1.25rem; font-weight: 700; color: #1f2937; }
            #calendar .fc-prev-button,
            #calendar .fc-next-button {
                background: #fff !important;
                color: #374151 !important;
                border: 1px solid var(--border, #e5e7eb) !important;
                border-radius: 0.5rem !important;
                box-shadow: none !important;
            }
            #calendar .fc-prev-button:hover,
            #calendar .fc-next-button:hover {
                background: #f3f4f6 !important;
                color: var(--primary-color, #004384) !important;
            }
            /* Segmented-control pill for the two view-toggle icons */
            #calendar .fc-button-group {
                background: #e9edf2 !important;
                border-radius: 11px !important;
                padding: 4px !important;
                gap: 4px !important;
            }
            #calendar .fc-view-icon-btn {
                background: transparent !important;
                color: #8a93a2 !important;
                border: 0 !important;
                border-radius: 8px !important;
                box-shadow: none !important;
                margin: 0 !important;
                padding: 0.3rem 0.7rem !important;
            }
            #calendar .fc-view-icon-btn .bi { font-size: 1.05rem; }
            #calendar .fc-view-icon-btn:focus,
            #calendar .fc-view-icon-btn:active { box-shadow: none !important; outline: none !important; }
            #calendar .fc-view-icon-btn:hover {
                color: var(--primary-color, #004384) !important;
                background: rgba(255, 255, 255, 0.55) !important;
            }
            #calendar .fc-view-icon-btn.fc-button-active {
                background: #fff !important;
                color: var(--primary-color, #004384) !important;
                box-shadow: 0 1px 3px rgba(0, 0, 0, 0.18) !important;
            }

            /* ===== Minimal, flat calendar (match mockup) ===== */
            #calendar .fc-col-header-cell {
                background: #eaf1fb !important;
                color: #5f6b7a !important;
                font-weight: 600;
                padding: 0.6rem 0.5rem;
                border-color: #e5e7eb !important;
            }
            #calendar .fc-col-header-cell-cushion,
            #calendar .fc-col-header-cell a {
                color: #5f6b7a !important;
                text-decoration: none;
            }
            #calendar .fc-theme-standard td,
            #calendar .fc-theme-standard th,
            #calendar .fc-scrollgrid,
            #calendar .fc-scrollgrid-section > * {
                border-color: #e5e7eb !important;
            }
            #calendar .fc-daygrid-day.fc-day-today {
                background-color: #eaf1fb !important;
            }
            #calendar .fc-daygrid-day-number {
                color: #374151;
                font-weight: 600;
                font-size: 0.85rem;
                padding: 0.4rem 0.55rem;
            }
            #calendar .fc-day-other .fc-daygrid-day-number { color: #c2c8d0; }

            /* Flat event cards: white, thin colored left bar, title + time only */
            #calendar .fc-event-card {
                background: #F4F9FF !important;
                border: 1px solid #e5e7eb !important;
                border-left: 4px solid #4e73df !important;
                border-radius: 6px !important;
                box-shadow: none !important;
                padding: 0.4rem 0.55rem !important;
                margin: 0.2rem 0.3rem !important;
                transition: none !important;
            }
            #calendar .fc-event-card::before,
            #calendar .fc-event-card::after { display: none !important; }
            #calendar .fc-event-card:hover {
                transform: none !important;
                box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08) !important;
                background: #fff !important;
                border-left-width: 4px !important;
            }
            #calendar .fc-event-card .event-title {
                font-size: 0.8rem !important;
                font-weight: 600 !important;
                color: #1f2937 !important;
                line-height: 1.25 !important;
                margin-bottom: 0.15rem !important;
                -webkit-line-clamp: 1 !important;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            #calendar .fc-event-card .event-meta {
                border-top: none !important;
                margin-top: 0 !important;
                padding-top: 0 !important;
                gap: 0.25rem !important;
            }
            #calendar .fc-event-card .meta-item {
                font-size: 0.72rem !important;
                color: #6b7280 !important;
                background: transparent !important;
                padding: 0 !important;
                display: none !important;
            }
            #calendar .fc-event-card .meta-item--time {
                display: inline-flex !important;
            }
            #calendar .fc-event-card .event-badge { display: none !important; }

            /* Plain "+N More" text link (no blue pill) */
            #calendar .fc-daygrid-day-more-link,
            #calendar .fc-more-link {
                font-size: 0.78rem !important;
                font-weight: 600 !important;
                color: #4e73df !important;
                background: transparent !important;
                background-color: transparent !important;
                background-image: none !important;
                padding: 0.15rem 0.4rem !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                display: inline-block !important;
            }
            #calendar .fc-daygrid-day-more-link:hover,
            #calendar .fc-more-link:hover {
                background: transparent !important;
                text-decoration: underline !important;
                transform: none !important;
                color: #2d4aa7 !important;
                box-shadow: none !important;
            }

            /* ===== Hover details card (mockup) ===== */
            .ot-hover-card {
                position: absolute;
                z-index: 11000;
                width: 360px;
                max-width: 92vw;
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 16px;
                box-shadow: 0 16px 48px rgba(0, 0, 0, 0.18), 0 4px 12px rgba(0, 0, 0, 0.10);
                padding: 18px 20px;
                font-size: 0.9rem;
                color: #1f2937;
            }
            .ot-hover-loading { color: #6b7280; font-size: 0.85rem; }
            .ot-hover-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
            .ot-hover-titles { min-width: 0; }
            .ot-hover-title { font-size: 1.15rem; font-weight: 700; color: #1f2937; line-height: 1.3; }
            .ot-hover-datetime { font-size: 0.85rem; color: #374151; margin-top: 2px; }
            .ot-hover-actions { display: flex; gap: 8px; flex-shrink: 0; }
            .ot-hover-btn {
                width: 34px; height: 34px; border-radius: 9px; border: 1px solid #e5e7eb;
                background: #f8fafc; display: inline-flex; align-items: center; justify-content: center;
                color: #475569; cursor: pointer; transition: all 0.15s ease; font-size: 0.95rem;
            }
            .ot-hover-btn:hover { background: #eef5ff; color: #004384; border-color: #004384; }
            .ot-hover-del:hover { background: #fef2f2; color: #dc2626; border-color: #dc2626; }
            .ot-hover-divider { border: 0; border-top: 1px solid #e5e7eb; margin: 12px 0; }
            .ot-hover-topic { font-size: 1rem; font-weight: 700; color: #1f2937; margin-bottom: 12px; line-height: 1.4; }
            .ot-hover-box {
                background: #eef4fb; border-radius: 12px; padding: 12px 14px; margin-bottom: 12px;
                display: flex; align-items: center; justify-content: space-between; gap: 10px;
            }
            .ot-hover-box > div { line-height: 1.7; }
            .ot-hover-box:last-child { margin-bottom: 0; }
            .ot-hover-box .lbl { font-weight: 600; color: #374151; }
            .ot-hover-venue i { color: #004384; font-size: 1.25rem; flex-shrink: 0; }
            .ot-hover-tail {
                position: absolute; top: var(--tail-top, 40px); width: 0; height: 0;
                border-top: 11px solid transparent; border-bottom: 11px solid transparent;
            }
            .ot-hover-card.tail-right .ot-hover-tail {
                right: -12px; border-left: 12px solid #fff;
                filter: drop-shadow(2px 0 1px rgba(0, 0, 0, 0.06));
            }
            .ot-hover-card.tail-left .ot-hover-tail {
                left: -12px; border-right: 12px solid #fff;
                filter: drop-shadow(-2px 0 1px rgba(0, 0, 0, 0.06));
            }

            @media print {
                .tt-title-card, .tt-info-card { box-shadow: none !important; }
                #downloadTimetableBtn, #gcalShareBtn, .ot-hover-card { display: none !important; }
            }
        </style>

        @php($otCourse = $courseMaster->first())

        <div class="tt-title-card shadow-sm p-3 p-md-4 mb-3">
            <h1 class="mb-0">Time Table</h1>
        </div>

        <div class="mb-3">
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <div class="tt-info-card">
                        <span class="tt-info-label">Course Name</span>
                        <span class="tt-info-value">{{ $otCourse->course_name ?? '—' }}</span>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="tt-info-card">
                        <span class="tt-info-label">Course Short Name/ Course Code</span>
                        <span class="tt-info-value">{{ $otCourse->couse_short_name ?? '—' }}</span>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="tt-info-card">
                        <span class="tt-info-label">Year</span>
                        <span class="tt-info-value">{{ $otCourse->course_year ?? date('Y') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
            @include('admin.calendar.partials.gcal-share', ['gcalMode' => 'student'])
            <button type="button" id="downloadTimetableBtn"
                class="btn d-inline-flex align-items-center gap-2 rounded-2 px-3 py-2">
                <i class="bi bi-download" aria-hidden="true"></i>
                <span class="fw-medium">Download</span>
            </button>
        </div>
        <script>
            document.getElementById('downloadTimetableBtn')?.addEventListener('click', function () {
                const base = "{{ route('calendar.ot.download') }}";
                const params = new URLSearchParams();

                // Export exactly what is currently visible in the calendar.
                const cm = window.calendarManager;
                const cal = cm && cm.calendar;
                if (cal && cal.view) {
                    const fmt = (d) => {
                        const x = new Date(d);
                        return x.getFullYear() + '-' +
                            String(x.getMonth() + 1).padStart(2, '0') + '-' +
                            String(x.getDate()).padStart(2, '0');
                    };
                    params.append('start', fmt(cal.view.activeStart));
                    // activeEnd is exclusive in FullCalendar; step back one day.
                    const end = new Date(cal.view.activeEnd);
                    end.setDate(end.getDate() - 1);
                    params.append('end', fmt(end));
                }
                if (cm && cm.selectedCourseId) {
                    params.append('course_id', cm.selectedCourseId);
                }

                const qs = params.toString();
                window.location.href = qs ? (base + '?' + qs) : base;
            });
        </script>

    <!-- Main Content Area -->
    <main id="main-content" role="main">
        <!-- Action Controls with proper semantics -->
         @if(hasRole('Training') || hasRole('Admin') ||  hasRole('Training-MCTP') || hasRole('IST'))
        <section
    class="control-panel bg-white p-3 p-md-4 rounded-3 shadow-sm border mb-3"
    role="region"
    aria-labelledby="controlPanelHeading"
    style="border-left: 4px solid #004384;"
>
    <h2 id="controlPanelHeading" class="visually-hidden">
        Calendar Control Panel
    </h2>

    <div class="d-flex flex-column flex-xl-row justify-content-between align-items-stretch align-items-xl-center gap-3 gap-xl-4">

        <!-- Filters & View Controls -->
        <fieldset class="d-flex flex-column flex-md-row align-items-stretch align-items-md-end gap-3 mb-0">
            <legend class="visually-hidden">View and Filter Controls</legend>

            <!-- Density Toggle -->
            <div class="btn-group shadow-sm" role="group" aria-label="Toggle calendar density">
                <button
                    type="button"
                    class="btn btn-outline-secondary d-inline-flex align-items-center gap-2 px-3 py-2 rounded-2"
                    id="toggleDensityBtn"
                    aria-pressed="false"
                    aria-expanded="false"
                >
                    <i class="bi bi-arrows-collapse" aria-hidden="true"></i>
                    <span class="fw-medium">Compact View</span>
                </button>
            </div>

            <!-- Course Filter -->
            <div class="calendar-choices-bootstrap d-flex flex-column gap-1 min-w-0" style="min-width: 260px;">
                <label for="courseFilter" class="form-label mb-0 fw-semibold text-secondary small">Filter by Course</label>
                <select
                    class="form-select js-calendar-course-choice"
                    id="courseFilter"
                    aria-describedby="courseFilterHelp"
                >
                    <option value="">All Courses</option>
                    @foreach($courseMaster as $course)
                        <option value="{{ $course->pk }}"
                            {{ $courseMaster->first() && $course->pk == $courseMaster->first()->pk ? 'selected' : '' }}>
                            {{ $course->course_name }} ({{ $course->couse_short_name }})
                        </option>
                    @endforeach
                </select>
            </div>
        </fieldset>

        <!-- Primary Actions -->
        @if(hasRole('Training') || hasRole('Admin') || hasRole('Training-MCTP') || hasRole('IST'))
        <div class="d-flex align-items-center justify-content-start justify-content-xl-end gap-2">
            <button
                type="button"
                class="btn btn-primary px-4 py-2 d-inline-flex align-items-center gap-2 shadow-sm rounded-2"
                id="createEventButton"
                data-bs-toggle="modal"
                data-bs-target="#eventModal"
            >
                <i class="bi bi-plus-circle" aria-hidden="true"></i>
                <span>Add New Event</span>
            </button>
        </div>
        @endif

    </div>
</section>

        @endif

        <!-- Calendar Container -->
        <section class="calendar-container" aria-label="Academic calendar">
            <div class="card">
                <div class="card-body p-3 p-md-4 position-relative">
                    
                    <!-- Loading overlay -->
                    <div id="calendarLoadingOverlay" class="position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center bg-white" style="min-height: 400px; z-index: 100;">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
                                <span class="visually-hidden">Loading calendar...</span>
                            </div>
                            <p class="mt-3 text-muted">Loading calendar...</p>
                        </div>
                    </div>
                    
                    <script>
                        // IMMEDIATE fallback - hide loader after 3 seconds
                        (function() {
                            console.log('Inline script: Setting up emergency timeout');
                            setTimeout(function() {
                                var overlay = document.getElementById('calendarLoadingOverlay');
                                if (overlay) {
                                    console.log('EMERGENCY TIMEOUT: Hiding loader');
                                    overlay.style.display = 'none';
                                } else {
                                    console.error('Overlay element not found in timeout');
                                }
                            }, 3000);
                        })();
                    </script>

                    <!-- FullCalendar placeholder (you may initialize FullCalendar separately) -->
                    <div id="calendar" class="fc mb-4" role="application" aria-label="Interactive calendar"></div>

                    <!-- List View -->
                    <div id="eventListView" class="mt-4 d-none" role="region" aria-label="Weekly timetable">
                        <div class="timetable-wrapper">
                            <!-- Timetable Header -->
                            <div class="timetable-header bg-gradient shadow-sm border rounded-4 p-4 mb-4">
                                <div class="row align-items-center g-4">
                                    <div class="col-md-2 text-center text-md-start">
                                        <div class="logo-wrapper p-2 bg-white rounded-3 shadow-sm d-inline-block">
                                            <img src="{{ asset('images/lbsnaa_logo.jpg') }}" alt="LBSNAA Logo"
                                                class="img-fluid" width="70" height="70">
                                        </div>
                                    </div>

                                    <div class="col-md-6 text-center">
                                        <h1 class="h3 mb-2 fw-bold text-primary">Weekly Timetable</h1>
                                        <p class="text-muted mb-0 fw-medium" id="weekRangeText" aria-live="polite">
                                            <i class="bi bi-calendar-week me-2" aria-hidden="true"></i>—
                                        </p>
                                    </div>

                                    <div class="col-md-4 text-center text-md-end">
                                        <div class="week-controls bg-white rounded-3 p-3 shadow-sm d-inline-block">
                                            <div class="btn-group mb-2" role="group" aria-label="Week navigation">
                                                <button type="button" class="btn btn-outline-primary" id="prevWeekBtn"
                                                    aria-label="Previous week">
                                                    <i class="bi bi-chevron-left"></i>
                                                </button>
                                                <button type="button" class="btn btn-primary px-4" id="currentWeekBtn"
                                                    aria-label="Current week">
                                                    <i class="bi bi-calendar-check me-2"></i>Today
                                                </button>
                                                <button type="button" class="btn btn-outline-primary" id="nextWeekBtn"
                                                    aria-label="Next week">
                                                    <i class="bi bi-chevron-right"></i>
                                                </button>
                                            </div>

                                            <div class="week-badge">
                                                <span class="badge bg-primary-subtle text-primary fs-6 px-3 py-2">
                                                    Week <span id="currentWeekNumber" class="fw-bold">—</span>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Week Cards (Accessible, GIGW-friendly) -->
                            <div id="weekCards" class="week-cards mb-4" role="region" aria-labelledby="weekCardsTitle">
                                <h2 id="weekCardsTitle" class="h5 fw-bold text-primary mb-3">Week at a glance</h2>
                                <div class="row g-3" role="list" aria-label="Days of the week">
                                    <!-- JS will render day cards here -->
                                </div>
                            </div>

                            <!-- Timetable table -->
                            <div class="timetable-container border rounded-3 overflow-hidden">
                                <div class="table-responsive" role="region" aria-label="Weekly timetable">
                                    <table class="table table-bordered timetable-grid" id="timetableTable"
                                        aria-describedby="timetableDescription">
                                        <caption class="visually-hidden" id="timetableDescription">
                                            Weekly academic timetable showing events
                                        </caption>
                                        <thead id="timetableHead">
                                            <tr>
                                                <th scope="col" class="time-column">Time</th>
                                                <th scope="col">Monday</th>
                                                <th scope="col">Tuesday</th>
                                                <th scope="col">Wednesday</th>
                                                <th scope="col">Thursday</th>
                                                <th scope="col">Friday</th>
                                            </tr>
                                        </thead>

                                        <tbody id="timetableBody">
                                            <!-- JS will populate body -->
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                        </div>
                    </div>

                </div>
            </div>
        </section>
    </main>
</div>

@include('admin.calendar.partials.add_edit_events')
@include('admin.calendar.partials.confirmation')

  <script src="{{asset('admin_assets/libs/fullcalendar/index.global.min.js')}}"></script>
  <script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>
<!-- Modern JavaScript with improved accessibility -->
<script>
console.log('FullCalendar loaded:', typeof FullCalendar !== 'undefined');

// Configuration object
const CalendarConfig = {
    api: {
        events: "{{ route('calendar.ot.event.calendar-details') }}",
        eventDetails: "{{ route('calendar.ot.event.Singlecalendar-details') }}",
        store: "{{ route('calendar.event.store') }}",
        update: '/calendar/event-update/',
        delete: '/calendar/event-delete/',
        groupTypes: "{{ route('calendar.get.group.types') }}",
        subjectNames: "{{ route('calendar.get.subject.name') }}"
    },
    colors: [
        '#4e73df', '#1cc88a', '#36b9cc', '#f6c23e',
        '#e74a3b', '#858796', '#5a5c69', '#fd7e14',
        '#20c997', '#6f42c1'
    ],
    // Consistent colors per event type (fallbacks to colors list)
    eventTypeColors: {
        lecture: '#4e73df',
        exam: '#e74a3b',
        meeting: '#1cc88a',
        workshop: '#f6c23e',
        seminar: '#6f42c1',
        training: '#20c997'
    },
    minDate: new Date().toISOString().split('T')[0],
    // Expand visible timetable window to cover typical sessions
    minTime: '08:00',
    maxTime: '20:00'
};

function initCourseFilterChoices() {
    const select = document.getElementById('courseFilter');
    if (!select || typeof window.Choices === 'undefined') return;
    if (select.dataset.choicesInitialized === 'true') return;

    const courseChoicesOptions = {
        shouldSort: false,
        searchEnabled: true,
        searchPlaceholderValue: 'Search courses...',
        searchResultLimit: 50,
        searchFloor: 1,
        itemSelectText: '',
        allowHTML: false,
        classNames: {
            containerInner: ['choices__inner', 'form-select', 'shadow-sm'],
            input: ['choices__input', 'form-control', 'form-control-sm', 'border-0', 'shadow-none', 'my-1'],
            inputCloned: ['choices__input--cloned'],
            listDropdown: ['choices__list--dropdown', 'dropdown-menu', 'mt-1', 'p-0', 'shadow-sm', 'w-100'],
            item: ['choices__item', 'dropdown-item', 'rounded-0'],
            itemSelectable: ['choices__item--selectable'],
            itemDisabled: ['choices__item--disabled', 'disabled'],
            itemChoice: ['choices__item--choice'],
            placeholder: ['choices__placeholder', 'text-muted', 'opacity-75'],
            highlightedState: ['is-highlighted', 'active'],
            notice: ['choices__notice', 'dropdown-item-text', 'text-muted', 'small', 'py-2']
        }
    };

    select._courseChoices = new Choices(select, courseChoicesOptions);
    select.dataset.choicesInitialized = 'true';
}

/**
 * Close "Filter by Course" Choices and keep it hidden while #eventModal is open.
 * (High z-index + stacking could leave the list painted on top of the modal even if API close fails.)
 */
function closeCourseFilterDropdown() {
    const select = document.getElementById('courseFilter');
    const inst = select && select._courseChoices;
    if (inst) {
        try {
            if (typeof inst.hideDropdown === 'function') {
                inst.hideDropdown();
            }
        } catch (e) { /* ignore */ }
    }
    const wrap = document.querySelector('.calendar-choices-bootstrap .choices');
    if (wrap) {
        wrap.classList.remove('is-open', 'is-flipped');
        wrap.querySelectorAll('.choices__list--dropdown, .choices__list[aria-expanded]').forEach((el) => {
            try {
                el.setAttribute('aria-hidden', 'true');
            } catch (e2) { /* ignore */ }
        });
    }
    try {
        const filterRoot = document.querySelector('.calendar-choices-bootstrap');
        if (filterRoot && document.activeElement && filterRoot.contains(document.activeElement)) {
            document.activeElement.blur();
        }
    } catch (e3) { /* ignore */ }
    document.body.classList.add('calendar-suppress-course-filter-dropdown');
}

function releaseCourseFilterDropdownSuppression() {
    document.body.classList.remove('calendar-suppress-course-filter-dropdown');
    const wrap = document.querySelector('.calendar-choices-bootstrap .choices');
    if (wrap) {
        wrap.querySelectorAll('.choices__list--dropdown, .choices__list[aria-expanded]').forEach((el) => {
            try {
                el.removeAttribute('aria-hidden');
            } catch (e) { /* ignore */ }
        });
    }
    const select = document.getElementById('courseFilter');
    const inst = select && select._courseChoices;
    if (inst && typeof inst.hideDropdown === 'function') {
        try {
            inst.hideDropdown();
        } catch (e2) { /* ignore */ }
    }
}

// Calendar Manager Class
class CalendarManager {
    constructor() {
        this.calendar = null;
        this.currentEventId = null;
        this.selectedGroupNames = 'ALL';
        this.listViewWeekOffset = 0; // Track week offset for list view
        this.selectedCourseId = null;
        this.courses = @json($courseMaster);
        this.init();
    }

    init() {
        try {
            console.log('Initializing calendar manager...');
            this.initFullCalendar();
            
            try { this.bindEvents(); } catch (e) { console.error('bindEvents error:', e); }
            try { this.setupAccessibility(); } catch (e) { console.error('setupAccessibility error:', e); }
            try { this.validateDates(); } catch (e) { console.error('validateDates error:', e); }
            try { this.updateCurrentWeek(); } catch (e) { console.error('updateCurrentWeek error:', e); }
            try { this.observeMoreLinksChanges(); } catch (e) { console.error('observeMoreLinksChanges error:', e); }
            try { this.initDensity(); } catch (e) { console.error('initDensity error:', e); }
            
            console.log('Calendar manager initialized successfully');
        } catch (error) {
            console.error('Error in init():', error);
            // Hide loader on error
            const loadingOverlay = document.getElementById('calendarLoadingOverlay');
            if (loadingOverlay) {
                loadingOverlay.innerHTML = `
                    <div class="text-center">
                        <div class="text-danger mb-3">
                            <i class="bi bi-exclamation-triangle-fill" style="font-size: 3rem;"></i>
                        </div>
                        <h5 class="text-danger">Calendar Initialization Error</h5>
                        <p class="text-muted">${error.message}</p>
                        <button class="btn btn-primary mt-3" onclick="location.reload()">
                            <i class="bi bi-arrow-clockwise me-2"></i>Reload Page
                        </button>
                    </div>
                `;
            }
        }
    }

    initFullCalendar() {
        console.log('Starting initFullCalendar...');
        const calendarEl = document.getElementById('calendar');
        const loadingOverlay = document.getElementById('calendarLoadingOverlay');
        
        if (!calendarEl) {
            throw new Error('Calendar element not found');
        }
        
        console.log('Calendar element found:', calendarEl);
        
        // Get initial course ID from filter dropdown
        const courseFilter = document.getElementById('courseFilter');
        this.selectedCourseId = courseFilter && courseFilter.value ? courseFilter.value : null;
        
        console.log('Selected course ID:', this.selectedCourseId);
        
        // Update course header with initial selection
        // this.updateCourseHeader();

        this.calendar = new FullCalendar.Calendar(calendarEl, {
            initialView: 'dayGridMonth',
            hiddenDays: [0, 6], // Initially hide Sunday (0) and Saturday (6)
            headerToolbar: {
                left: 'prev,next',
                center: 'title',
                right: 'timeGridWeek,dayGridMonth'
            },
            buttonText: {
                today: 'Today',
                month: 'Month',
                week: 'Week',
                day: 'Day'
            },
            allDaySlot: true,
            slotMinTime: CalendarConfig.minTime,
            slotMaxTime: CalendarConfig.maxTime,
            slotDuration: '00:30:00',
            snapDuration: '00:30:00',
            slotLabelInterval: '00:30:00',
            height: 'auto',
            contentHeight: 'auto',
            editable: true,
            selectable: true,
            dayMaxEvents: false,
            moreLinkClick: 'popover',
            eventOrder: 'start,title',
            displayEventTime: true,
            eventTimeFormat: {
                hour: '2-digit',
                minute: '2-digit',
                hour12: false
            },
            views: {
                dayGridMonth: {
                    dayMaxEvents: 2, // Show max 2 events, then +x more
                    displayEventEnd: true
                },
                timeGridWeek: {
                    dayMaxEvents: false,
                    eventMaxStack: 8
                },
                timeGridDay: {
                    dayMaxEvents: false,
                    eventMaxStack: 8
                }
            },
            events: (info, successCallback, failureCallback) => {
                this.fetchEvents(info, successCallback, failureCallback);
            },
            loading: (isLoading) => {
                console.log('Calendar loading state:', isLoading);
                const loadingOverlay = document.getElementById('calendarLoadingOverlay');
                
                if (!isLoading) {
                    // Events have finished loading
                    console.log('Events loaded, hiding overlay');
                    
                    try {
                        this.updateWeekendVisibility();
                    } catch (error) {
                        console.error('Error updating weekend visibility:', error);
                    }
                    
                    // Hide loading overlay
                    if (loadingOverlay) {
                        loadingOverlay.style.display = 'none';
                    }
                } else {
                    console.log('Loading events...');
                }
            },
            eventContent: this.renderEventContent.bind(this),
            eventClick: this.handleEventClick.bind(this),
            eventMouseEnter: this.handleEventMouseEnter.bind(this),
            eventMouseLeave: this.handleEventMouseLeave.bind(this),
            // Re-apply icon toggles whenever the view/date range changes
            // (FullCalendar rebuilds the toolbar buttons and resets them to text).
            datesSet: () => this.iconifyViewButtons(),
            select: this.handleDateSelect.bind(this),
            eventDidMount: this.setEventAccessibility.bind(this),
            dayCellDidMount: this.setDayCellAccessibility.bind(this)
        });

        this.calendar.render();
        console.log('Calendar rendered');

        this.styleMoreLinks();
        this.applyDenseMode();
        this.iconifyViewButtons();
        
        // Fallback: Hide loading overlay after calendar renders (in case loading callback doesn't fire)
        setTimeout(() => {
            const loadingOverlay = document.getElementById('calendarLoadingOverlay');
            if (loadingOverlay) {
                console.log('Timeout fallback: hiding loading overlay');
                loadingOverlay.style.display = 'none';
            }
        }, 2000); // Give calendar 2 seconds to load
    }

    fetchEvents(info, successCallback, failureCallback) {
        // Build URL with course filter
        let url = CalendarConfig.api.events;
        const params = new URLSearchParams();
        
        // LOCAL date strings (toYmd), never toISOString(). At a positive UTC offset - IST
        // is +05:30 - toISOString() rolls local midnight back to the PREVIOUS day, so the
        // feed was requested a day early. That was inert while hiddenDays was fixed at
        // [0,6], but the weekend columns are now decided from this feed
        // (revealWeekendsForData below), so a session on the day BEFORE the view opened a
        // weekend column INSIDE it - e.g. the week of Mon 2026-06-29, which has no weekend
        // session, reached back into the Sunday 2026-06-28 class and showed Sat+Sun.
        // F-021: info.start/info.end arrive ALREADY TRIMMED by hiddenDays, and this feed is
        // what decides hiddenDays (revealWeekendsForData below) - a closed loop. feedRange()
        // undoes the trim. It returns null only when there is no usable range at all, and
        // the range we were given is then used unchanged.
        const feedRange = this.feedRange(info);

        if (info.start) {
            params.append('start', this.toYmd(feedRange ? feedRange.start : info.start));
        }
        if (info.end) {
            // info.end is EXCLUSIVE in FullCalendar, so step back to the last day the user
            // can actually see. toISOString() did this by accident at a positive offset and
            // not at all at a negative one, where it asked for a day beyond the view;
            // doing it explicitly is correct at both. Same shape as openTimetablePdf().
            // feedRange.end has already had that conversion applied.
            const lastVisibleDay = new Date(info.end);
            lastVisibleDay.setDate(lastVisibleDay.getDate() - 1);
            params.append('end', this.toYmd(feedRange ? feedRange.end : lastVisibleDay));
        }
        if (this.selectedCourseId) {
            params.append('course_id', this.selectedCourseId);
        }
        
        if (params.toString()) {
            url += '?' + params.toString();
        }

        console.log('Fetching events from:', url);

        fetch(url, {
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('Events loaded:', data.length);
            // Filter out holidays and restricted holidays
            const filteredData = data.filter(event => {
                const type = (event.type || event.event_type || event.session_type || '').toString().toLowerCase();
                return type !== 'holiday' && type !== 'restricted holiday' && type !== 'restricted' && !type.includes('holiday');
            });
            console.log('Events after filtering:', filteredData.length);
            successCallback(filteredData);
            // Reveal Saturday/Sunday columns deterministically from the fetched
            // data (more reliable than reading getEvents() on the loading event).
            this.revealWeekendsForData(filteredData);
        })
        .catch(error => {
            console.error('Error fetching events:', error);
            this.showNotification('Failed to load calendar events. Please refresh the page.', 'danger');
            failureCallback(error);
        });
    }

    /**
     * The weekend rule for this calendar - ONE definition, used by all three call sites
     * below. It previously existed as three separate inline copies, which is how one of
     * them kept a UTC date parse after the other two were corrected: a fix applied to the
     * copies you happen to be looking at is not applied to the rule.
     *
     *   - an event on Sunday        -> show Saturday AND Sunday (never a gap after Friday)
     *   - an event on Saturday only -> show Saturday, keep Sunday hidden
     *   - nothing on either         -> Mon-Fri only
     */
    resolveWeekendDisplay(hasSat, hasSun) {
        return { showSat: hasSat || hasSun, showSun: hasSun };
    }

    /**
     * { showSat, showSun } for a list of rows. Accepts BOTH shapes this file deals in:
     * raw feed objects, whose `start` is a string, and FullCalendar events, whose `start`
     * is a Date - eventWeekday() resolves each to the same local weekday.
     */
    weekendDisplayForEvents(events) {
        const rows = (events || []).filter(e => e && e.start);
        return this.resolveWeekendDisplay(
            rows.some(e => this.eventWeekday(e) === 6), // 6 = Saturday
            rows.some(e => this.eventWeekday(e) === 0)  // 0 = Sunday
        );
    }

    /** FullCalendar's `hiddenDays` for a resolved display. */
    hiddenDaysFor(display) {
        const hidden = [];
        if (!display.showSat) hidden.push(6);
        if (!display.showSun) hidden.push(0);
        return hidden;
    }

    // Reveal weekend columns based on a concrete event dataset (raw feed objects
    // with a `start` field). Saturday/Sunday show only when an event falls on them.
    revealWeekendsForData(data) {
        if (!this.calendar) return;
        try {
            const hidden = this.hiddenDaysFor(this.weekendDisplayForEvents(data));
            const cur = this.calendar.getOption('hiddenDays') || [];
            if (JSON.stringify([...hidden].sort()) !== JSON.stringify([...cur].sort())) {
                this.calendar.setOption('hiddenDays', hidden);
            }
        } catch (e) { /* noop */ }
    }

    updateWeekendVisibility() {
        // Get all events currently in the calendar. Their `start` is a Date rather than a
        // feed string, which weekendDisplayForEvents() handles - so this call site now uses
        // the same rule as the other two instead of its own copy.
        const newHiddenDays = this.hiddenDaysFor(
            this.weekendDisplayForEvents(this.calendar.getEvents())
        );
        const currentHiddenDays = this.calendar.getOption('hiddenDays') || [];

        // Only update if changed to prevent unnecessary re-renders. Sort COPIES: Array.sort
        // mutates, and the un-copied version sorted the array it was about to hand to
        // setOption.
        if (JSON.stringify([...newHiddenDays].sort()) !== JSON.stringify([...currentHiddenDays].sort())) {
            this.calendar.setOption('hiddenDays', newHiddenDays);
        }
    }

    updateCourseHeader() {
        const headerTitle = document.querySelector('.course-header h1');
        const headerBadge = document.querySelector('.course-header .badge');
        const headerYear = document.querySelector('.course-header p');
        
        if (!this.selectedCourseId) {
            // If "All Courses" selected, show default message
            if (headerTitle) {
                headerTitle.textContent = 'All Courses';
            }
            if (headerBadge) {
                headerBadge.textContent = 'All';
            }
            if (headerYear) {
                headerYear.innerHTML = `
                    <span class="badge">All</span>
                    | <strong>Year:</strong> ${new Date().getFullYear()}
                `;
            }
            return;
        }

        const selectedCourse = this.courses.find(c => c.pk == this.selectedCourseId);
        if (selectedCourse) {
            if (headerTitle) {
                headerTitle.textContent = selectedCourse.course_name || 'Course Name';
            }
            if (headerBadge) {
                headerBadge.textContent = selectedCourse.couse_short_name || 'Course Code';
            }
            if (headerYear) {
                headerYear.innerHTML = `
                    <span class="badge">${selectedCourse.couse_short_name || 'Course Code'}</span>
                    | <strong>Year:</strong> ${selectedCourse.course_year || new Date().getFullYear()}
                `;
            }
        }
    }

    iconifyViewButtons() {
        // Turn the FullCalendar Month/Week toolbar buttons into icon toggles.
        const map = [
            { sel: '.fc-timeGridWeek-button', icon: 'bi-list-ul', label: 'List / week view' },
            { sel: '.fc-dayGridMonth-button', icon: 'bi-grid-fill', label: 'Month view' },
        ];
        map.forEach(({ sel, icon, label }) => {
            const btn = document.querySelector(sel);
            if (!btn) return;
            // Idempotent: re-apply on every call (FC resets buttons to text on view change).
            const desired = '<i class="bi ' + icon + '" aria-hidden="true"></i>';
            if (btn.innerHTML !== desired) btn.innerHTML = desired;
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label);
            btn.classList.add('fc-view-icon-btn');
        });
    }

    styleMoreLinks() {
        // OT view keeps "+ more" as a plain text link (styled via CSS); skip the
        // inline blue-pill styling so the minimal mockup look is preserved.
        return;
        // Style all "+ more" links including timeGrid views
        const moreLinks = document.querySelectorAll(
            '.fc-daygrid-day-more-link, .fc-more-link, .fc-timegrid-more-link, .fc-daygrid-day-frame a[data-date], .fc-timegrid a[aria-label*="more"]');
        moreLinks.forEach(link => {
            if (link.textContent.includes('+') || link.textContent.toLowerCase().includes('more')) {
                // Check if it's a timeGrid link (smaller styling)
                const isTimeGrid = link.closest('.fc-timegrid') !== null;
                
                link.style.fontSize = isTimeGrid ? '1rem' : '1.25rem';
                link.style.fontWeight = '700';
                link.style.color = '#ffffff';
                link.style.backgroundColor = '#004384';
                link.style.padding = isTimeGrid ? '0.4rem 0.6rem' : '0.5rem 0.75rem';
                link.style.borderRadius = '0.375rem';
                link.style.display = 'inline-block';
                link.style.textDecoration = 'none';
                link.style.background = 'linear-gradient(135deg, #004384, #0066cc)';
                link.style.transition = 'all 0.2s ease';
                link.style.boxShadow = '0 2px 4px rgba(0, 67, 132, 0.2)';

                link.addEventListener('mouseenter', () => {
                    link.style.background = 'linear-gradient(135deg, #003366, #004384)';
                    link.style.transform = isTimeGrid ? 'scale(1.05)' : 'scale(1.08)';
                    link.style.boxShadow = '0 4px 12px rgba(0, 67, 132, 0.4)';
                });

                link.addEventListener('mouseleave', () => {
                    link.style.background = 'linear-gradient(135deg, #004384, #0066cc)';
                    link.style.transform = 'scale(1)';
                    link.style.boxShadow = '0 2px 4px rgba(0, 67, 132, 0.2)';
                });
            }
        });
    }

    observeMoreLinksChanges() {
        const calendarEl = document.getElementById('calendar');
        const observer = new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                if (mutation.addedNodes.length) {
                    // Check if any added node contains "+ more" links
                    mutation.addedNodes.forEach((node) => {
                        if (node.nodeType === 1) { // Element node
                            if (node.textContent && node.textContent.includes('+')) {
                                this.styleMoreLinks();
                            }
                            // Re-evaluate dense mode when DOM changes
                            this.applyDenseMode();
                        }
                    });
                }
            });
        });

        observer.observe(calendarEl, {
            childList: true,
            subtree: true,
            characterData: false
        });
    }

    applyDenseMode() {
        // Only apply dense mode when compact mode is active
        if (!document.body.classList.contains('compact-mode')) return;
        // Add/remove dense-day class based on number of events in day cells
        const dayCells = document.querySelectorAll('.fc-daygrid-day');
        dayCells.forEach(cell => {
            const eventEls = cell.querySelectorAll('.fc-daygrid-day-frame .fc-event');
            if (eventEls.length >= 5) {
                cell.classList.add('dense-day');
            } else {
                cell.classList.remove('dense-day');
            }
        });
    }

    renderEventContent(arg) {
        // Normalize type and derive color
        const type = (arg.event.extendedProps.type || arg.event.extendedProps.event_type || arg.event.extendedProps
            .session_type || '').toString();
        const typeAttr = type.toLowerCase();
        const fallbackIdx = arg.event.id ?
            parseInt(arg.event.id) % CalendarConfig.colors.length :
            arg.event._index % CalendarConfig.colors.length;
        const cardColor = CalendarConfig.eventTypeColors[typeAttr] || CalendarConfig.colors[fallbackIdx];

        const topic = arg.event.title || '';
        const venue = arg.event.extendedProps.vanue || '';
        const faculty = arg.event.extendedProps.faculty_name || '';
        const idStr = (arg.event.id || arg.event._def?.publicId || Math.random().toString(36).slice(2));
        const titleId = `fc-evt-${idStr}-title`;
        const descId = `fc-evt-${idStr}-desc`;

        return {
            html: `
                <div class="fc-event-card" 
                     style="border-left-color: ${cardColor};"
                     tabindex="0"
                     role="button"
                     aria-labelledby="${titleId}"
                     aria-describedby="${descId}"
                     ${type ? `data-event-type="${typeAttr}"` : ''}>
                    <div class="d-flex align-items-start justify-content-between gap-2" style="margin-bottom: 0.65rem;">
                        <div class="event-title flex-grow-1" id="${titleId}" style="color: ${cardColor}; flex: 1; min-width: 0;">
                            ${topic}
                        </div>
                        ${type ? `<span class="event-badge flex-shrink-0" style="margin-left: 0.5rem;">${type}</span>` : ''}
                    </div>
                    <div class="event-meta" style="width: 100%;">
                        ${arg.timeText ? `<span class=\"meta-item meta-item--time\"><i class=\"bi bi-clock-fill\" aria-hidden=\"true\"></i><span>${arg.timeText}</span></span>` : ''}
                        ${venue ? `<span class=\"meta-item meta-item--venue\"><i class=\"bi bi-geo-alt-fill\" aria-hidden=\"true\"></i><span>${venue}</span></span>` : ''}
                        ${faculty ? `<span class=\"meta-item meta-item--faculty\"><i class=\"bi bi-person-fill\" aria-hidden=\"true\"></i><span>${faculty}</span></span>` : ''}
                    </div>
                    <span class="visually-hidden" id="${descId}">${type ? `${type} ` : ''}${arg.timeText ? `${arg.timeText} ` : ''}${venue ? `at ${venue} ` : ''}${faculty ? `with ${faculty}` : ''}</span>
                </div>
            `
        };
    }

    setEventAccessibility(arg) {
        arg.el.setAttribute('role', 'button');
        arg.el.setAttribute('tabindex', '0');
        arg.el.setAttribute('aria-label', `${arg.event.title} - Click for details`);
    }

    setDayCellAccessibility(arg) {
        try {
            const cell = arg.el;
            const date = arg.date; // FullCalendar provides date in v5/v6
            const dayLabel = date ? new Date(date).toLocaleDateString('en-IN', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) : '';
            cell.setAttribute('role', 'gridcell');
            cell.setAttribute('tabindex', '0');
            if (dayLabel) cell.setAttribute('aria-label', dayLabel);

            // Keyboard navigation between day cells
            cell.addEventListener('keydown', (e) => {
                const dayCells = Array.from(document.querySelectorAll('.fc-daygrid-day'));
                const idx = dayCells.indexOf(cell);
                const cols = 7;
                if (idx === -1) return;
                let targetIdx = null;
                switch (e.key) {
                    case 'ArrowRight': targetIdx = idx + 1; break;
                    case 'ArrowLeft': targetIdx = idx - 1; break;
                    case 'ArrowDown': targetIdx = idx + cols; break;
                    case 'ArrowUp': targetIdx = idx - cols; break;
                    case 'Enter':
                    case ' ': {
                        // Open "+ more" or focus first event
                        const more = cell.querySelector('.fc-daygrid-day-more-link, .fc-more-link');
                        const evt = cell.querySelector('.fc-event, .fc-event-card');
                        if (more) { more.click(); e.preventDefault(); }
                        else if (evt) { evt.dispatchEvent(new MouseEvent('click')); e.preventDefault(); }
                        return;
                    }
                }
                if (targetIdx !== null && dayCells[targetIdx]) {
                    e.preventDefault();
                    dayCells[targetIdx].focus();
                }
            });
        } catch {}
    }

    handleEventClick(info) {
        // Event details are shown on hover (ot-hover-card); the click-to-open
        // details modal has been removed. Just close any open "+ more" popover.
        this.closePopover();
        this.currentEventId = info.event.id;
    }

    /* ---------- Hover details card (mockup) ---------- */

    ensureHoverCard() {
        if (this.hoverCard) return this.hoverCard;
        const card = document.createElement('div');
        card.className = 'ot-hover-card';
        card.style.display = 'none';
        // Keep the card open while the pointer is over it (so edit/delete are reachable).
        card.addEventListener('mouseenter', () => { clearTimeout(this._hoverHideTimer); });
        card.addEventListener('mouseleave', () => this.hideHoverCard());
        document.body.appendChild(card);
        this.hoverCard = card;
        this.hoverCache = this.hoverCache || {};
        return card;
    }

    handleEventMouseEnter(info) {
        const id = info.event.id;
        // Skip holidays / non-timetable events.
        if (!id || String(id).startsWith('holiday_')) return;

        clearTimeout(this._hoverHideTimer);
        this._hoverTargetEl = info.el;
        const card = this.ensureHoverCard();

        const render = (data) => {
            if (this._hoverTargetEl !== info.el) return; // pointer already moved on
            card.innerHTML = this.buildHoverCardHtml(data);
            this.wireHoverActions(card, data.id);
            this.positionHoverCard(info.el);
        };

        if (this.hoverCache[id]) {
            render(this.hoverCache[id]);
            return;
        }
        // Lightweight loading state, then fetch.
        card.innerHTML = '<div class="ot-hover-loading">Loading…</div>';
        this.positionHoverCard(info.el);
        fetch(`${CalendarConfig.api.eventDetails}?id=${id}`, {
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
        })
            .then(r => r.ok ? r.json() : Promise.reject(r))
            .then(data => { this.hoverCache[id] = data; render(data); })
            .catch(() => this.hideHoverCard());
    }

    handleEventMouseLeave() {
        // Delay so the pointer can travel from the event onto the card.
        this._hoverTargetEl = null;
        clearTimeout(this._hoverHideTimer);
        this._hoverHideTimer = setTimeout(() => this.hideHoverCard(), 180);
    }

    hideHoverCard() {
        clearTimeout(this._hoverHideTimer);
        if (this.hoverCard) this.hoverCard.style.display = 'none';
    }

    buildHoverCardHtml(data) {
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => (
            { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
        ));

        // Date line: "5 May 2026 Monday 19:30 - 20:30"
        let dateLine = '';
        if (data.start) {
            const d = new Date(data.start + 'T00:00:00');
            if (!isNaN(d)) {
                const day = d.getDate();
                const month = d.toLocaleString('en-IN', { month: 'short' });
                const year = d.getFullYear();
                const weekday = d.toLocaleString('en-IN', { weekday: 'long' });
                dateLine = `${day} ${month} ${year} ${weekday}`;
            }
        }
        if (data.class_session) dateLine += (dateLine ? '  ' : '') + esc(data.class_session);

        const title = esc(data.title || data.topic || 'Event');
        const topic = data.topic ? esc(data.topic) : '';

        const canEdit = @json(hasRole('Training-Induction') || hasRole('Admin') || hasRole('Training-MCTP') || hasRole('IST'));
        const actions = canEdit ? `
            <div class="ot-hover-actions">
                <button type="button" class="ot-hover-btn ot-hover-del" data-act="delete" aria-label="Delete event"><i class="bi bi-trash"></i></button>
                <button type="button" class="ot-hover-btn ot-hover-edit" data-act="edit" aria-label="Edit event"><i class="bi bi-pencil"></i></button>
            </div>` : '';

        const facultyLine = data.faculty_name ? `<div><span class="lbl">Faculty:</span> ${esc(data.faculty_name)}</div>` : '';
        const groupLine = data.group_name ? `<div><span class="lbl">Group Name:</span> ${esc(data.group_name)}</div>` : '';
        const infoBox = (facultyLine || groupLine) ? `<div class="ot-hover-box">${facultyLine}${groupLine}</div>` : '';

        const venueBox = data.venue_name ? `
            <div class="ot-hover-box ot-hover-venue">
                <div><span class="lbl">Venue:</span> ${esc(data.venue_name)}</div>
                <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
            </div>` : '';

        return `
            <span class="ot-hover-tail" aria-hidden="true"></span>
            <div class="ot-hover-head">
                <div class="ot-hover-titles">
                    <div class="ot-hover-title">${title}</div>
                    ${dateLine ? `<div class="ot-hover-datetime">${dateLine}</div>` : ''}
                </div>
                ${actions}
            </div>
            <hr class="ot-hover-divider">
            ${topic ? `<div class="ot-hover-topic">${topic}</div>` : ''}
            ${infoBox}
            ${venueBox}
        `;
    }

    wireHoverActions(card, id) {
        const editBtn = card.querySelector('[data-act="edit"]');
        const delBtn = card.querySelector('[data-act="delete"]');
        if (editBtn) {
            editBtn.addEventListener('click', () => {
                this.hideHoverCard();
                this.currentEventId = id;
                this.loadEventForEdit(id);
            });
        }
        if (delBtn) {
            delBtn.addEventListener('click', () => {
                this.hideHoverCard();
                this.confirmDelete(id);
            });
        }
    }

    positionHoverCard(targetEl) {
        const card = this.hoverCard;
        if (!card || !targetEl) return;
        card.style.display = 'block';
        card.style.visibility = 'hidden';
        // Measure after content is set.
        const rect = targetEl.getBoundingClientRect();
        const cw = card.offsetWidth;
        const ch = card.offsetHeight;
        const gap = 14;

        let left, tailRight;
        const spaceRight = window.innerWidth - rect.right;
        if (spaceRight >= cw + gap) {
            left = rect.right + gap;      // card to the right, tail points left
            tailRight = false;
        } else {
            left = rect.left - cw - gap;  // card to the left, tail points right
            tailRight = true;
        }

        let top = rect.top + rect.height / 2 - ch / 2;
        top = Math.max(8, Math.min(top, window.innerHeight - ch - 8));
        left = Math.max(8, Math.min(left, window.innerWidth - cw - 8));

        card.classList.toggle('tail-right', tailRight);
        card.classList.toggle('tail-left', !tailRight);
        // Vertical tail offset: align with the event's centre.
        const tailTop = Math.max(16, Math.min(ch - 24, rect.top + rect.height / 2 - top));
        card.style.setProperty('--tail-top', tailTop + 'px');

        card.style.left = (left + window.scrollX) + 'px';
        card.style.top = (top + window.scrollY) + 'px';
        card.style.visibility = 'visible';
    }

    closePopover() {
        // Find and close any open FullCalendar popovers
        const openPopovers = document.querySelectorAll('.fc-popover');
        openPopovers.forEach(popover => {
            popover.remove();
        });
        
        // Also remove any popover backdrops or overlays
        const popoverBackdrops = document.querySelectorAll('.fc-popover-backdrop');
        popoverBackdrops.forEach(backdrop => {
            backdrop.remove();
        });
    }

    handleDateSelect(info) {
        if (!@json(hasRole('Training') || hasRole('Admin') ||  hasRole('Training-MCTP') || hasRole('IST'))) return;

        this.resetEventForm();
        this.setFormDate(info.start);

        const modal = new bootstrap.Modal(document.getElementById('eventModal'));
        modal.show();
    }

    resetEventForm() {
        const form = document.getElementById('eventForm');
        form.reset();

        // Clear validation errors
        document.querySelectorAll('.is-invalid').forEach(el => {
            el.classList.remove('is-invalid');
        });
        const typeNameContainer = document.getElementById('type_name_container');
        const typeNameError = document.getElementById('type_names_error');
        if (typeNameContainer) {
            typeNameContainer.classList.remove('border-danger');
        }
        if (typeNameError) {
            typeNameError.style.display = 'none';
        }

        // Reset dynamic fields
        document.getElementById('group_type').innerHTML = '<option value="">Select Group Type</option>';
        document.getElementById('type_name_container').innerHTML =
            '<div class="text-center text-muted">Select a Group Type first</div>';

        // Pre-select Course Name based on course filter
        const courseFilter = document.getElementById('courseFilter');
        const courseNameField = document.getElementById('Course_name');
        if (courseFilter && courseNameField && courseFilter.value) {
            courseNameField.value = courseFilter.value;
            // Trigger change event to load group types for the selected course
            courseNameField.dispatchEvent(new Event('change'));
        }

        // Update button text
        document.getElementById('eventModalTitle').textContent = 'Add Calendar Event';
        document.querySelector('.btn-text').textContent = 'Add Event';
        document.getElementById('submitEventBtn').dataset.action = 'create';

        // Reset date field
        document.getElementById('start_datetime').removeAttribute('readonly');

        // Show normal shift by default
        this.toggleShiftFields();
    }

    setFormDate(date) {
        const formattedDate = date.toLocaleDateString('en-CA');
        console.log('Selected date for form:', formattedDate);
        document.getElementById('start_datetime').value = formattedDate;
        document.getElementById('start_datetime').setAttribute('readonly', 'true');
    }


    bindEvents() {
        // View toggle buttons
        document.querySelectorAll('[data-view]').forEach(btn => {
            btn.addEventListener('click', (e) => this.toggleView(e.target));
        });

        // Week navigation buttons (List View)
        document.getElementById('prevWeekBtn')?.addEventListener('click', () => this.navigateWeek(-1));
        document.getElementById('nextWeekBtn')?.addEventListener('click', () => this.navigateWeek(1));
        document.getElementById('currentWeekBtn')?.addEventListener('click', () => this.navigateWeek(0));

        // The event form's fields are not all rendered for every user (a trainee's page
        // has no faculty picker), so each binding is optional; one missing field used to
        // throw and leave every binding after it unattached.
        // Form submission
        document.getElementById('eventForm')?.addEventListener('submit', (e) => this.handleFormSubmit(e));

        // Dynamic field dependencies
        document.getElementById('Course_name')?.addEventListener('change', () => this.loadGroupTypes());
        document.getElementById('subject_module')?.addEventListener('change', () => this.loadSubjectNames());
        document.getElementById('faculty')?.addEventListener('change', () => this.updateFacultyType());
        document.getElementById('faculty_type')?.addEventListener('change', () => this.updateCheckboxState());

        // Shift type toggles
        document.querySelectorAll('input[name="shift_type"]').forEach(radio => {
            radio.addEventListener('change', () => this.toggleShiftFields());
        });

        // Full day checkbox
        document.getElementById('fullDayCheckbox')?.addEventListener('change', (e) => {
            this.toggleFullDayFields(e.target.checked);
        });

        // Feedback checkbox
        document.getElementById('feedback_checkbox')?.addEventListener('change', () => {
            this.toggleFeedbackDependencies();
        });

        // Edit/Delete are triggered from the hover details card (see wireHoverActions).

        // Create event button
        document.getElementById('createEventButton')?.addEventListener('click', () => {
            this.resetEventForm();
        });

        // List view cards show full details via their hover/focus tooltip
        // (.event-tooltip); no click-to-open details modal.

        // Density toggle
        document.getElementById('toggleDensityBtn')?.addEventListener('click', () => this.toggleDensity());

        // Course filter change
        document.getElementById('courseFilter')?.addEventListener('change', (e) => {
            this.handleCourseFilterChange(e.target.value);
        });
    }

    handleCourseFilterChange(courseId) {
        this.selectedCourseId = courseId || null;
        this.updateCourseHeader();
        
        // Refresh calendar events
        if (this.calendar) {
            this.calendar.refetchEvents();
        }
        
        // If in list view, reload it
        const listViewEl = document.getElementById('eventListView');
        if (listViewEl && !listViewEl.classList.contains('d-none')) {
            this.loadListView();
        }
    }

    initDensity() {
        const saved = localStorage.getItem('calendarDensity');
        let isCompact;
        if (saved === null) {
            isCompact = false; // Default to comfortable mode for full cards
            try { localStorage.setItem('calendarDensity', 'comfortable'); } catch {}
        } else {
            isCompact = saved === 'compact';
        }
        document.body.classList.toggle('compact-mode', isCompact);

        const btn = document.getElementById('toggleDensityBtn');
        if (btn) {
            btn.classList.toggle('active', isCompact);
            btn.setAttribute('aria-pressed', String(isCompact));
        }
    }

    toggleDensity() {
        const isCompact = !document.body.classList.contains('compact-mode');
        document.body.classList.toggle('compact-mode', isCompact);
        localStorage.setItem('calendarDensity', isCompact ? 'compact' : 'comfortable');

        const btn = document.getElementById('toggleDensityBtn');
        if (btn) {
            btn.classList.toggle('active', isCompact);
            btn.setAttribute('aria-pressed', String(isCompact));
        }

        // Re-measure dense days in month view
        this.applyDenseMode();
    }

    toggleView(button) {
        // Update button states
        document.querySelectorAll('[data-view]').forEach(btn => {
            btn.classList.remove('active');
            btn.setAttribute('aria-pressed', 'false');
        });

        button.classList.add('active');
        button.setAttribute('aria-pressed', 'true');

        const view = button.dataset.view;
        const calendarEl = document.getElementById('calendar');
        const listViewEl = document.getElementById('eventListView');

        if (view === 'list') {
            calendarEl.style.display = 'none';
            listViewEl.classList.remove('d-none');
            this.loadListView();
        } else {
            calendarEl.style.display = '';
            listViewEl.classList.add('d-none');
            this.calendar.changeView(this.getCalendarView(view));
            // Style "+ more" links after view change
            setTimeout(() => this.styleMoreLinks(), 100);
        }
    }

    getCalendarView(view) {
        const views = {
            'month': 'dayGridMonth',
            'week': 'timeGridWeek',
            'day': 'timeGridDay'
        };
        return views[view] || 'timeGridDay';
    }

    async loadGroupTypes() {
        const courseId = document.getElementById('Course_name').value;
        if (!courseId) return;

        try {
            const response = await fetch(`${CalendarConfig.api.groupTypes}?course_id=${courseId}`);
            const data = await response.json();

            this.populateGroupTypes(data);
        } catch (error) {
            console.error('Error loading group types:', error);
        }
    }

    populateGroupTypes(data) {
        // Group data by group_type_name
        const grouped = {};
        data.forEach(item => {
            if (!grouped[item.group_type_name]) {
                grouped[item.group_type_name] = [];
            }
            grouped[item.group_type_name].push(item);
        });

        // Populate dropdown
        const select = document.getElementById('group_type');
        select.innerHTML = '<option value="">Select Group Type</option>';

        Object.keys(grouped).forEach(key => {
            const typeName = grouped[key][0].type_name;
            const option = document.createElement('option');
            option.value = key;
            option.textContent = typeName;
            select.appendChild(option);
        });

        if (window.calendarModalChoices?.rebuildById) {
            window.calendarModalChoices.rebuildById('group_type');
        }

        // Set up change handler
        select.onchange = () => {
            this.populateGroupCheckboxes(grouped[select.value] || []);
            // Clear validation error when group type changes
            const typeNameContainer = document.getElementById('type_name_container');
            const typeNameError = document.getElementById('type_names_error');
            if (typeNameContainer) {
                typeNameContainer.classList.remove('border-danger');
            }
            if (typeNameError) {
                typeNameError.style.display = 'none';
            }
        };

        // Return grouped data for use in edit mode
        return grouped;
    }

    populateGroupCheckboxes(groups) {
        const container = document.getElementById('type_name_container');

        if (!groups.length) {
            container.innerHTML = '<div class="text-center text-muted">No groups found</div>';
            return;
        }

        let html = '<div class="row g-2">';

        groups.forEach(group => {
            // Convert group.pk to string for consistent comparison
            const groupPkStr = String(group.pk);
            
            // Check if this group is selected (handle both string and number types)
            let isChecked = false;
            if (this.selectedGroupNames === 'ALL') {
                isChecked = true;
            } else if (Array.isArray(this.selectedGroupNames)) {
                // Convert all selected names to strings for comparison
                const selectedAsStrings = this.selectedGroupNames.map(String);
                isChecked = selectedAsStrings.includes(groupPkStr);
            }
            
            const checked = isChecked ? 'checked' : '';

            html += `
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input" 
                               type="checkbox" 
                               name="type_names[]" 
                               value="${group.pk}" 
                               id="type_${group.pk}" 
                               ${checked}>
                        <label class="form-check-label" for="type_${group.pk}">
                            ${group.group_name} (${group.type_name})
                        </label>
                    </div>
                </div>
            `;
        });

        html += '</div>';
        container.innerHTML = html;

        // Add change event listeners to checkboxes to clear validation error
        const checkboxes = container.querySelectorAll('input[name="type_names[]"]');
        checkboxes.forEach(checkbox => {
            checkbox.addEventListener('change', () => {
                const typeNameContainer = document.getElementById('type_name_container');
                const typeNameError = document.getElementById('type_names_error');
                const checkedCount = container.querySelectorAll('input[name="type_names[]"]:checked').length;
                
                if (checkedCount > 0) {
                    if (typeNameContainer) {
                        typeNameContainer.classList.remove('border-danger');
                    }
                    if (typeNameError) {
                        typeNameError.style.display = 'none';
                    }
                }
            });
        });
    }

    async loadSubjectNames() {
        const moduleId = document.getElementById('subject_module').value;
        if (!moduleId) return;

        try {
            const response = await fetch(`${CalendarConfig.api.subjectNames}?data_id=${moduleId}`);
            const data = await response.json();

            this.populateSubjectNames(data);
        } catch (error) {
            console.error('Error loading subject names:', error);
        }
    }

    populateSubjectNames(subjects) {
        const select = document.getElementById('subject_name');
        select.innerHTML = '<option value="">Select Subject Name</option>';

        subjects.forEach(subject => {
            const option = document.createElement('option');
            option.value = subject.pk;
            option.textContent = subject.subject_name;
            select.appendChild(option);
        });

        if (window.calendarModalChoices?.rebuildById) {
            window.calendarModalChoices.rebuildById('subject_name');
        }
    }

    updateFacultyType() {
        const facultySelect = document.getElementById('faculty');
        const selectedOption = facultySelect.options[facultySelect.selectedIndex];
        const facultyType = selectedOption?.dataset.faculty_type;

        if (facultyType) {
           
            document.getElementById('faculty_type').value = facultyType;
            this.updateCheckboxState();
        }
    }

    updateCheckboxState() {
        const facultyType = document.getElementById('faculty_type').value;
        switch (facultyType) {
            case '1': // Internal
                this.setCheckboxState('remarkCheckbox', false, false);
                this.setCheckboxState('ratingCheckbox', true, false);
                break;
            case '2': // Guest
                this.setCheckboxState('remarkCheckbox', false, true);
                this.setCheckboxState('ratingCheckbox', false, true);
                break;
            default: // Research/Other
                this.setCheckboxState('remarkCheckbox', true, false);
                this.setCheckboxState('ratingCheckbox', true, false);
        }
    }

    setCheckboxState(id, disabled, checked) {
        const checkbox = document.getElementById(id);
        checkbox.disabled = disabled;
        checkbox.checked = checked;

        if (disabled) {
            checkbox.classList.add('readonly-checkbox');
        } else {
            checkbox.classList.remove('readonly-checkbox');
        }
    }

    toggleShiftFields() {
        const isManual = document.getElementById('manualShift').checked;

        document.getElementById('shiftSelect').classList.toggle('d-none', isManual);
        document.getElementById('manualShiftFields').classList.toggle('d-none', !isManual);

        // Toggle required attributes
        const shiftSelect = document.getElementById('shift');
        const startTime = document.getElementById('start_time');
        const endTime = document.getElementById('end_time');

        if (isManual) {
            shiftSelect.removeAttribute('required');
            startTime.setAttribute('required', 'true');
            endTime.setAttribute('required', 'true');
        } else {
            shiftSelect.setAttribute('required', 'true');
            startTime.removeAttribute('required');
            endTime.removeAttribute('required');
        }
    }

    toggleFullDayFields(isFullDay) {
        const dateTimeFields = document.getElementById('dateTimeFields');

        if (isFullDay) {
            dateTimeFields.classList.add('d-none');
            document.getElementById('start_time').value = '08:00';
            document.getElementById('end_time').value = '20:00';
        } else {
            dateTimeFields.classList.remove('d-none');
            document.getElementById('start_time').value = '';
            document.getElementById('end_time').value = '';
        }
    }

    toggleFeedbackDependencies() {
        const isChecked = document.getElementById('feedback_checkbox').checked;
        const remarkCheckbox = document.getElementById('remarkCheckbox');
        const ratingCheckbox = document.getElementById('ratingCheckbox');

        if (!isChecked) {
            remarkCheckbox.checked = false;
            ratingCheckbox.checked = false;
            remarkCheckbox.disabled = true;
            ratingCheckbox.disabled = true;
        } else {
            remarkCheckbox.disabled = false;
            ratingCheckbox.disabled = false;
        }
    }

    validateDates() {
        const dateInput = document.getElementById('start_datetime');
        // dateInput.setAttribute('min', CalendarConfig.minDate);

        // Add real-time validation
        dateInput.addEventListener('change', function() {
            const selectedDate = new Date(this.value);
            const today = new Date();
            today.setHours(0, 0, 0, 0);

            if (selectedDate < today) {
                // this.setCustomValidity('Date cannot be in the past');
                // this.reportValidity();
            } else {
                this.setCustomValidity('');
            }
        });
    }

    async handleFormSubmit(e) {
        e.preventDefault();

        if (!this.validateForm()) {
            return;
        }

        const formData = new FormData(e.target);
        const action = document.getElementById('submitEventBtn').dataset.action;
        const url = action === 'edit' ?
            `${CalendarConfig.api.update}${this.currentEventId}` :
            CalendarConfig.api.store;

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: new URLSearchParams(formData)
            });

            if (!response.ok) {
                const error = await response.json();
                throw new Error(error.message || 'Submission failed');
            }

            const result = await response.json();
            this.showNotification(result.message || 'Event saved successfully', 'success');

            // Close modal and refresh calendar
            bootstrap.Modal.getInstance(document.getElementById('eventModal')).hide();
            this.calendar.refetchEvents();
            setTimeout(() => {
               window.location.reload(); 
            }, 1000);

        } catch (error) {
            this.showNotification(error.message, 'danger');
            console.error('Form submission error:', error);
        }
    }

    validateForm() {
        let isValid = true;

        // Clear previous errors
        document.querySelectorAll('.is-invalid').forEach(el => {
            el.classList.remove('is-invalid');
        });

        // Required fields validation
        const requiredFields = [
            'Course_name', 'subject_module', 'group_type', 'subject_name', 'topic',
            'faculty', 'faculty_type', 'vanue', 'start_datetime'
        ];

        requiredFields.forEach(fieldId => {
            const field = document.getElementById(fieldId);
            if (!field.value.trim()) {
                field.classList.add('is-invalid');
                isValid = false;
            }
        });

        // Shift validation
        if (document.getElementById('normalShift').checked) {
            const shift = document.getElementById('shift');
            if (!shift.value) {
                shift.classList.add('is-invalid');
                isValid = false;
            }
        } else {
            const startTime = document.getElementById('start_time');
            const endTime = document.getElementById('end_time');

            if (!startTime.value || !endTime.value) {
                startTime.classList.add('is-invalid');
                endTime.classList.add('is-invalid');
                isValid = false;
            }

            // Time validation
            if (startTime.value && endTime.value) {
                if (startTime.value >= endTime.value) {
                    this.showNotification('End time must be after start time', 'warning');
                    isValid = false;
                }
            }
        }

        // Feedback validation
        if (document.getElementById('feedback_checkbox').checked) {
            const remarkChecked = document.getElementById('remarkCheckbox').checked;
            const ratingChecked = document.getElementById('ratingCheckbox').checked;

            if (!remarkChecked && !ratingChecked) {
                this.showNotification('Please select at least Remark or Rating when Feedback is checked',
                    'warning');
                isValid = false;
            }
        }

        // Group Type Name validation
        const groupTypeCheckboxes = document.querySelectorAll('input[name="type_names[]"]:checked');
        const typeNameContainer = document.getElementById('type_name_container');
        const typeNameError = document.getElementById('type_names_error');
        
        if (groupTypeCheckboxes.length === 0) {
            typeNameContainer.classList.add('border-danger');
            if (typeNameError) {
                typeNameError.style.display = 'block';
            }
            isValid = false;
        } else {
            typeNameContainer.classList.remove('border-danger');
            if (typeNameError) {
                typeNameError.style.display = 'none';
            }
        }

        return isValid;
    }

    async loadEventForEdit(eventId = this.currentEventId) {
        try {
            const response = await fetch(`/calendar/event-edit/${eventId}`);
            const event = await response.json();

            await this.populateEditForm(event);

            // Update modal for edit
            document.getElementById('eventModalTitle').textContent = 'Edit Event';
            document.querySelector('.btn-text').textContent = 'Update Event';
            document.getElementById('submitEventBtn').dataset.action = 'edit';
            document.getElementById('start_datetime').removeAttribute('readonly');

            // Show the edit modal
            const modal = new bootstrap.Modal(document.getElementById('eventModal'));
            modal.show();

        } catch (error) {
            this.showNotification('Error loading event for editing', 'danger');
            console.error('Edit load error:', error);
        }
    }

    async populateEditForm(event) {
        // Basic fields
        document.getElementById('Course_name').value = event.course_master_pk;
        document.getElementById('subject_module').value = event.subject_module_master_pk;
        document.getElementById('subject_name').value = event.subject_master_pk;
        document.getElementById('topic').value = event.subject_topic;
        document.getElementById('start_datetime').value = event.START_DATE;
        // Handle multiple faculty selection
        const facultyIds = Array.isArray(event.faculty_master) ? event.faculty_master : [event.faculty_master];
        const facultySelectEl = document.getElementById('faculty');
        if (facultySelectEl) {
            const normalizedFacultyIds = facultyIds.map(id => String(id));
            Array.from(facultySelectEl.options).forEach(option => {
                option.selected = normalizedFacultyIds.includes(String(option.value));
            });
            facultySelectEl.dispatchEvent(new Event('change', { bubbles: true }));
        }
        document.getElementById('faculty_type').value = event.faculty_type;
        document.getElementById('vanue').value = event.venue_id;

        if (window.calendarModalChoices?.syncById) {
            window.calendarModalChoices.syncById('Course_name');
            window.calendarModalChoices.syncById('subject_module');
            window.calendarModalChoices.syncById('subject_name');
            window.calendarModalChoices.syncById('faculty');
            window.calendarModalChoices.syncById('faculty_type');
            window.calendarModalChoices.syncById('vanue');
            window.calendarModalChoices.syncById('shift');
        }

        // Shift settings
        if (event.session_type == 2) {
            document.getElementById('manualShift').checked = true;
            this.toggleShiftFields();

            if (event.class_session) {
                const [start, end] = event.class_session.split(' - ');
                document.getElementById('start_time').value = this.convertTo24Hour(start);
                document.getElementById('end_time').value = this.convertTo24Hour(end);
            }
        } else {
            document.getElementById('normalShift').checked = true;
            document.getElementById('shift').value = event.class_session;
            this.toggleShiftFields();
        }

        // Checkboxes
        document.getElementById('fullDayCheckbox').checked = event.full_day == 1;
        document.getElementById('bio_attendanceCheckbox').checked = event.Bio_attendance == 1;
        
        // Handle feedback checkboxes - set them in correct order
        const feedbackCheckbox = document.getElementById('feedback_checkbox');
        const remarkCheckbox = document.getElementById('remarkCheckbox');
        const ratingCheckbox = document.getElementById('ratingCheckbox');
        const feedbackOptions = document.getElementById('feedbackOptions');
        
        // First, show/hide feedback options div based on saved state
        if (event.feedback_checkbox == 1 && feedbackOptions) {
            feedbackOptions.classList.remove('d-none');
            if (remarkCheckbox) remarkCheckbox.disabled = false;
            if (ratingCheckbox) ratingCheckbox.disabled = false;
        } else if (feedbackOptions) {
            feedbackOptions.classList.add('d-none');
        }
        
        // Then set the checkbox values
        if (feedbackCheckbox) feedbackCheckbox.checked = event.feedback_checkbox == 1;
        if (remarkCheckbox) remarkCheckbox.checked = event.Remark_checkbox == 1;
        if (ratingCheckbox) ratingCheckbox.checked = event.Ratting_checkbox == 1;
        
        // Handle faculty review rating div visibility based on internal faculty div
        if (event.feedback_checkbox == 1) {
            const facultyReviewRatingDiv = document.getElementById('facultyReviewRatingDiv');
            const internalFacultyDiv = document.getElementById('internalFacultyDiv');
            if (facultyReviewRatingDiv && internalFacultyDiv) {
                if (internalFacultyDiv.style.display === 'block') {
                    facultyReviewRatingDiv.classList.remove('d-none');
                } else {
                    facultyReviewRatingDiv.classList.add('d-none');
                }
            }
        }

        // Trigger dependent loads (await group types to ensure it completes)
        await this.loadGroupTypesForEdit(event);
        this.loadSubjectNamesForEdit(event);

        // Store current event ID
        this.currentEventId = event.pk;
        await this.updateinternal_faculty(event.faculty_type);
        if(event.faculty_type == 2){
                await this.setInternalFaculty(event.internal_faculty);
        }
    }
async updateinternal_faculty(facultyType) {
    
// console.log(facultyType + 'kkkkk');
        switch (facultyType) {
            case '1': // Internal
                console.log('internal');
              internalFacultyDiv.style.display = 'none';
                break;
            case '2': // Guest
                  console.log('guest');
               internalFacultyDiv.style.display = 'block';
                break;
            default: // Research/Other
            console.log('rtyuio');
                internalFacultyDiv.style.display = 'block';

        }
    }
   async setInternalFaculty_bkp(internalFacultyIds) {

    if (!internalFacultyIds) return;

    // Agar CSV string aa rahi ho
    if (typeof internalFacultyIds === 'string') {
        internalFacultyIds = internalFacultyIds.split(',').map(id => id.trim());
    }

    const select = document.getElementById('internal_faculty');

    Array.from(select.options).forEach(option => {
        option.selected = internalFacultyIds.includes(option.value);
    });
// console.log(internalFacultyIds);
// console.log([...select.options].map(o => o.value));

    // Agar Choices.js / Select2 use kar rahe ho
    select.dispatchEvent(new Event('change'));
}
async setInternalFaculty(internalFacultyIds) {

    if (!internalFacultyIds) return;

    // ✅ FIX 1: agar JSON string aa rahi ho
    if (typeof internalFacultyIds === 'string') {

        internalFacultyIds = internalFacultyIds.trim();

        // JSON array string: '["23","67"]'
        if (internalFacultyIds.startsWith('[')) {
            internalFacultyIds = JSON.parse(internalFacultyIds);
        } 
        // normal CSV: '23,67'
        else {
            internalFacultyIds = internalFacultyIds.split(',').map(id => id.trim());
        }
    }

    // ✅ FIX 2: force string comparison
    internalFacultyIds = internalFacultyIds.map(id => String(id));

    const select = document.getElementById('internal_faculty');

    Array.from(select.options).forEach(option => {
        option.selected = internalFacultyIds.includes(String(option.value));
    });

    // console.log(internalFacultyIds);           // ["23","67"]
    // console.log([...select.options].map(o => o.value));

    select.dispatchEvent(new Event('change'));
}

    async loadGroupTypesForEdit(event) {
        // Set selected group names for edit
        try {
            const parsed = JSON.parse(event.group_name || '[]');
            // Ensure all values are converted to strings for consistent comparison
            this.selectedGroupNames = Array.isArray(parsed) ? parsed.map(String) : parsed;
        } catch {
            this.selectedGroupNames = [];
        }

        // Store the group_type value to set after loading
        const groupTypeValue = event.course_group_type_master ? String(event.course_group_type_master) : null;

        // Load group types first
        const courseId = document.getElementById('Course_name').value;
        if (!courseId) return;

        try {
            const response = await fetch(`${CalendarConfig.api.groupTypes}?course_id=${courseId}`);
            const data = await response.json();

            // Populate group types dropdown and store grouped data for later use
            const groupedData = this.populateGroupTypes(data);

            // Set the group_type value after dropdown is populated
            if (groupTypeValue) {
                const groupTypeSelect = document.getElementById('group_type');
                
                // Try to find matching value (handle both string and number comparisons)
                let matchingValue = null;
                for (let option of groupTypeSelect.options) {
                    if (option.value === groupTypeValue || 
                        option.value === String(groupTypeValue) || 
                        String(option.value) === String(groupTypeValue)) {
                        matchingValue = option.value;
                        break;
                    }
                }
                
                if (matchingValue) {
                    groupTypeSelect.value = matchingValue;
                    if (window.calendarModalChoices?.syncById) {
                        window.calendarModalChoices.syncById('group_type');
                    }
                    
                    // Use the grouped data to populate checkboxes directly with selected values
                    const groups = groupedData[matchingValue] || [];
                    this.populateGroupCheckboxes(groups);
                } else {
                    console.warn('Group type value not found in dropdown:', groupTypeValue);
                }
            }
        } catch (error) {
            console.error('Error loading group types for edit:', error);
        }
    }

    loadSubjectNamesForEdit(event) {
        // Trigger subject module change
        document.getElementById('subject_module').dispatchEvent(new Event('change'));

        // Set subject name after a delay (wait for AJAX)
        setTimeout(() => {
            document.getElementById('subject_name').value = event.subject_master_pk;
            if (window.calendarModalChoices?.syncById) {
                window.calendarModalChoices.syncById('subject_name');
            }
        }, 300);
    }

    confirmDelete(eventId = this.currentEventId) {
        // Show confirmation modal
        const confirmModal = new bootstrap.Modal(document.getElementById('confirmModal'));
        document.getElementById('confirmAction').onclick = () => this.deleteEvent(eventId);
        confirmModal.show();
    }

    async deleteEvent(eventId) {
        try {
            const response = await fetch(`${CalendarConfig.api.delete}${eventId}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            });

            if (!response.ok) throw new Error('Delete failed');

            this.showNotification('Event deleted successfully', 'success');

            // Close modal and refresh
            bootstrap.Modal.getInstance(document.getElementById('confirmModal'))?.hide();
            this.calendar.refetchEvents();

        } catch (error) {
            this.showNotification('Delete failed', 'danger');
            console.error('Delete error:', error);
        }
    }

    navigateWeek(offset) {
        if (offset === 0) {
            // Reset to current week
            this.listViewWeekOffset = 0;
        } else {
            // Navigate forward or backward
            this.listViewWeekOffset += offset;
        }

        // Reload the list view with the new week
        this.loadListView();
    }

    /**
     * The range to ask the feed for: the displayed range with FullCalendar's hidden-day
     * trim UNDONE. Returns { start, end } as local dates, end INCLUSIVE.
     *
     * Why this exists (F-021). DateProfileGenerator runs the range through
     * trimHiddenDays(), which skips hidden days inward from both ends, so what arrives at
     * fetchEvents() covers only the days that are currently VISIBLE - and this feed is what
     * revealWeekendsForData() uses to decide which days are visible. In timeGridWeek both
     * weekend days sit at the EDGES of a one-week range, so while they are hidden they are
     * never requested, the rule never sees a weekend row, the column never opens, and the
     * session is not rendered at all. Once shut, the columns could not reopen.
     *
     * How the trim is undone WITHOUT asking the calendar: a week or month grid always
     * renders a whole number of weeks. A span that is not a multiple of 7 is therefore a
     * range trimHiddenDays() has eaten days off the ends of, and widening to the enclosing
     * weeks is that trim undone rather than a guess. A span that is already a multiple of 7
     * is returned exactly as it arrived, so when nothing is hidden this function changes
     * nothing. Measured against the shipped bundle on 2026-09-20:
     *
     *   timeGridWeek  hiddenDays [0,6] -> 2026-09-14..09-18 (span 5)  -> widened to 09-13..09-19
     *   timeGridWeek  hiddenDays []    -> 2026-09-13..09-19 (span 7)  -> unchanged
     *   dayGridMonth  hiddenDays [0,6] -> 2026-08-31..10-09 (span 40) -> widened to 08-30..10-10
     *   dayGridMonth  hiddenDays []    -> 2026-08-30..10-10 (span 42) -> unchanged
     *
     * This deliberately does NOT depend on this.calendar: FullCalendar calls the events
     * function while the Calendar is still being CONSTRUCTED, so on the first fetch of a
     * page load `this.calendar` is still undefined. A first version of this fix read the
     * view's untrimmed currentRange, which is correct but unavailable exactly then - so the
     * first fetch stayed trimmed and the latch survived it. currentRange is still used as a
     * second opinion when a calendar happens to be there.
     *
     * The span >= 5 guard keeps a single-day view - configured under `views`, though not
     * reachable from this toolbar - from being widened into a whole week.
     */
    feedRange(info) {
        if (!info || !info.start || !info.end) return null;

        const MS_PER_DAY = 24 * 60 * 60 * 1000;
        const dayOf = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate());

        let start = dayOf(info.start);
        let endExclusive = dayOf(info.end);

        // NOTE: the view's untrimmed currentRange is deliberately NOT consulted here.
        // During navigation this.calendar.view still reports the PREVIOUS period while the
        // feed for the new one is already being fetched, so unioning with it reached a whole
        // week backwards - measured: moving to the week of 2026-09-20 requested
        // 2026-09-13..2026-09-26. That is F-019's defect class returning by another route: a
        // session in the PRECEDING week would open a weekend column inside this one. The
        // span rule below needs nothing but the range it was handed.

        const span = Math.round((endExclusive - start) / MS_PER_DAY);

        const end = new Date(endExclusive);
        end.setDate(end.getDate() - 1);

        if (span >= 5 && span % 7 !== 0) {
            const firstDay = (this.calendar && typeof this.calendar.getOption === 'function')
                ? (this.calendar.getOption('firstDay') || 0)
                : 0;
            start.setDate(start.getDate() - ((start.getDay() - firstDay + 7) % 7));
            end.setDate(end.getDate() + ((firstDay + 6 - end.getDay() + 7) % 7));
        }

        return { start, end };
    }

    /** Format a Date as YYYY-MM-DD (local). */
    toYmd(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    /**
     * Monday of the week containing the given date (F-020). The one shared definition of
     * this rule - the admin template already has it; this file re-derived it three times
     * with no helper at all, which is how it ended up applying the rule inconsistently.
     */
    mondayOf(date) {
        const dayOfWeek = date.getDay(); // 0=Sun..6=Sat
        const diff = date.getDate() - dayOfWeek + (dayOfWeek === 0 ? -6 : 1);
        return new Date(date.getFullYear(), date.getMonth(), diff);
    }

    /** Normalise the feed's non-ISO date-time forms to "YYYY-MM-DD" or "YYYY-MM-DDTHH:MM:SS". */
    fixCalendarDateTimeString(value) {
        if (!value) return value;
        const raw = String(value).trim();
        const broken = raw.match(/^(\d{4}-\d{2}-\d{2})\s+[\d:]+\s*T(\d{2}:\d{2}(?::\d{2})?)/);
        if (broken) {
            return `${broken[1]}T${broken[2].length === 5 ? broken[2] + ':00' : broken[2]}`;
        }
        const dateOnly = raw.match(/^(\d{4}-\d{2}-\d{2})$/);
        if (dateOnly) return dateOnly[1];
        const iso = raw.match(/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}(?::\d{2})?)/);
        if (iso) {
            return `${iso[1]}T${iso[2].length === 5 ? iso[2] + ':00' : iso[2]}`;
        }
        return raw;
    }

    /** The YYYY-MM-DD part of an event start, or null. */
    extractEventDateYmd(start) {
        if (!start) return null;
        const fixed = this.fixCalendarDateTimeString(start);
        const match = String(fixed).match(/^(\d{4}-\d{2}-\d{2})/);
        return match ? match[1] : null;
    }

    /**
     * The event's own calendar day as a LOCAL Date at midnight.
     * The feed sends all-day rows as a bare "YYYY-MM-DD", which `new Date(str)` reads as
     * UTC midnight - that lands on the previous day at any negative UTC offset, so the row
     * is filed under the wrong day and can fall into the wrong week.
     */
    eventLocalDate(event) {
        const start = event && event.start;
        if (!start) return null;

        if (start instanceof Date) {
            return new Date(start.getFullYear(), start.getMonth(), start.getDate());
        }

        const ymd = this.extractEventDateYmd(start);
        if (ymd) {
            const [y, m, d] = ymd.split('-').map(Number);
            return new Date(y, m - 1, d);
        }

        const parsed = new Date(start);
        return isNaN(parsed)
            ? null
            : new Date(parsed.getFullYear(), parsed.getMonth(), parsed.getDate());
    }

    /** Local weekday (0 = Sunday .. 6 = Saturday), or NaN when the row has no usable date. */
    eventWeekday(event) {
        const date = this.eventLocalDate(event);
        return date ? date.getDay() : NaN;
    }

    /** True when the row carries no time of day. */
    isAllDayEvent(event) {
        if (!event) return false;
        if (event.allDay === true) return true;
        if (event.allDay === false) return false;
        if (event.full_day == 1) return true;

        const start = event.start;
        if (!start || start instanceof Date) return false;
        const fixed = this.fixCalendarDateTimeString(start);
        return typeof fixed === 'string' && !fixed.includes('T');
    }

    /** The event's start as a Date, normalising the feed's non-ISO date-time forms. */
    eventStartDateTime(event) {
        const start = event && event.start;
        if (start instanceof Date) return start;
        return new Date(this.fixCalendarDateTimeString(start));
    }

    getEventsForWeek(events, weekOffset) {
        // Calculate the start date of the week based on offset, via the one shared
        // definition (F-020) rather than a private re-derivation of it.
        const today = new Date();
        const weekStart = this.mondayOf(today);

        // Apply week offset
        weekStart.setDate(weekStart.getDate() + (weekOffset * 7));

        // Set week end (Sunday). Weekend days are included so Saturday/Sunday
        // events surface; their columns are only rendered when such events exist.
        const weekEnd = new Date(weekStart);
        weekEnd.setDate(weekEnd.getDate() + 6); // Monday to Sunday

        // Compare whole calendar days, parsed as LOCAL days - see eventLocalDate().
        const startDateObj = new Date(weekStart.getFullYear(), weekStart.getMonth(), weekStart.getDate());
        const endDateObj = new Date(weekEnd.getFullYear(), weekEnd.getMonth(), weekEnd.getDate());

        // Filter events that fall within this week
        return (events || []).filter(event => {
            const eventDateObj = this.eventLocalDate(event);
            if (!eventDateObj) return false;

            return eventDateObj >= startDateObj && eventDateObj <= endDateObj;
        });
    }

    async loadListView() {
        try {
            // Calculate week start date based on offset. This runs BEFORE the fetch, because
            // the feed has to be requested for the week being DRAWN. With no start/end the
            // endpoint defaults to the CURRENT CALENDAR MONTH
            // (CalendarController::fullCalendarDetails), while this view pages by week without
            // limit - so every week outside that month came back empty, not because it was
            // empty but because it was never asked for, and the weekend rule then hid Saturday
            // and Sunday for a week it had no data on.
            // F-020: the same Monday-of-week rule as getEventsForWeek(), via mondayOf()
            // rather than a fourth copy of it.
            const today = new Date();
            const weekStart = this.mondayOf(today);
            weekStart.setDate(weekStart.getDate() + (this.listViewWeekOffset * 7));
            const weekEnd = new Date(weekStart);
            weekEnd.setDate(weekEnd.getDate() + 6);

            // Build URL with the displayed week's bounds and the course filter.
            // The endpoint also filters END_DATE <= end; no timetable row spans more than one
            // day (verified 2026-09-20: 0 of 1005 rows have DATE(START_DATE) <> DATE(END_DATE)),
            // so these bounds cannot drop a row that START_DATE >= start admits.
            let url = CalendarConfig.api.events;
            const params = new URLSearchParams();
            params.append('start', this.toYmd(weekStart));
            params.append('end', this.toYmd(weekEnd));
            if (this.selectedCourseId) {
                params.append('course_id', this.selectedCourseId);
            }
            if (params.toString()) {
                url += '?' + params.toString();
            }
            
            const response = await fetch(url, {
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }
            });
            const events = await response.json();

            // Update week display in header (use same calculation as updateCurrentWeek)
            const date = new Date(weekStart.getFullYear(), weekStart.getMonth(), weekStart.getDate());
            const jan4 = new Date(date.getFullYear(), 0, 4);
            const monday = new Date(jan4);
            monday.setDate(monday.getDate() - monday.getDay() + 1);
            const timeDiff = date - monday;
            const weekDiff = Math.floor(timeDiff / (7 * 24 * 60 * 60 * 1000));
            const weekNum = weekDiff + 1;

            const weekElement = document.getElementById('currentWeek');
            if (weekElement) {
                weekElement.textContent = weekNum;
            }

            // Filter events for the week first, so we know whether the
            // weekend columns need to be shown.
            const filteredEvents = this.getEventsForWeek(events, this.listViewWeekOffset);
            const activeDays = this.computeActiveDays(filteredEvents, weekStart);

            // Update table header with week dates (weekend columns appear only if used)
            this.updateTableHeader(weekStart, activeDays);

            // Debug: Log the week being displayed
            console.log('List view - Week offset:', this.listViewWeekOffset);
            console.log('Week start:', weekStart);
            console.log('Total events:', events.length);
            console.log('Filtered events for this week:', filteredEvents.length);

            this.renderListView(filteredEvents, activeDays);
            this.renderWeekCards(events, weekStart, activeDays);
            this.updateWeekRangeText(weekStart);
        } catch (error) {
            console.error('Error loading list view:', error);
        }
    }

    // Weekdays are always shown; Saturday/Sunday only when an event falls on them.
    computeActiveDays(events, weekStart) {
        const days = [
            { label: 'Monday', short: 'Mon', offset: 0 },
            { label: 'Tuesday', short: 'Tue', offset: 1 },
            { label: 'Wednesday', short: 'Wed', offset: 2 },
            { label: 'Thursday', short: 'Thu', offset: 3 },
            { label: 'Friday', short: 'Fri', offset: 4 }
        ];
        const ws = new Date(weekStart.getFullYear(), weekStart.getMonth(), weekStart.getDate());
        const hasEventOnOffset = (offset) => {
            const target = new Date(ws);
            target.setDate(target.getDate() + offset);
            return (events || []).some(evt => {
                // eventLocalDate(), NOT new Date(evt.start). The feed sends all-day rows as a
                // bare "YYYY-MM-DD", which the Date constructor reads as UTC midnight - the
                // previous day at any negative UTC offset. This function decides which day
                // COLUMNS exist while groupEventsByTime() decides which column a row is filed
                // under; renderListView() emits a cell only for a day in the list this returns,
                // so the moment the two resolve a row to different weekdays that row has no
                // cell to be drawn in and vanishes. Both must read the same local day.
                const d = this.eventLocalDate(evt);
                return !!d && d.getTime() === target.getTime();
            });
        };
        // The one shared rule, not a fourth private copy of it: a Sunday event opens Saturday
        // as well, so the week never shows a gap after Friday.
        const display = this.resolveWeekendDisplay(hasEventOnOffset(5), hasEventOnOffset(6));
        if (display.showSat) days.push({ label: 'Saturday', short: 'Sat', offset: 5 });
        if (display.showSun) days.push({ label: 'Sunday', short: 'Sun', offset: 6 });
        return days;
    }

    defaultWeekdays() {
        return [
            { label: 'Monday', short: 'Mon', offset: 0 },
            { label: 'Tuesday', short: 'Tue', offset: 1 },
            { label: 'Wednesday', short: 'Wed', offset: 2 },
            { label: 'Thursday', short: 'Thu', offset: 3 },
            { label: 'Friday', short: 'Fri', offset: 4 }
        ];
    }

    updateTableHeader(weekStart, activeDays) {
        // Get the table and its header
        const table = document.getElementById('timetableTable');
        if (!table) {
            console.warn('Table #timetableTable not found');
            return;
        }

        const thead = table.querySelector('thead tr');
        if (!thead) {
            console.warn('Table header not found');
            return;
        }

        const days = activeDays || this.defaultWeekdays();

        let html = '<th scope="col" class="time-column">Time</th>';
        days.forEach(day => {
            const date = new Date(weekStart);
            date.setDate(date.getDate() + day.offset);
            const dateStr = date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
            html += `<th scope="col">${day.label}<br><small class="text-muted">${dateStr}</small></th>`;
        });
        thead.innerHTML = html;
    }

    renderListView(events, activeDays) {
        const tbody = document.getElementById('timetableBody');
        const days = activeDays || this.defaultWeekdays();
        const colCount = days.length + 1; // + Time column

        if (!events.length) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="${colCount}" class="text-center p-5">
                        <div class="empty-state">
                            <i class="bi bi-calendar-x display-5 text-muted mb-3"></i>
                            <p class="text-muted mb-3">No events scheduled</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        // Group events by time slot
        const timeSlots = this.groupEventsByTime(events);

        let html = '';
        Object.entries(timeSlots).forEach(([time, dayEvents]) => {
            html += `
                <tr>
                    <th scope="row" class="time-slot">${time}</th>
                    ${days.map(day => `
                        <td class="event-cell">
                            ${dayEvents[day.short] ? this.renderListEvent(dayEvents[day.short]) : ''}
                        </td>
                    `).join('')}
                </tr>
            `;
        });

        tbody.innerHTML = html;
        this.applyBreakLunchRowStyles();
        this.initializeScrollIndicators();
    }

    renderWeekCards(events, weekStart, activeDays) {
        const container = document.querySelector('#weekCards .row');
        if (!container) return;

        const days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        const byDay = new Map();

        // Prepare boundaries: Monday start to Sunday end.
        // Compared as whole days, so a Sunday event that carries a time is included - the
        // old `d > weekEnd` test against Sunday 00:00 excluded every one of them.
        const weekEnd = new Date(weekStart);
        weekEnd.setDate(weekEnd.getDate() + 6);
        const weekStartDay = new Date(weekStart.getFullYear(), weekStart.getMonth(), weekStart.getDate());
        const weekEndDay = new Date(weekEnd.getFullYear(), weekEnd.getMonth(), weekEnd.getDate());

        days.forEach((_, i) => {
            const d = new Date(weekStart);
            d.setDate(d.getDate() + i);
            byDay.set(this.toYmd(d), { date: d, events: [] });
        });

        // Filter incoming events to week range and allocate to day buckets.
        // Every key on both sides of this map is built with toYmd (local); deriving one
        // side from toISOString() (UTC) puts them a day apart at any non-zero offset, and
        // each card then silently shows the FOLLOWING day's events.
        (events || []).forEach(evt => {
            const d = this.eventLocalDate(evt);
            if (!d) return;
            if (d < weekStartDay || d > weekEndDay) return;
            const key = this.toYmd(d);
            if (byDay.has(key)) byDay.get(key).events.push(evt);
        });

        container.innerHTML = '';
        // The week cards render the SAME days the table above them renders - Product owner
        // decision of 2026-09-20, adopting the weekend rule here too. Until then the cards
        // showed Mon-Sun unconditionally while the grid and the table hid empty weekend days,
        // so one screen offered a Saturday card that the two beside it had already decided was
        // not worth a column.
        //
        // `activeDays` is the decision computeActiveDays() already made for the header and the
        // table, passed in rather than recomputed. That is deliberate: a second copy of this
        // rule is exactly what produced F-011 and F-013, where one copy kept a UTC date parse
        // after the others were corrected. A rule that cannot disagree with itself is the only
        // kind that stays fixed.
        //
        // Omitting the argument renders all seven days, which is what a direct caller with no
        // week context should get.
        const cardDays = (activeDays && activeDays.length)
            ? activeDays.map(day => day.offset)
            : days.map((_, i) => i);

        cardDays.forEach(i => {
            const label = days[i];
            const d = new Date(weekStart);
            d.setDate(d.getDate() + i);
            const info = byDay.get(this.toYmd(d)) || { date: d, events: [] };
            const count = info.events.length;

            const dateStr = d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
            const fullStr = d.toLocaleDateString('en-IN', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });

            const col = document.createElement('div');
            col.className = 'col-12 col-md-6 col-xl-4';
            col.setAttribute('role', 'listitem');
            col.innerHTML = `
                <div class="week-day-card" tabindex="0" aria-label="${label} ${fullStr}, ${count} event${count!==1?'s':''}">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="fw-bold text-dark">${label} <span class="text-muted">${dateStr}</span></div>
                        <span class="badge bg-primary-subtle text-primary">${count} event${count!==1?'s':''}</span>
                    </div>
                    <div class="week-day-events">
                        ${info.events.slice(0, 3).map(evt => {
                            const title = evt.title || evt.extendedProps?.topic || '';
                            const venue = evt.extendedProps?.vanue || evt.extendedProps?.venue_name || '';
                            const faculty = evt.extendedProps?.faculty_name || '';
                            // An all-day row carries no time of day. Reading its bare
                            // "YYYY-MM-DD" through the Date constructor yields UTC midnight,
                            // which prints as "05:30 am" at IST - a time nobody entered, on a
                            // row the timetable slot beside it correctly labels "All Day".
                            const allDay = this.isAllDayEvent(evt);
                            const timeTxt = !evt.start
                                ? ''
                                : allDay
                                    ? 'All Day'
                                    : this.eventStartDateTime(evt).toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
                            const timeAria = !timeTxt ? '' : (allDay ? ', all day' : `, at ${timeTxt}`);
                            return `
                            <div class="mini-event d-flex align-items-center gap-2" role="button" tabindex="0" aria-label="${title}${timeAria}${venue?`, at ${venue}`:''}">
                                <i class="bi bi-clock text-primary" aria-hidden="true"></i>
                                <span class="mini-title text-truncate">${title}</span>
                                ${timeTxt ? `<span class="mini-time text-muted">${timeTxt}</span>` : ''}
                            </div>`;
                        }).join('')}
                        ${count > 3 ? `<a href="#" class="mini-more" aria-label="Show ${count-3} more events">+ ${count-3} more</a>` : ''}
                    </div>
                </div>
            `;
            container.appendChild(col);
        });
    }

    updateWeekRangeText(weekStart) {
        const el = document.getElementById('weekRangeText');
        if (!el) return;
        const startStr = new Date(weekStart).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
        const end = new Date(weekStart); end.setDate(end.getDate() + 6);
        const endStr = end.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
        el.innerHTML = `<i class="bi bi-calendar-week me-2" aria-hidden="true"></i>${startStr} – ${endStr}`;
    }

    /** Group events into { timeSlot: { dayName: [events] } } for the weekly timetable. */
    groupEventsByTime(events) {
        const groups = {};
        const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

        (events || []).forEach(event => {
            // Local weekday - see eventLocalDate(). Reading a bare date through the Date
            // constructor files the row under the wrong column at a negative UTC offset.
            const day = this.eventWeekday(event);
            if (isNaN(day)) return;

            // `event.start` is always truthy for a real feed row, so the old
            // `event.start ? <time> : 'All Day'` test could never reach 'All Day'; an
            // all-day row was labelled with whatever time its bare date parsed to -
            // "05:30 am" at IST.
            const time = this.isAllDayEvent(event)
                ? 'All Day'
                : this.eventStartDateTime(event).toLocaleTimeString([], {
                    hour: '2-digit',
                    minute: '2-digit'
                });

            if (!groups[time]) groups[time] = {};

            const dayName = dayNames[day];
            if (!groups[time][dayName]) {
                groups[time][dayName] = [];
            }

            groups[time][dayName].push(event);
        });

        return groups;
    }

    renderListEvent(events) {
        const arr = Array.isArray(events) ? events : [events];
        return arr.map(event => {
            // The list view receives raw feed objects (flat fields); the calendar
            // path provides FullCalendar objects (fields under extendedProps).
            // Support both shapes so a missing extendedProps never throws.
            const ep = event.extendedProps || event;
            const groupName = ep.group_name || ep.group || '';
            const title = event.title || ep.topic || '';
            const faculty = ep.faculty_name || '';
            const venue = ep.vanue || ep.venue_name || '';
            const classSession = ep.class_session || ep.class_session_debug || '';
            // An all-day row has no time of day: reading its bare "YYYY-MM-DD" through the
            // Date constructor gives UTC midnight, printed as "05:30 am" at IST. Label it the
            // way the timetable slot does rather than inventing a range from the parse.
            const isAllDay = this.isAllDayEvent(event);
            const startTime = (!isAllDay && event.start) ? this.eventStartDateTime(event).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true }) : '';
            const endTime = (!isAllDay && event.end) ? new Date(this.fixCalendarDateTimeString(event.end)).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true }) : '';
            const timeRange = isAllDay ? 'All Day' : (startTime && endTime ? `${startTime} - ${endTime}` : '');
            
            return `
                <div class="list-event-card p-2 mb-2" data-group="${groupName}">
                    ${groupName ? `<div class="group-badge">${groupName}</div>` : ''}
                    <div class="title">${title}</div>
                    <div class="meta d-flex align-items-center"><i class="material-icons me-1">class</i>${classSession}</div> <div class="meta d-flex align-items-center"><i class="material-icons me-1">place</i>${venue}</div>
                    <div class="meta d-flex align-items-center"><i class="material-icons me-1">person</i>${faculty}</div>
                    
                    <!-- Hover Tooltip -->
                    <div class="event-tooltip">
                        <div class="tooltip-title">${title}</div>
                        ${timeRange ? `
                        <div class="tooltip-row">
                            <i class="bi bi-clock"></i>
                            <span class="tooltip-label">Time:</span>
                            <span class="tooltip-value">${timeRange}</span>
                        </div>` : ''}
                        ${groupName ? `
                        <div class="tooltip-row">
                            <i class="bi bi-people"></i>
                            <span class="tooltip-label">Group:</span>
                            <span class="tooltip-value">${groupName}</span>
                        </div>` : ''}
                        ${venue ? `
                        <div class="tooltip-row">
                            <i class="bi bi-geo-alt"></i>
                            <span class="tooltip-label">Venue:</span>
                            <span class="tooltip-value">${venue}</span>
                        </div>` : ''}
                        ${faculty ? `
                        <div class="tooltip-row">
                            <i class="material-icons me-1">person</i>
                            <span class="tooltip-label">Faculty:</span>
                            <span class="tooltip-value">${faculty}</span>
                        </div>` : ''}
                        ${classSession ? `
                        <div class="tooltip-row">
                            <i class="material-icons me-1">book</i>
                            <span class="tooltip-label">Session:</span>
                            <span class="tooltip-value">${classSession}</span>
                        </div>` : ''}
                    </div>
                </div>
            `;
        }).join('');
    }

    initializeScrollIndicators() {
        // Add scroll event listeners to table cells to show/hide scroll indicators
        const cells = document.querySelectorAll('.timetable-grid td.event-cell');
        
        cells.forEach(cell => {
            // Check if cell content exceeds max height
            if (cell.scrollHeight > cell.clientHeight) {
                cell.classList.add('has-scroll');
                
                // Add scroll event listener
                cell.addEventListener('scroll', function() {
                    const isScrolledToBottom = Math.abs(this.scrollHeight - this.clientHeight - this.scrollTop) < 5;
                    
                    if (isScrolledToBottom) {
                        this.classList.add('scrolled-bottom');
                    } else {
                        this.classList.remove('scrolled-bottom');
                    }
                });
                
                // Initial check
                const isScrolledToBottom = Math.abs(cell.scrollHeight - cell.clientHeight - cell.scrollTop) < 5;
                if (isScrolledToBottom) {
                    cell.classList.add('scrolled-bottom');
                }
            } else {
                cell.classList.remove('has-scroll', 'scrolled-bottom');
            }
        });
    }

    applyBreakLunchRowStyles() {
        const rows = document.querySelectorAll('#timetableBody tr');
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            if (text.includes('break time')) row.classList.add('break-row');
            if (text.includes('lunch')) row.classList.add('lunch-row');
        });
    }

    convertTo24Hour(timeStr) {
        if (!timeStr) return '';

        const [time, modifier] = timeStr.split(' ');
        let [hours, minutes] = time.split(':');

        hours = parseInt(hours);
        if (modifier === 'PM' && hours !== 12) {
            hours += 12;
        } else if (modifier === 'AM' && hours === 12) {
            hours = 0;
        }

        return `${String(hours).padStart(2, '0')}:${minutes}`;
    }

    updateCurrentWeek() {
        // Calculate ISO week number for current date
        const today = new Date();
        const date = new Date(today.getFullYear(), today.getMonth(), today.getDate());

        // January 4th is always in week 1 (ISO 8601 standard)
        const jan4 = new Date(date.getFullYear(), 0, 4);

        // Calculate the Monday of week containing Jan 4
        const monday = new Date(jan4);
        monday.setDate(monday.getDate() - monday.getDay() + 1);

        // Calculate difference in milliseconds and convert to weeks
        const timeDiff = date - monday;
        const weekDiff = Math.floor(timeDiff / (7 * 24 * 60 * 60 * 1000));
        const weekNum = weekDiff + 1;

        // Update the week number display
        const weekElement = document.getElementById('currentWeek');
        if (weekElement) {
            weekElement.textContent = weekNum;
        }
    }

    showNotification(message, type = 'info') {
        // Remove existing notifications
        const existing = document.querySelector('.alert-notification');
        if (existing) existing.remove();

        // Create notification element
        const alert = document.createElement('div');
        alert.className = `alert alert-${type} alert-notification position-fixed`;
        alert.style.cssText = `
            top: 20px;
            right: 20px;
            z-index: 1060;
            min-width: 300px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        `;
        alert.innerHTML = `
            <div class="d-flex align-items-center">
                <i class="bi ${type === 'success' ? 'bi-check-circle' : 'bi-exclamation-triangle'} me-2"></i>
                <span>${message}</span>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `;

        document.body.appendChild(alert);

        // Auto-remove after 5 seconds
        setTimeout(() => {
            if (alert.parentNode) {
                alert.parentNode.removeChild(alert);
            }
        }, 5000);
    }

    setupAccessibility() {
        // Add keyboard navigation
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                const openModals = document.querySelectorAll('.modal.show');
                openModals.forEach(modal => {
                    bootstrap.Modal.getInstance(modal).hide();
                });
            }

            // Calendar navigation
            if (e.target.closest('.fc')) {
                switch (e.key) {
                    case 'ArrowLeft':
                        this.calendar.prev();
                        break;
                    case 'ArrowRight':
                        this.calendar.next();
                        break;
                    case 'Home':
                        this.calendar.today();
                        break;
                }
            }
        });

        // Focus trap for modals
        const modals = document.querySelectorAll('.modal');
        modals.forEach(modal => {
            modal.addEventListener('shown.bs.modal', () => {
                const focusable = modal.querySelectorAll(
                    'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
                if (focusable.length) focusable[0].focus();
            });
        });
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    console.log('DOM Content Loaded - Initializing calendar...');
    console.log('Calendar element exists:', !!document.getElementById('calendar'));
    console.log('Loading overlay exists:', !!document.getElementById('calendarLoadingOverlay'));
    initCourseFilterChoices();

    const eventModalEl = document.getElementById('eventModal');
    if (eventModalEl) {
        const syncCloseCourseFilter = () => {
            closeCourseFilterDropdown();
            requestAnimationFrame(() => closeCourseFilterDropdown());
        };
        eventModalEl.addEventListener('show.bs.modal', syncCloseCourseFilter);
        eventModalEl.addEventListener('shown.bs.modal', syncCloseCourseFilter);
        eventModalEl.addEventListener('hidden.bs.modal', () => {
            releaseCourseFilterDropdownSuppression();
        });
    }

    document.getElementById('createEventButton')?.addEventListener(
        'pointerdown',
        () => {
            closeCourseFilterDropdown();
        },
        true
    );
    
    // Absolute fallback - hide loader after 3 seconds no matter what
    setTimeout(() => {
        const overlay = document.getElementById('calendarLoadingOverlay');
        if (overlay) {
            console.log('ABSOLUTE FALLBACK: Hiding loader after 3 seconds');
            overlay.style.display = 'none';
        }
    }, 3000);
    
    try {
        window.calendarManager = new CalendarManager();
        console.log('Calendar manager initialized successfully');
    } catch (error) {
        console.error('Error initializing calendar:', error);
        console.error('Error stack:', error.stack);
        
        // Hide loading overlay and show error message
        const loadingOverlay = document.getElementById('calendarLoadingOverlay');
        if (loadingOverlay) {
            loadingOverlay.innerHTML = `
                <div class="text-center">
                    <div class="text-danger mb-3">
                        <i class="bi bi-exclamation-triangle-fill" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="text-danger">Failed to Load Calendar</h5>
                    <p class="text-muted">Please refresh the page or contact support if the problem persists.</p>
                    <p class="text-muted small">Error: ${error.message}</p>
                    <button class="btn btn-primary mt-3" onclick="location.reload()">
                        <i class="bi bi-arrow-clockwise me-2"></i>Reload Page
                    </button>
                </div>
            `;
        }
    }
});

// Add ARIA live region for announcements
const liveRegion = document.createElement('div');
liveRegion.setAttribute('aria-live', 'polite');
liveRegion.setAttribute('aria-atomic', 'true');
liveRegion.className = 'visually-hidden';
document.body.appendChild(liveRegion);
</script>

@endsection
