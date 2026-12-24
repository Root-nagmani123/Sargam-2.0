{{-- BRD v1.2 K-02: the OT's House as a chip at the top right of every Club/ Society page.
     Pass $yourHouseCourse (course pk) where the page is about one course; nothing renders for
     a login that is not an OT or an OT without a House. --}}
@php
    $yourHouse = \App\Services\ClubSociety\NominationService::houseNameFor(
        auth_student_master_pk() !== null && ctype_digit((string) auth_student_master_pk()) ? (int) auth_student_master_pk() : null,
        isset($yourHouseCourse) ? (int) $yourHouseCourse : null
    );
@endphp
@if ($yourHouse)
    <div class="d-flex justify-content-end align-items-center gap-2 mb-2">
        <span class="text-body-secondary small">Your house</span>
        <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis fw-semibold px-3 py-2">{{ $yourHouse }} House</span>
    </div>
@endif
