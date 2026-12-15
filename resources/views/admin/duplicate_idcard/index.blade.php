@extends('admin.layouts.master')
@section('title', 'Request For Duplicate ID Card')
@section('content')
<div class="container-fluid">
    <x-breadcrum title="Request For Duplicate ID Card">
        <a href="{{ route('admin.duplicate_idcard.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add New Duplicate ID Card</span>
        </a>
    </x-breadcrum>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-end gap-3 mb-4 programme-dt-toolbar">
                {{-- Server-side search: a GET form, carrying per_page so a search keeps the page size. --}}
                <form method="GET" class="programme-dt-search ms-lg-auto" role="search">
                    <input type="hidden" name="per_page" value="{{ request('per_page',10) }}">
                    <div class="dataTables_filter">
                        <label class="mb-0">
                            <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search within table" aria-label="Search within table">
                        </label>
                    </div>
                </form>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table text-nowrap" data-sargam-dt-ui="false">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Employee Name</th>
                                <th scope="col">Designation</th>
                                <th scope="col">Department</th>
                                <th scope="col">ID Card No</th>
                                <th scope="col">Date Of Birth</th>
                                <th scope="col">Blood Group</th>
                                <th scope="col">Contact No.</th>
                                <th scope="col">Reason</th>
                                <th scope="col">Employee Type</th>
                                <th scope="col">Employee Photo</th>
                                <th scope="col">Document (If Any)</th>
                                <th scope="col">Valid From</th>
                                <th scope="col">Valid To</th>
                                <th scope="col">Status</th>
                                <th scope="col">Request Date</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($requests as $idx => $r)
                                @php
                                    $statusVariant = str_starts_with((string) $r->status_label, 'Rejected') ? 'danger'
                                        : (str_starts_with((string) $r->status_label, 'Approved') ? 'success' : 'warning');
                                @endphp
                                <tr>
                                    <td>{{ ($requests->currentPage()-1)*$requests->perPage() + $idx + 1 }}</td>
                                    <td>{{ $r->employee_name }}</td>
                                    <td>{{ $r->designation }}</td>
                                    <td>{{ $r->department }}</td>
                                    <td>{{ $r->id_card_no }}</td>
                                    <td>{{ $r->employee_dob ? \Carbon\Carbon::parse($r->employee_dob)->format('d-m-Y') : '--' }}</td>
                                    <td>{{ $r->blood_group }}</td>
                                    <td>{{ $r->mobile_no }}</td>
                                    <td>{{ $r->card_reason }}</td>
                                    <td>{{ $r->employee_type }}</td>
                                    <td>
                                        @php
                                            $p = $r->photo_path;
                                            if ($p && strpos($p,'/') === false) { $p = 'idcard/photos/'.$p; }
                                            $photoExists = $p && \Storage::disk('public')->exists($p);
                                        @endphp
                                        @if($photoExists)
                                            <a href="{{ asset('storage/'.$p) }}" target="_blank" rel="noopener">Download</a>
                                        @else
                                            --
                                        @endif
                                    </td>
                                    <td>
                                        @php
                                            $d = $r->doc_path;
                                            if ($d && strpos($d,'/') === false) { $d = 'idcard/dup_docs/'.$d; }
                                            $docExists = $d && \Storage::disk('public')->exists($d);
                                        @endphp
                                        @if($docExists)
                                            <a href="{{ asset('storage/'.$d) }}" target="_blank" rel="noopener">Download</a>
                                        @else
                                            --
                                        @endif
                                    </td>
                                    <td>{{ $r->valid_from ? \Carbon\Carbon::parse($r->valid_from)->format('d-m-Y') : '--' }}</td>
                                    <td>{{ $r->valid_to ? \Carbon\Carbon::parse($r->valid_to)->format('d-m-Y') : '--' }}</td>
                                    <td><span class="ds-status ds-status--{{ $statusVariant }}">{{ $r->status_label }}</span></td>
                                    <td>{{ $r->request_date ? \Carbon\Carbon::parse($r->request_date)->format('d-m-Y') : '--' }}</td>
                                    <td>
                                        @if(!empty($r->user_may_edit))
                                            <div class="ds-act-group" role="group" aria-label="Row actions">
                                                <a href="{{ route('admin.duplicate_idcard.edit', $r->id) }}" class="ds-act ds-act--edit">
                                                    <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                    <span class="ds-act__label">Edit</span>
                                                </a>
                                                <form action="{{ route('admin.duplicate_idcard.destroy', $r->id) }}" method="POST" class="ds-act-form"
                                                      onsubmit="return confirm('Delete this duplicate ID card request? This cannot be undone.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ds-act ds-act--del">
                                                        <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                        <span class="ds-act__label">Delete</span>
                                                    </button>
                                                </form>
                                            </div>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="17">
                                        <div class="ds-empty-state">
                                            <i class="bi bi-inbox" aria-hidden="true"></i>
                                            <p class="mb-0">No requests found.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                <div class="programme-dt-pagination">{{ $requests->links('vendor.pagination.custom') }}</div>
                <div class="programme-dt-count d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <form method="GET" class="dataTables_length">
                        @if(request('search'))
                            <input type="hidden" name="search" value="{{ request('search') }}">
                        @endif
                        <label class="mb-0">Showing
                            <select name="per_page" class="form-select form-select-sm" aria-label="Rows per page" onchange="this.form.submit()">
                                @foreach([10,25,50,100] as $n)
                                    <option value="{{ $n }}" {{ (int)request('per_page',10)===$n ? 'selected':'' }}>{{ $n }}</option>
                                @endforeach
                            </select>
                        </label>
                    </form>
                    <div class="dataTables_info">of {{ number_format($requests->total()) }} items</div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
