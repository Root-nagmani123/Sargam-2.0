<?php

namespace Modules\LibraryAcquisition\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Modules\LibraryAcquisition\DataTables\AcquisitionDataTable;
use Modules\LibraryAcquisition\Entities\Acquisition;

class LibraryAcquisitionController extends Controller
{
    public function index(Request $request, AcquisitionDataTable $dataTable)
    {
        if ($request->ajax()) {
            return $dataTable->employeeRequests($request);
        }

        return view('libraryacquisition::index', ['statuses' => Acquisition::statuses()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->requestRules());

        $acquisition = Acquisition::create($data + [
            'user_id' => Auth::id(),
            'created_by_user_id' => Auth::id(),
            'updated_by_user_id' => Auth::id(),
            'status' => Acquisition::STATUS_IN_PROGRESS,
        ]);

        $this->notifyManagersOfNewRequest($acquisition);

        return redirect()->route('library-acquisition.index')->with('success', 'Book acquisition request submitted.');
    }

    public function update(Request $request, Acquisition $acquisition)
    {
        abort_unless((int) $acquisition->user_id === (int) Auth::id(), 404);
        abort_unless($acquisition->status === Acquisition::STATUS_IN_PROGRESS, 403, 'Only in-progress requests can be edited.');

        $data = $request->validate($this->requestRules());

        DB::transaction(function () use ($acquisition, $data) {
            $locked = Acquisition::query()->whereKey($acquisition->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $locked->user_id === (int) Auth::id(), 404);
            abort_unless($locked->status === Acquisition::STATUS_IN_PROGRESS, 409, 'This request has already been updated and cannot be edited.');

            $locked->fill($data + ['updated_by_user_id' => Auth::id()])->save();
        });

        return redirect()->route('library-acquisition.index')->with('success', 'Book acquisition request updated.');
    }

    public function show(Acquisition $acquisition)
    {
        abort_unless((int) $acquisition->user_id === (int) Auth::id(), 404);

        return response()->json($this->details($acquisition));
    }

    public function destroy(Acquisition $acquisition)
    {
        abort_unless((int) $acquisition->user_id === (int) Auth::id(), 404);
        abort_unless($acquisition->status === Acquisition::STATUS_IN_PROGRESS, 403, 'Only in-progress requests can be deleted.');

        $deleted = Acquisition::query()
            ->whereKey($acquisition->getKey())
            ->where('user_id', Auth::id())
            ->where('status', Acquisition::STATUS_IN_PROGRESS)
            ->delete();

        abort_unless($deleted, 409, 'This request has already been updated and cannot be deleted.');

        return redirect()->route('library-acquisition.index')->with('success', 'Book acquisition request deleted.');
    }

    public function manage(Request $request, AcquisitionDataTable $dataTable)
    {
        if ($request->ajax()) {
            return $dataTable->allRequests($request);
        }

        return view('libraryacquisition::manage', [
            'statuses' => Acquisition::statuses(),
            'librarianStatuses' => Acquisition::librarianStatuses(),
            'selectedStatus' => Acquisition::STATUS_IN_PROGRESS,
        ]);
    }

    public function showForLibrarian(Acquisition $acquisition)
    {
        abort_unless(Auth::user()->can('library.manage_requests'), 403);

        $details = $this->details($acquisition);
        $requester = DB::table('user_credentials as uc')
            ->leftJoin('employee_master as e', 'e.pk', '=', 'uc.user_id')
            ->leftJoin('department_master as d', 'd.pk', '=', 'e.department_master_pk')
            ->where('uc.pk', $acquisition->created_by_user_id)
            ->first([
                'e.first_name',
                'e.middle_name',
                'e.last_name',
                'd.department_name',
            ]);

        $nameParts = $requester
            ? array_filter(array_map('trim', [
                (string) $requester->first_name,
                (string) $requester->middle_name,
                (string) $requester->last_name,
            ]), fn ($part) => $part !== '')
            : [];

        $details['requester_name'] = implode(' ', $nameParts) ?: '-';
        $details['requester_department'] = $requester->department_name ?? '-';

        return response()->json($details);
    }

    public function updateStatus(Request $request, Acquisition $acquisition)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Acquisition::librarianStatuses()))],
            'status_remark' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = Acquisition::query()
            ->whereKey($acquisition->getKey())
            ->where('status', Acquisition::STATUS_IN_PROGRESS)
            ->update([
                'status' => $data['status'],
                'status_remark' => $data['status_remark'] ?? null,
                'updated_by_user_id' => Auth::id(),
            ]);

        abort_unless($updated, 409, 'Only in-progress requests can have their status changed.');

        $this->notifyRequesterOfStatusUpdate($acquisition, $data['status']);

        return redirect()->route('library-acquisition.manage')->with('success', 'Request status updated.');
    }

    private function notifyManagersOfNewRequest(Acquisition $acquisition): void
    {
        try {
            $receiverUserIds = User::permission('library.manage_requests')
                ->pluck('user_id')
                ->filter()
                ->unique()
                ->map(fn ($userId) => (int) $userId)
                ->values()
                ->all();

            if ($receiverUserIds === []) {
                return;
            }

            $createdCount = notification()->createMultiple(
                $receiverUserIds,
                'library_acquisition',
                'ManageRequest',
                (int) $acquisition->getKey(),
                'New book acquisition request',
                "A new request has been submitted for \"{$acquisition->book_name}\"."
            );

            if ($createdCount !== count($receiverUserIds)) {
                Log::warning('Library acquisition manager notifications were not all created.', [
                    'request' => $acquisition->getKey(),
                    'requested_count' => count($receiverUserIds),
                    'created_count' => $createdCount,
                ]);
            }
        } catch (\Throwable $exception) {
            Log::warning('Library acquisition manager notification failed.', [
                'request' => $acquisition->getKey(),
                'error' => class_basename($exception),
            ]);
        }
    }

    private function notifyRequesterOfStatusUpdate(Acquisition $acquisition, string $status): void
    {
        try {
            $requesterCredentialPk = $acquisition->created_by_user_id ?? $acquisition->user_id;
            $receiverUserId = DB::table('user_credentials')
                ->where('pk', $requesterCredentialPk)
                ->value('user_id');

            if (! $receiverUserId) {
                return;
            }

            $statusLabel = Acquisition::statuses()[$status] ?? $status;
            notification()->create(
                (int) $receiverUserId,
                'library_acquisition',
                'RequestStatus',
                (int) $acquisition->getKey(),
                'Book request status updated',
                "Your request for \"{$acquisition->book_name}\" is now {$statusLabel}."
            );
        } catch (\Throwable $exception) {
            Log::warning('Library acquisition requester notification failed.', [
                'request' => $acquisition->getKey(),
                'error' => class_basename($exception),
            ]);
        }
    }

    private function requestRules(): array
    {
        return [
            'book_name' => ['required', 'string', 'max:255'],
            'author' => ['required', 'string', 'max:255'],
            'publish_year' => ['nullable', 'integer', 'min:1000', 'max:' . now()->year],
            'remark' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function details(Acquisition $acquisition): array
    {
        return [
            'book_name' => $acquisition->book_name,
            'author' => $acquisition->author,
            'publish_year' => $acquisition->publish_year,
            'status' => Acquisition::statuses()[$acquisition->status] ?? $acquisition->status,
            'remark' => $acquisition->remark,
            'status_remark' => $acquisition->status_remark,
        ];
    }
}
