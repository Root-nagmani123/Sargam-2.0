<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Controller;
use App\Models\COE\LaptopResponse;
use App\Models\COE\ScriberMaster;
use App\Models\EmployeeMaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * COE → Master Data → Scriber's Master.
 *
 * The list the OT Laptop Status dialog's Primary / Secondary Scriber dropdowns read.
 *
 * The grid is client-side (CoeGrid), like OT Laptop Status: index() renders every row
 * for the scope and the browser filters, sorts and pages them. Add / Edit / Delete are
 * AJAX calls answered in JSON; the page reloads only after the server says it worked.
 *
 * Scriber Name is picked from the Active employees (employee_master); phone and email are
 * pre-filled from the employee and stay editable, as many employee records have no usable
 * number. The name is copied onto the scriber: no link to the employee is stored.
 *
 * Two scopes, each its own URL, split on the scriber's status:
 *   ?scope=active    Active scribers (default)
 *   ?scope=archived  Inactive scribers
 */
class ScriberMasterController extends Controller
{
    public const SCOPES = ['active', 'archived'];

    /** Posted as employee_pk by an edit that keeps the scriber's saved name. */
    public const KEEP_NAME = 'saved';

    public function index(Request $request)
    {
        $scope = $this->resolveScope($request);

        $rows = ScriberMaster::query()
            ->where('active_inactive', $scope === 'archived' ? 0 : 1)
            ->orderBy('scriber_name')
            ->get()
            ->map(fn (ScriberMaster $s) => [
                'id' => (int) $s->pk,
                'name' => $s->scriber_name,
                'phone' => $s->phone_number,
                'email' => $s->email,
                'role' => (int) $s->scriber_role,
                'role_label' => ScriberMaster::roleLabel($s->scriber_role),
                'remarks' => $s->remarks,
                'active' => (bool) $s->active_inactive,
            ]);

        return view('admin.coe.scriber_master.index', [
            'scope' => $scope,
            'rows' => $rows,
            'roles' => ScriberMaster::roles(),
            'employees' => $this->employees(),
        ]);
    }

    /**
     * Add Scriber / Edit — one endpoint; a `pk` in the body makes it an edit.
     *
     * Validation failures come back as Laravel's 422 JSON, keyed by the field names the
     * dialog posts, so the browser can put each message under its own control.
     */
    public function store(Request $request): JsonResponse
    {
        $id = $request->filled('pk') ? (int) $request->input('pk') : null;
        $existing = $id ? ScriberMaster::find($id) : null;

        if ($id && $existing === null) {
            return response()->json(['message' => 'That scriber no longer exists.'], 404);
        }

        // An edit may keep its saved name: scribers added before the dropdown, or an
        // employee who is no longer Active.
        $names = $this->employees()->pluck('name', 'pk')->all();
        if ($existing) {
            $names[self::KEEP_NAME] = $existing->scriber_name;
        }

        $validated = $request->validate([
            'employee_pk' => ['required', Rule::in(array_map('strval', array_keys($names)))],
            'phone_number' => ['required', 'regex:/^[0-9]{10}$/'],
            'email' => ['required', 'email', 'max:150', Rule::unique('coe_scriber_master', 'email')->ignore($id, 'pk')],
            'scriber_role' => ['required', Rule::in(array_map('strval', array_keys(ScriberMaster::roles())))],
            'remarks' => ['nullable', 'string', 'max:500'],
            'active_inactive' => ['required', Rule::in(['0', '1'])],
        ], [
            'employee_pk.required' => 'Please select the scriber name.',
            'employee_pk.in' => 'Select a scriber name from the list.',
            'phone_number.required' => 'Please enter the phone number.',
            'phone_number.regex' => 'The phone number must be 10 digits.',
            'email.required' => 'Please enter the email ID.',
            'email.email' => 'Please enter a valid email ID.',
            'email.unique' => 'A scriber with this email ID already exists.',
            'scriber_role.required' => 'Please select the scriber role.',
        ]);

        // A role change would leave the scriber in a slot of the other kind on every OT
        // they are assigned to, which the dropdowns could then never show again.
        if ($existing && (int) $existing->scriber_role !== (int) $validated['scriber_role']) {
            $assigned = $this->assignmentCount($existing->pk);
            if ($assigned > 0) {
                $message = 'This scriber is assigned to ' . $assigned . ' OT(s); unassign them before changing the role.';

                return response()->json(['message' => $message, 'errors' => ['scriber_role' => [$message]]], 422);
            }
        }

        $scriber = $existing ?? new ScriberMaster();
        $now = now();
        $remarks = trim((string) ($validated['remarks'] ?? ''));

        $scriber->fill([
            'scriber_name' => $names[$validated['employee_pk']],
            'phone_number' => $validated['phone_number'],
            'email' => strtolower(trim($validated['email'])),
            'scriber_role' => (int) $validated['scriber_role'],
            'remarks' => $remarks === '' ? null : $remarks,
            'active_inactive' => (int) $validated['active_inactive'],
        ]);
        if (! $scriber->exists) {
            $scriber->created_by = Auth::id();
            $scriber->created_date = $now;
        }
        $scriber->modified_by = Auth::id();
        $scriber->modified_date = $now;
        $scriber->save();

        return response()->json(['message' => $existing ? 'Scriber updated.' : 'Scriber added.']);
    }

    /**
     * Delete one scriber — refused while any OT is assigned to them. The foreign keys
     * would refuse it anyway; this says why, and points to Inactive instead.
     */
    public function destroy(int $scriber): JsonResponse
    {
        $record = ScriberMaster::find($scriber);
        if ($record === null) {
            return response()->json(['message' => 'That scriber no longer exists.'], 404);
        }

        $assigned = $this->assignmentCount($record->pk);
        if ($assigned > 0) {
            return response()->json([
                'message' => 'This scriber is assigned to ' . $assigned . ' OT(s) and cannot be deleted. Set the status to Inactive instead.',
            ], 422);
        }

        $record->delete();

        return response()->json(['message' => 'Scriber deleted.']);
    }

    /**
     * Active employees for the Scriber Name dropdown, A–Z. A phone that is not 10 digits
     * or an email that is not valid is sent blank, so the dialog asks for it.
     *
     * @return Collection<int, array{pk: int, name: string, designation: string, phone: string, email: string}>
     */
    private function employees(): Collection
    {
        return EmployeeMaster::query()
            ->from('employee_master as e')
            ->leftJoin('designation_master as d', 'd.pk', '=', 'e.designation_master_pk')
            ->where('e.status', 1)
            ->toBase()
            ->get(['e.pk', 'e.first_name', 'e.middle_name', 'e.last_name', 'e.mobile', 'e.email', 'e.officalemail', 'd.designation_name'])
            ->map(function ($e) {
                $emails = array_filter(
                    array_map(fn ($email) => strtolower(trim((string) $email)), [$e->email, $e->officalemail]),
                    fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
                );
                $phone = trim((string) $e->mobile);

                return [
                    'pk' => (int) $e->pk,
                    'name' => implode(' ', array_filter(array_map(
                        fn ($part) => trim((string) $part), [$e->first_name, $e->middle_name, $e->last_name]
                    ), 'strlen')),
                    'designation' => trim((string) $e->designation_name),
                    'phone' => preg_match('/^[0-9]{10}$/', $phone) ? $phone : '',
                    'email' => (string) (reset($emails) ?: ''),
                ];
            })
            ->filter(fn (array $e) => $e['name'] !== '')
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    private function assignmentCount(int $scriberPk): int
    {
        return LaptopResponse::where('primary_scriber_pk', $scriberPk)
            ->orWhere('secondary_scriber_pk', $scriberPk)
            ->count();
    }

    private function resolveScope(Request $request): string
    {
        $scope = $request->query('scope');

        return in_array($scope, self::SCOPES, true) ? $scope : 'active';
    }
}
