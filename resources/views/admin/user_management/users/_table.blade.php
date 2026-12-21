{{-- Table --}}
<div class="programme-dt-panel">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100 programme-dt-table users-table" id="zero_config_table" data-sargam-dt-ui="false">
            <thead>
                <tr>
                    <th scope="col">S. No.</th>
                    <th scope="col">User Name</th>
                    <th scope="col">OT Code</th>
                    <th scope="col">Name</th>
                    <th scope="col">Email</th>
                    <th scope="col">Contact Number</th>
                    {{-- User Type is the user_category code (Student / Employee /
                         Faculty / Admin); User Role is the Spatie role. The role
                         column used to be headed "User Type", which named the
                         wrong thing entirely. --}}
                    <th scope="col">User Type</th>
                    <th scope="col">User Role</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $index => $user)
                <tr>
                    <td>{{ $users->firstItem() + $index }}</td>
                    <td>{{ $user->user_name }}</td>
                    <td>{{ $user->ot_code ? $user->ot_code . ($user->ot_course ? ' · ' . $user->ot_course : '') : '—' }}</td>
                    <td>{{ trim($user->first_name . ' ' . $user->last_name) }}</td>
                    <td>{{ $user->email_id }}</td>
                    <td>{{ $user->mobile_no ?: '—' }}</td>
                    <td class="users-usertype">{{ \App\Http\Controllers\Admin\UserController::userTypeLabel($user->User_type ?? '') }}</td>
                    <td class="users-usertype">{{ !empty($user->roles) ? $user->roles : 'No Role' }}</td>
                    <td>
                        <div class="ds-act-group" role="group" aria-label="Row actions">
                            <a href="{{ route('admin.users.assignRole', encrypt($user->pk)) }}"
                                class="ds-act ds-act--edit"
                                aria-label="Assign role to {{ $user->user_name }}">
                                <span class="ds-act__icon"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
                                <span class="ds-act__label">Assign</span>
                            </a>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9">
                        <div class="ds-empty-state">
                            <i class="bi bi-people" aria-hidden="true"></i>
                            <p class="mb-0">No users found. Try adjusting your search or filters.</p>
                        </div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Pagination Footer (variant B — Laravel paginator; links are AJAX-intercepted
     via .users-pagination-links a, per-page via #usersPerPageFooter) --}}
@if($users->total() > 0)
<div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
    <div class="programme-dt-pagination users-pagination-links" aria-label="Users pagination">
        {{ $users->withQueryString()->links('vendor.pagination.custom') }}
    </div>
    <div class="programme-dt-count users-pagination-info d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
        <div class="dataTables_length">
            <label class="mb-0" for="usersPerPageFooter">Showing
                <select class="form-select form-select-sm users-per-page-select select2"
                        id="usersPerPageFooter" data-placeholder="Rows…" aria-label="Items per page">
                    {{-- Rendered from the controller's allow-list, never written out by
                         hand: a size offered here that the controller does not accept is
                         served as the default instead, with nothing on screen saying so.
                         See UserController::ADMIN_USERS_PER_PAGE_OPTIONS. --}}
                    @foreach(($perPageOptions ?? \App\Http\Controllers\Admin\UserController::ADMIN_USERS_PER_PAGE_OPTIONS) as $option)
                        <option value="{{ $option }}" {{ $perPage == $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="dataTables_info">of {{ number_format($users->total()) }} items</div>
    </div>
</div>
@endif
