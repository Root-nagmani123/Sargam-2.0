<?php

namespace App\Http\Controllers\Admin\Master;

use App\DataTables\Master\ClubSocietyMasterDataTable;
use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Models\ClubSocietyMaster;
use App\Support\ClubSociety\GridExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Communications → Club/ Society → Define Club/ Society.
 *
 * The grid, the Add/Edit modal and the delete action all live on the index page;
 * store() therefore serves both create and update and answers JSON for the
 * modal's AJAX submit.
 */
class ClubSocietyMasterController extends Controller
{
    use AuditsClubSocietyActions;

    /** Tables that reference a club/ society; any row there blocks its delete. */
    private const DEPENDANTS = [
        'club_society_programme_mapping'      => 'programme mappings',
        'club_society_role_programme_mapping' => 'role programme mappings',
        'nomination_drive_society'            => 'nomination drives',
        'nomination'                          => 'nominations',
        'election_drive_society'              => 'election drives',
    ];

    public function index(ClubSocietyMasterDataTable $dataTable)
    {
        return $dataTable->render('admin.master.club_society.index');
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
            'club_society_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('club_society_master', 'club_society_name')->ignore($pk, 'pk'),
            ],
        ], [
            'club_society_name.required' => 'Club/ Society name is required.',
            'club_society_name.unique'   => 'This club/ society already exists.',
        ]);

        if ($pk) {
            $clubSociety = ClubSocietyMaster::findOrFail($pk);
            $message     = 'Club/ Society updated successfully.';
        } else {
            $clubSociety = new ClubSocietyMaster();
            $message     = 'Club/ Society created successfully.';
        }

        $clubSociety->club_society_name = trim($validated['club_society_name']);

        if ($request->filled('active_inactive')) {
            $clubSociety->active_inactive = (int) $request->input('active_inactive');
        } elseif (! $clubSociety->exists) {
            $clubSociety->active_inactive = 1;
        }

        $clubSociety->save();

        $this->auditClubSociety($pk ? 'club_society.update' : 'club_society.create', [
            'club_society_master_pk' => $clubSociety->pk,
            'club_society_name'      => $clubSociety->club_society_name,
            'active_inactive'        => (int) $clubSociety->active_inactive,
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 'success', 'message' => $message]);
        }

        return redirect()->route('master.club.society.index')->with('success', $message);
    }

    public function destroy(Request $request, $id)
    {
        try {
            $clubSociety = ClubSocietyMaster::findOrFail(decrypt($id));
        } catch (\Throwable $e) {
            return $this->failure($request, 'Club/ Society not found.', 404);
        }

        // No FKs: a hard delete would silently drop this club's results and
        // officer bearers from every inner join (PR #340 F-005).
        foreach (self::DEPENDANTS as $table => $label) {
            if (DB::table($table)->where('club_society_master_pk', $clubSociety->pk)->exists()) {
                return $this->failure($request, "This club/ society is used in {$label} and cannot be deleted.", 422);
            }
        }

        $clubSociety->delete();

        $this->auditClubSociety('club_society.delete', [
            'club_society_master_pk' => $clubSociety->pk,
            'club_society_name'      => $clubSociety->club_society_name,
        ]);

        $message = 'Club/ Society deleted successfully.';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 'success', 'message' => $message]);
        }

        return redirect()->route('master.club.society.index')->with('success', $message);
    }

    /**
     * Activate / Deactivate from the grid's switch (public/admin_assets/js/custom.js
     * posts active_inactive = 1 or 2). An inactive club/ society stays on record but is
     * no longer offered in the mapping and drive pickers, which list active rows only.
     */
    public function status(Request $request, $id)
    {
        try {
            $clubSociety = ClubSocietyMaster::findOrFail(decrypt($id));
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => 'Club/ Society not found.'], 404);
        }

        $request->validate(['active_inactive' => ['required', Rule::in(['0', '1', '2'])]]);
        $clubSociety->active_inactive = (int) $request->input('active_inactive') === 1 ? 1 : 0;
        $clubSociety->save();

        $this->auditClubSociety('club_society.status', [
            'club_society_master_pk' => $clubSociety->pk,
            'active_inactive'        => (int) $clubSociety->active_inactive,
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => $clubSociety->active_inactive ? 'Club/ Society activated.' : 'Club/ Society deactivated.',
        ]);
    }

    /** Download as CSV, Excel or PDF, with the columns the grid is showing (?cols=). */
    public function export(Request $request, string $format = 'excel')
    {
        return GridExport::respond($request, $format, 'Define Club/ Society', 'ClubSociety', self::exportColumns(), ClubSocietyMaster::orderBy('pk')->get());
    }

    /** Branded print sheet: every row, the same columns as the download. */
    public function print(Request $request)
    {
        return $this->export($request, 'print');
    }

    /** Keys match data-export-key on the grid's columns (ClubSocietyMasterDataTable). */
    private static function exportColumns(): array
    {
        return [
            'sno'    => ['heading' => 'S. No.', 'class' => 'col-sno', 'value' => fn ($row, $i) => $i + 1],
            'name'   => ['heading' => 'Club/Society/Association', 'value' => fn ($row) => (string) $row->club_society_name],
            'status' => ['heading' => 'Status', 'class' => 'col-status', 'value' => fn ($row) => (int) $row->active_inactive === 1 ? 'Active' : 'Inactive'],
        ];
    }

    /** Shape an error the same way for AJAX callers and full page posts. */
    private function failure(Request $request, string $message, int $status = 422)
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 'error', 'message' => $message], $status);
        }

        return redirect()->route('master.club.society.index')->with('error', $message);
    }
}
