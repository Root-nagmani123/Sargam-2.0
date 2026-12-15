<?php

namespace App\Http\Controllers\Admin\Master;

use App\DataTables\Master\ClubSocietyRoleMasterDataTable;
use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Models\ClubSocietyRoleMaster;
use App\Support\ClubSociety\GridExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Communications -> Club/ Society -> Define Club/ Society Role.
 *
 * The grid, the Add/Edit modal and the delete action all live on the index page;
 * store() therefore serves both create and update and answers JSON for the
 * modal's AJAX submit.
 */
class ClubSocietyRoleMasterController extends Controller
{
    use AuditsClubSocietyActions;

    /** Tables that reference a role; any row there blocks its delete. */
    private const DEPENDANTS = [
        'club_society_role_programme_mapping' => 'role programme mappings',
        'nomination_drive_society_post'       => 'nomination drives',
        'nomination'                          => 'nominations',
    ];

    public function index(ClubSocietyRoleMasterDataTable $dataTable)
    {
        return $dataTable->render('admin.master.club_society_role.index');
    }

    public function store(Request $request)
    {
        // `pk` arrives encrypted from the edit button; decrypt before it is used
        // either as the unique-rule exception or as the row to update. Posting a
        // raw pk must not silently fall through to a create.
        $pk = null;
        if ($request->filled('pk')) {
            try {
                $pk = decrypt($request->input('pk'));
            } catch (\Throwable $e) {
                return $this->failure($request, 'Invalid record reference. Please reload the page and try again.');
            }
        }

        $validated = $request->validate([
            'club_society_role_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('club_society_role_master', 'club_society_role_name')->ignore($pk, 'pk'),
            ],
        ], [
            'club_society_role_name.required' => 'Club/ Society role name is required.',
            'club_society_role_name.unique'   => 'This club/ society role already exists.',
        ]);

        if ($pk) {
            $role    = ClubSocietyRoleMaster::findOrFail($pk);
            $message = 'Club/ Society role updated successfully.';
        } else {
            $role    = new ClubSocietyRoleMaster();
            $message = 'Club/ Society role created successfully.';
        }

        $role->club_society_role_name = trim($validated['club_society_role_name']);

        if ($request->filled('active_inactive')) {
            $role->active_inactive = (int) $request->input('active_inactive');
        } elseif (! $role->exists) {
            $role->active_inactive = 1;
        }

        $role->save();

        $this->auditClubSociety($pk ? 'club_society_role.update' : 'club_society_role.create', [
            'club_society_role_master_pk' => $role->pk,
            'club_society_role_name'      => $role->club_society_role_name,
            'active_inactive'             => (int) $role->active_inactive,
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 'success', 'message' => $message]);
        }

        return redirect()->route('master.club.society.role.index')->with('success', $message);
    }

    public function destroy(Request $request, $id)
    {
        try {
            $role = ClubSocietyRoleMaster::findOrFail(decrypt($id));
        } catch (\Throwable $e) {
            return $this->failure($request, 'Club/ Society role not found.', 404);
        }

        // No FKs: a hard delete would silently drop this role's posts and
        // results from every inner join (PR #340 F-005).
        foreach (self::DEPENDANTS as $table => $label) {
            if (DB::table($table)->where('club_society_role_master_pk', $role->pk)->exists()) {
                return $this->failure($request, "This role is used in {$label} and cannot be deleted.", 422);
            }
        }

        $role->delete();

        $this->auditClubSociety('club_society_role.delete', [
            'club_society_role_master_pk' => $role->pk,
            'club_society_role_name'      => $role->club_society_role_name,
        ]);

        $message = 'Club/ Society role deleted successfully.';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 'success', 'message' => $message]);
        }

        return redirect()->route('master.club.society.role.index')->with('success', $message);
    }

    /**
     * Activate / Deactivate from the grid's switch (public/admin_assets/js/custom.js
     * posts active_inactive = 1 or 2). An inactive role stays on record but is no
     * longer offered in the mapping and drive pickers, which list active rows only.
     */
    public function status(Request $request, $id)
    {
        try {
            $role = ClubSocietyRoleMaster::findOrFail(decrypt($id));
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => 'Club/ Society role not found.'], 404);
        }

        $request->validate(['active_inactive' => ['required', Rule::in(['0', '1', '2'])]]);
        $role->active_inactive = (int) $request->input('active_inactive') === 1 ? 1 : 0;
        $role->save();

        $this->auditClubSociety('club_society_role.status', [
            'club_society_role_master_pk' => $role->pk,
            'active_inactive'             => (int) $role->active_inactive,
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => $role->active_inactive ? 'Role activated.' : 'Role deactivated.',
        ]);
    }

    /** Download as CSV, Excel or PDF, with the columns the grid is showing (?cols=). */
    public function export(Request $request, string $format = 'excel')
    {
        return GridExport::respond($request, $format, 'Define Club/ Society Role', 'ClubSocietyRole', self::exportColumns(), ClubSocietyRoleMaster::orderBy('pk')->get());
    }

    /** Branded print sheet: every row, the same columns as the download. */
    public function print(Request $request)
    {
        return $this->export($request, 'print');
    }

    /** Keys match data-export-key on the grid's columns (ClubSocietyRoleMasterDataTable). */
    private static function exportColumns(): array
    {
        return [
            'sno'    => ['heading' => 'S. No.', 'class' => 'col-sno', 'value' => fn ($row, $i) => $i + 1],
            'name'   => ['heading' => 'Club/Society/Association Role', 'value' => fn ($row) => (string) $row->club_society_role_name],
            'status' => ['heading' => 'Status', 'class' => 'col-status', 'value' => fn ($row) => (int) $row->active_inactive === 1 ? 'Active' : 'Inactive'],
        ];
    }

    /** Shape an error the same way for AJAX callers and full page posts. */
    private function failure(Request $request, string $message, int $status = 422)
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 'error', 'message' => $message], $status);
        }

        return redirect()->route('master.club.society.role.index')->with('error', $message);
    }
}
