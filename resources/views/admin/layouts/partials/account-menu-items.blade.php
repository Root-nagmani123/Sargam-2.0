{{-- Account menu items: the header dropdown (desktop) and the ⋮ panel (phones) both
     include this, so the two can never drift — including the Edit Profile access check. --}}
<!-- User identity card -->
<li class="px-1 pt-1 pb-2">
    <div class="d-flex align-items-center gap-2 p-2 rounded-2 bg-light border">
        <span class="rounded-circle bg-white border border-primary-subtle d-flex align-items-center justify-content-center flex-shrink-0 overflow-hidden" style="width:44px; height:44px;">
            <img src="{{ get_profile_pic() }}" alt="Profile photo" class="w-100 h-100 object-fit-cover"
                onerror="this.onerror=null;this.src='{{ asset('images/dummypic.jpeg') }}';">
        </span>
        <div class="lh-sm overflow-hidden">
            <div class="fw-semibold text-dark text-truncate" style="font-size:0.9rem;">{{ trim((Auth::user()->first_name ?? '') . ' ' . (Auth::user()->last_name ?? '')) ?: (Auth::user()->name ?? 'User') }}</div>
            <div class="header-profile-role text-truncate" style="font-size:0.78rem;">{{ auth_ot_code() ? 'OT Code: ' . auth_ot_code() : (Auth::user()->getRoleNames()->implode(', ') ?: 'Employee') }}</div>
        </div>
    </div>
</li>
<li><hr class="dropdown-divider mt-1 mb-2"></li>
{{-- Rendered only for an account the gate will actually admit.

     member.profile.edit is object-level (EnsureMemberRecordAccess):
     an entitled account reaches any record, everybody else reaches
     exactly the one they can be SHOWN to own - user_category 'E'
     plus a contact-detail match, since user_id alone named a
     different person for 327 of the 1,547 credentials that resolve
     to an employee row (PR #309 F-024).

     Without this guard those accounts keep an "Edit Profile" item
     that answers 403 - a dead button that reads as a fault rather
     than as a boundary, which is the same reason the member grid's
     Action column resolves its links up front. Same method as the
     gate, so the menu and the route cannot disagree. --}}
@if (\App\Http\Middleware\EnsureMemberRecordAccess::ownedMemberPk() !== null
    || \App\Http\Middleware\EnsureMemberPiiAccess::grantsAccess())
<li>
    <a class="dropdown-item profile-dd-item d-flex align-items-center gap-3" href="{{ route('member.profile.edit', Auth::user()->user_id ?? 0) }}">
        <i class="bi bi-person-gear" aria-hidden="true"></i>
        <span>Edit Profile</span>
    </a>
</li>
@endif
<li>
    <a class="dropdown-item profile-dd-item d-flex align-items-center gap-3" href="{{ route('admin.password.change_password') }}">
        <i class="bi bi-key" aria-hidden="true"></i>
        <span>Change Password</span>
    </a>
</li>
<li>
    <a class="dropdown-item profile-dd-item d-flex align-items-center gap-3" href="{{ route('account-deletion.index') }}">
        <i class="bi bi-person-dash" aria-hidden="true"></i>
        <span>Account Deletion</span>
    </a>
</li>
<li>
    <a class="dropdown-item profile-dd-item d-flex align-items-center gap-3" href="{{ route('privacy-policy') }}">
        <i class="bi bi-file-earmark-lock" aria-hidden="true"></i>
        <span>Privacy Policy</span>
    </a>
</li>
<li>
    <a class="dropdown-item profile-dd-item d-flex align-items-center gap-3" href="{{ route('support') }}">
        <i class="bi bi-headset" aria-hidden="true"></i>
        <span>Support</span>
    </a>
</li>
<li>
    <form action="{{ route('logout') }}" method="POST" class="m-0">
        @csrf
        <button type="submit" class="dropdown-item profile-dd-item profile-dd-logout header-profile-logout-item d-flex align-items-center gap-3">
            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
            <span>Log out</span>
        </button>
    </form>
</li>
