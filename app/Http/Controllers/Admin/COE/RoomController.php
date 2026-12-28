<?php

namespace App\Http\Controllers\Admin\COE;

use App\DataTables\CoeRoomMasterDataTable;
use App\Http\Controllers\Admin\COE\Concerns\ExportsCoeMaster;
use App\Http\Controllers\Admin\COE\Concerns\CachesIndexPage;
use App\Http\Controllers\Controller;
use App\Models\BuildingFloorRoomMapping;
use App\Models\BuildingMaster;
use App\Models\COE\VenueSeatLayout;
use App\Models\FloorMaster;
use App\Services\COE\SeatLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * COE → Master Data → Room Master.
 *
 * The shared building_floor_room_mapping, rooms of Classroom buildings only: the
 * building must be a Classroom building_master row, the floor any floor_master
 * row (floors are universal). The room is picked from Venue Master and stored by
 * its venue_short_name in `room_name`, unique across the table; `room_type` is always
 * Classroom (the COE's only room type); `capacity` 1..9999; `laptop_count` / `scriber_count` optional,
 * each at most the capacity. Once the DBA adds faulty_laptop_count (faultyEnabled()),
 * a room also records its faulty laptops (at most its laptop count) and the grid shows
 * Available = laptop count − faulty. Status is stored as the table does: 1 active, 2 inactive.
 *
 * Seating layout (2026-12-24): Add / Edit Room take the room's own desk layout as an Excel
 * (layout_file; SeatLayout::readExcel: a desk = D or its label, L laptop desk, S scriber
 * desk, empty = no desk) that the seat maps follow. Excel only (decided: no image upload).
 * Kept on the room's venue in coe_venue_seat_layouts (layout_grid, layout_file; the file on
 * the private `local` disk under coe/room-layouts/; layout_image is left unused).
 * The desks must number the Total Capacity; L / S at most the laptop / scriber count, and
 * when the sheet has any they become the room's laptop / scriber desks. A layout is used
 * by the seating plans the room joins after the upload; plans made before keep the hall
 * they were made on (SeatLayout::gridOf()).
 */
class RoomController extends Controller
{
    use CachesIndexPage;
    use ExportsCoeMaster;

    /** Its writes change what Venue Allocation lists: mark that cached list stale. */
    public function __construct()
    {
        $this->bumpIndexCacheOnWrite(['venue_allocation']);
    }

    public function index(CoeRoomMasterDataTable $dataTable)
    {
        $master = [
            'title' => 'Room Master',
            'entity' => 'Room',
            'prefix' => 'exr',
            'colvisKey' => 'coeRoom:hiddenColumns:v3',
            'labels' => [
                'createButton' => 'Add Room',
                'createTitle' => 'Add Room',
                'editTitle' => 'Edit Room',
                'createSubmit' => 'Add Room',
                'editSubmit' => 'Update Room',
            ],
            'sno' => ['show' => true, 'label' => 'S. No.'],
            'filters' => [],
            'statusFilter' => true,
            'pinActions' => true,
            'fields' => [
                // A Venue Master venue, saved by its short name.
                ['key' => 'name', 'name' => 'room_name', 'label' => 'Room Full Name', 'column' => 'Room Full Name',
                    'type' => 'select', 'placeholder' => 'Select Room', 'required' => true,
                    'options' => $this->venueOptions()],
                ['key' => 'building', 'name' => 'building_master_pk', 'label' => 'Building Name', 'column' => 'Building',
                    'type' => 'select', 'placeholder' => 'Select Building Name', 'required' => true,
                    'options' => $this->buildingOptions(), 'inactiveOptions' => $this->inactiveBuildingOptions()],
                ['key' => 'floor', 'name' => 'floor_master_pk', 'label' => 'Floor Name', 'column' => 'Floor',
                    'type' => 'select', 'placeholder' => 'Select Floor', 'required' => true,
                    'options' => $this->floorOptions()],
                // Frozen: every COE room is a Classroom, shown read-only in the form.
                ['key' => 'type', 'name' => 'room_type', 'label' => 'Room Type', 'column' => 'Room Type',
                    'type' => 'text', 'fixed' => BuildingFloorRoomMapping::TYPE_CLASSROOM, 'required' => true],
                ['key' => 'capacity', 'name' => 'capacity', 'label' => 'Total Capacity', 'column' => 'Total Capacity',
                    'type' => 'number', 'placeholder' => 'eg. 100', 'required' => true, 'maxValue' => 9999, 'step' => 1, 'align' => 'center'],
                ['key' => 'laptops', 'name' => 'laptop_count', 'label' => 'Laptop Count', 'column' => 'Laptop Count',
                    'type' => 'number', 'placeholder' => 'eg. 5', 'maxValue' => 9999, 'step' => 1, 'align' => 'center'],
                ['key' => 'scribers', 'name' => 'scriber_count', 'label' => 'Scriber Count', 'column' => 'Scriber Count',
                    'type' => 'number', 'placeholder' => 'eg. 2', 'maxValue' => 9999, 'step' => 1, 'align' => 'center'],
            ],
            // Grid only: whether the room has its own seating layout.
            'extraColumns' => [
                ['key' => 'layout', 'name' => 'seating_layout', 'column' => 'Seating Layout', 'after' => 'scribers',
                    'computed' => true, 'orderable' => false, 'align' => 'center'],
            ],
            // Form only: the room's own desk layout, an Excel drawn like the template.
            'uploads' => [
                ['key' => 'layout_file', 'name' => 'layout_file', 'label' => 'Seating Layout (Excel)',
                    'accept' => '.xlsx,.xls',
                    'hint' => 'Each desk = D or its label (A01); L = laptop desk, S = scriber desk; desks = Total Capacity. Max 2 MB.',
                    'template' => ['url' => route('admin.coe.room.layout-template'), 'text' => 'Download Excel template'],
                    // Edit: the row's current file (data-coe-file-layout_file).
                    'current' => [['key' => 'layout_file', 'text' => 'Excel']],
                    'removeName' => 'remove_layout', 'removeLabel' => 'Remove the seating layout (the room is drawn with the standard hall again)'],
            ],
            'endpoints' => [
                'list' => route('admin.coe.room.index'),
                'export' => route('admin.coe.room.export', ['format' => '__FORMAT__']),
                'store' => route('admin.coe.room.store'),
                'destroy' => route('admin.coe.room.destroy', ['id' => '__ID__']),
                'toggle' => route('admin.coe.room.toggle-status', ['id' => '__ID__']),
            ],
        ];
        $master['formOrder'] = ['name', 'building', 'floor', 'type', 'capacity', 'laptops', 'scribers'];
        if (self::faultyEnabled()) {
            // Faulty sits after Laptop Count; Available is worked out, a grid column only.
            array_splice($master['fields'], 6, 0, [
                ['key' => 'faulty', 'name' => 'faulty_laptop_count', 'label' => 'Faulty Laptops', 'column' => 'Faulty Laptops',
                    'type' => 'number', 'placeholder' => 'eg. 1', 'maxValue' => 9999, 'step' => 1, 'align' => 'center'],
                ['key' => 'available', 'name' => 'available_laptops', 'label' => 'Available Laptops', 'column' => 'Available Laptops',
                    'computed' => true, 'align' => 'center'],
            ]);
            array_splice($master['formOrder'], 6, 0, ['faulty']);
            $master['colvisKey'] = 'coeRoom:hiddenColumns:v4';
        }

        return $dataTable->render('admin.coe.examination_term.index', ['master' => $master]);
    }

    public function store(Request $request): JsonResponse
    {
        $id = $request->filled('pk') ? decrypt($request->input('pk')) : null;

        $validated = $request->validate([
            'room_name' => [
                'required', 'string', 'max:255',
                Rule::exists('venue_master', 'venue_short_name')->where('active_inactive', 1),
                Rule::unique('building_floor_room_mapping', 'room_name')->ignore($id, 'pk'),
            ],
            'building_master_pk' => ['required', 'integer',
                Rule::exists('building_master', 'pk')->where('building_type', BuildingMaster::TYPE_CLASSROOM),
                // An inactive building only stays on a room that is already on it.
                function ($attribute, $value, $fail) use ($id) {
                    $active = BuildingMaster::whereKey($value)->where('active_inactive', 1)->exists();
                    $current = $id && (int) BuildingFloorRoomMapping::whereKey($id)->value('building_master_pk') === (int) $value;
                    if (! $active && ! $current) {
                        $fail('This building is inactive. Select an active building.');
                    }
                }],
            'floor_master_pk' => ['required', 'integer', Rule::exists('floor_master', 'pk')],
            'room_type' => ['required', Rule::in([BuildingFloorRoomMapping::TYPE_CLASSROOM])],
            'capacity' => ['required', 'integer', 'min:1', 'max:9999'],
            'laptop_count' => ['nullable', 'integer', 'min:0', 'lte:capacity'],
            'scriber_count' => ['nullable', 'integer', 'min:0', 'lte:capacity'],
            'faulty_laptop_count' => ['nullable', 'integer', 'min:0', function ($attribute, $value, $fail) use ($request) {
                $laptops = $request->input('laptop_count');
                if ($laptops === null || $laptops === '') {
                    $fail('Enter the laptop count first.');
                } elseif ((int) $value > (int) $laptops) {
                    $fail('Faulty laptops cannot be more than the laptop count.');
                }
            }],
            'active_inactive' => ['required', 'in:0,1'],
            'layout_file' => ['nullable', 'file', 'mimes:xlsx,xls', 'max:2048'],
            'remove_layout' => ['nullable', 'boolean'],
        ], [
            'layout_file.mimes' => 'Upload the seating layout as an Excel file (.xlsx or .xls).',
            'layout_file.max' => 'The seating layout file can be at most 2 MB.',
            'room_name.unique' => 'This room is already mapped.',
            'room_name.exists' => 'Select a room from Venue Master.',
            'laptop_count.lte' => 'Laptop count cannot be more than the total capacity.',
            'scriber_count.lte' => 'Scriber count cannot be more than the total capacity.',
            'building_master_pk.exists' => 'Select a Classroom building.',
        ], [
            'room_name' => 'room full name',
            'building_master_pk' => 'building',
            'floor_master_pk' => 'floor',
            'room_type' => 'room type',
            'capacity' => 'total capacity',
            'laptop_count' => 'laptop count',
            'scriber_count' => 'scriber count',
            'faulty_laptop_count' => 'faulty laptops',
        ]);

        $model = $id ? $this->classroomRoom($id) : new BuildingFloorRoomMapping();
        $layoutPlan = $this->layoutPlan($request, $validated);
        $model->room_name = trim($validated['room_name']);
        $model->building_master_pk = (int) $validated['building_master_pk'];
        $model->floor_master_pk = (int) $validated['floor_master_pk'];
        $model->room_type = BuildingFloorRoomMapping::TYPE_CLASSROOM;
        $model->capacity = (int) $validated['capacity'];
        $model->laptop_count = $validated['laptop_count'] ?? null;
        $model->scriber_count = $validated['scriber_count'] ?? null;
        if (self::faultyEnabled()) {
            $model->faulty_laptop_count = $validated['faulty_laptop_count'] ?? null;
        }
        $model->active_inactive = $validated['active_inactive'] === '1' ? 1 : 2;
        if (! $id) {
            $model->created_date = now();
        }
        $model->updated_date = now();

        $stale = DB::transaction(function () use ($model, $layoutPlan) {
            $model->save();

            return $this->saveLayout($layoutPlan);
        });
        // Replaced / removed layout files go once the save is committed.
        foreach ($stale as $path) {
            Storage::disk('local')->delete($path);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Room ' . ($id ? 'updated' : 'created') . ' successfully.',
        ]);
    }

    /**
     * What this save does to the room's seating layout, checked before anything is written.
     * Null when the layout is untouched and still fits.
     *
     * @return array{venue_id:int, layout:?VenueSeatLayout, remove:bool, grid:?array, marks:array, laptop:?array,
     *     scriber:?array, file:?UploadedFile, capacity:int}|null
     */
    private function layoutPlan(Request $request, array $validated): ?array
    {
        $file = $request->file('layout_file');
        $remove = $request->boolean('remove_layout');
        $capacity = (int) $validated['capacity'];

        $venueId = $this->venueIdFor($validated['room_name']);
        $layout = $venueId ? VenueSeatLayout::where('venue_id', $venueId)->first() : null;
        $grid = SeatLayout::decode($layout?->layout_grid);

        if (! $file && ! $remove) {
            // Untouched; the saved layout must still number the capacity.
            if ($grid && SeatLayout::deskCount($grid) !== $capacity) {
                throw ValidationException::withMessages(['capacity' => 'The room\'s seating layout has ' . SeatLayout::deskCount($grid)
                    . ' desks. Upload a seating layout with ' . $capacity . ' desks, or keep the capacity at ' . SeatLayout::deskCount($grid) . '.']);
            }

            return null;
        }
        if ($venueId === null) {
            throw ValidationException::withMessages(['layout_file' => 'This room is not in Venue Master, so no layout can be kept for it.']);
        }

        $plan = ['venue_id' => $venueId, 'layout' => $layout, 'remove' => ! $file,
            'grid' => null, 'marks' => [], 'laptop' => null, 'scriber' => null, 'file' => $file, 'capacity' => $capacity];
        if (! $file) {
            return $plan;
        }

        $read = SeatLayout::readExcel($file->getRealPath(), 'layout_file');
        $desks = SeatLayout::deskCount($read['grid']);
        $errors = [];
        if ($desks !== $capacity) {
            $errors[] = "The layout has {$desks} desks but the Total Capacity is {$capacity}. They must be the same.";
        }
        $laptops = (int) ($validated['laptop_count'] ?? 0);
        if (count($read['laptop']) > $laptops) {
            $errors[] = 'The layout marks ' . count($read['laptop']) . " laptop desks (L) but the Laptop Count is {$laptops}.";
        }
        $scribers = (int) ($validated['scriber_count'] ?? 0);
        if (count($read['scriber']) > $scribers) {
            $errors[] = 'The layout marks ' . count($read['scriber']) . " scriber desks (S) but the Scriber Count is {$scribers}.";
        }
        if ($errors) {
            throw ValidationException::withMessages(['layout_file' => implode(' ', $errors)]);
        }
        $plan['grid'] = $read['grid'];
        $plan['marks'] = $read['marks'];
        if ($read['laptop'] || $read['scriber']) {
            $plan['laptop'] = $read['laptop'];
            $plan['scriber'] = $read['scriber'];
        }

        return $plan;
    }

    /**
     * Write what layoutPlan() decided: the file on the disk, the row in coe_venue_seat_layouts.
     *
     * @return list<string> files no longer used, to delete after the commit
     */
    private function saveLayout(?array $plan): array
    {
        if ($plan === null) {
            return [];
        }
        $disk = Storage::disk('local');
        $layout = $plan['layout'] ?? VenueSeatLayout::where('venue_id', $plan['venue_id'])->lockForUpdate()->first();
        // A hall image kept from before Excel-only goes with the layout it belonged to.
        $old = array_values(array_filter([$layout?->layout_file, $layout?->layout_image]));
        $userId = auth()->id();

        if ($plan['remove']) {
            if ($layout) {
                $layout->forceFill(['layout_grid' => null, 'layout_file' => null, 'layout_image' => null,
                    'modified_by' => $userId, 'modified_date' => now()])->save();
            }
            SeatLayout::forget();

            return $old;
        }

        $stamp = now()->format('YmdHis') . '-' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
        $path = $plan['file']->storeAs('coe/room-layouts/' . $plan['venue_id'],
            "layout-{$stamp}." . strtolower($plan['file']->getClientOriginalExtension() ?: 'xlsx'), 'local');

        // Laptop / scriber desks: the sheet's L / S when it has any, else the saved ones that still fit.
        $laptop = $plan['laptop'] ?? array_values(array_filter($layout?->laptopSeatNumbers() ?? [], fn ($n) => $n <= $plan['capacity']));
        $scriber = $plan['scriber'] ?? array_values(array_filter($layout?->scriberSeatNumbers() ?? [], fn ($n) => $n <= $plan['capacity']));
        $values = ['layout_grid' => SeatLayout::encode($plan['grid'], $plan['marks']), 'layout_file' => $path, 'layout_image' => null,
            'laptop_seats' => VenueSeatLayout::normalise($laptop), 'scriber_seats' => VenueSeatLayout::normalise($scriber),
            'modified_by' => $userId, 'modified_date' => now()];

        try {
            if ($layout) {
                $layout->forceFill($values)->save();
            } else {
                VenueSeatLayout::forceCreate($values + ['venue_id' => $plan['venue_id'], 'created_by' => $userId, 'created_date' => now()]);
            }
            DB::table('venue_master')->where('venue_id', $plan['venue_id'])->update(['laptop_capacity' => count($values['laptop_seats'])]);
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }

        SeatLayout::forget();
        Log::info('COE Room Master seating layout saved', ['venue_id' => $plan['venue_id'], 'by' => $userId, 'desks' => SeatLayout::deskCount($plan['grid'])]);

        return $old;
    }

    /** The Venue Master venue a room's short name stands for (an active one first). */
    private function venueIdFor(string $roomName): ?int
    {
        $id = DB::table('venue_master')
            ->whereRaw('TRIM(venue_short_name) = ?', [trim($roomName)])
            ->orderByRaw('active_inactive = 1 DESC')->orderBy('venue_id')
            ->value('venue_id');

        return $id === null ? null : (int) $id;
    }


    /** The room's seating layout Excel, from the private disk. */
    public function layoutFile(string $id)
    {
        $room = $this->classroomRoom(decrypt($id));
        $venueId = $this->venueIdFor((string) $room->room_name);
        $path = $venueId ? VenueSeatLayout::where('venue_id', $venueId)->value('layout_file') : null;
        $disk = Storage::disk('local');
        abort_if(! $path || ! $disk->exists($path), 404);

        return $disk->download($path, trim((string) $room->room_name) . ' seating layout.' . pathinfo($path, PATHINFO_EXTENSION));
    }

    /** The blank Excel to draw a room's seating layout in. */
    public function layoutTemplate()
    {
        $book = SeatLayout::template();

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'Room_Seating_Layout_Template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function toggleStatus(Request $request, string $id): JsonResponse
    {
        $model = $this->classroomRoom(decrypt($id));
        $model->active_inactive = $request->boolean('active') ? 1 : 2;
        $model->updated_date = now();
        $model->save();

        return response()->json(['status' => 'success']);
    }

    /** Only an inactive room can be deleted. */
    public function destroy(string $id): JsonResponse
    {
        $model = $this->classroomRoom(decrypt($id));

        if ((int) $model->active_inactive === 1) {
            return response()->json(['status' => 'error', 'message' => 'An active room cannot be deleted. Deactivate it first.'], 422);
        }

        $model->delete();

        return response()->json(['status' => 'success', 'message' => 'Room deleted successfully.']);
    }

    /** A room of a Classroom building — the COE may not touch hostel rooms. */
    private function classroomRoom($id): BuildingFloorRoomMapping
    {
        return BuildingFloorRoomMapping::whereKey($id)
            ->whereHas('building', fn ($q) => $q->classroom())
            ->firstOrFail();
    }

    /**
     * Faulty laptops live in building_floor_room_mapping.faulty_laptop_count, added by
     * DBA DDL. Until the column exists Room Master has no Faulty / Available columns.
     */
    public static function faultyEnabled(): bool
    {
        static $enabled;

        return $enabled ??= \Illuminate\Support\Facades\Schema::hasColumn('building_floor_room_mapping', 'faulty_laptop_count');
    }

    /** Laptops that can be used: laptop count less the faulty ones (null without a laptop count). */
    public static function availableLaptops(object $row): ?int
    {
        return $row->laptop_count === null ? null : max(0, (int) $row->laptop_count - (int) ($row->faulty_laptop_count ?? 0));
    }

    /** Active Venue Master venues as [short name => "Name (short name)"], the short name being what is stored. */
    private function venueOptions(): array
    {
        return DB::table('venue_master')
            ->where('active_inactive', 1)
            ->whereRaw("TRIM(COALESCE(venue_short_name, '')) <> ''")
            ->orderBy('venue_name')
            ->get(['venue_name', 'venue_short_name'])
            ->mapWithKeys(fn ($v) => [trim($v->venue_short_name) => trim($v->venue_name).' ('.trim($v->venue_short_name).')'])
            ->all();
    }

    /** Active Classroom buildings, the only ones Add Room offers. [pk => name] */
    private function buildingOptions(): array
    {
        return BuildingMaster::classroom()
            ->where('active_inactive', 1)
            ->orderBy('building_name')
            ->pluck('building_name', 'pk')
            ->map(fn ($name) => trim((string) $name))
            ->all();
    }

    /** Inactive Classroom buildings a room is on; Edit shows only the room's own one. [pk => name] */
    private function inactiveBuildingOptions(): array
    {
        return BuildingMaster::classroom()
            ->where('active_inactive', '!=', 1)
            ->whereIn('pk', BuildingFloorRoomMapping::select('building_master_pk'))
            ->orderBy('building_name')
            ->pluck('building_name', 'pk')
            ->map(fn ($name) => trim((string) $name) . ' (Inactive)')
            ->all();
    }

    /** Every active floor, plus any inactive one a Classroom room is on. [pk => name] */
    private function floorOptions(): array
    {
        $used = CoeRoomMasterDataTable::classroomRooms(BuildingFloorRoomMapping::query())
            ->pluck('building_floor_room_mapping.floor_master_pk');

        return FloorMaster::where('active_inactive', 1)
            ->orWhereIn('pk', $used)
            ->orderBy('pk')
            ->pluck('floor_name', 'pk')
            ->map(fn ($name) => trim((string) $name))
            ->all();
    }

    /** CSV / Excel / PDF / Print of the grid as filtered on screen (ExportsCoeMaster). */
    public function export(Request $request, string $format)
    {
        return $this->exportCoeMaster(
            $request,
            $format,
            // As a subquery, so the status filter's active_inactive is the room's (building_master has one too).
            BuildingFloorRoomMapping::query()
                ->fromSub(CoeRoomMasterDataTable::classroomRooms(BuildingFloorRoomMapping::query()), 'r')
                ->orderBy('building_name')->orderBy('floor_master_pk')->orderBy('room_name'),
            [
                'sno' => $this->coeSnoColumn(),
                'name' => ['heading' => 'Room Full Name', 'width' => '18%', 'align' => 'left', 'value' => fn ($row) => CoeRoomMasterDataTable::roomFullName($row)],
                'building' => ['heading' => 'Building', 'width' => '20%', 'align' => 'left', 'value' => fn ($row) => trim((string) $row->building_name)],
                'floor' => ['heading' => 'Floor', 'width' => '10%', 'align' => 'center', 'value' => fn ($row) => trim((string) $row->floor_name)],
                'type' => ['heading' => 'Room Type', 'width' => '16%', 'align' => 'left', 'value' => fn ($row) => (string) $row->room_type],
                'capacity' => ['heading' => 'Total Capacity', 'width' => '10%', 'align' => 'center', 'value' => fn ($row) => (string) ($row->capacity ?? '')],
                'laptops' => ['heading' => 'Laptop Count', 'width' => '8%', 'align' => 'center', 'value' => fn ($row) => (string) ($row->laptop_count ?? '')],
                'scribers' => ['heading' => 'Scriber Count', 'width' => '8%', 'align' => 'center', 'value' => fn ($row) => (string) ($row->scriber_count ?? '')],
                'layout' => ['heading' => 'Seating Layout', 'width' => '8%', 'align' => 'center', 'value' => fn ($row) => $row->layout_file ? 'Uploaded' : 'Standard'],
            ] + (self::faultyEnabled() ? [
                'faulty' => ['heading' => 'Faulty Laptops', 'width' => '8%', 'align' => 'center', 'value' => fn ($row) => (string) ($row->faulty_laptop_count ?? '')],
                'available' => ['heading' => 'Available Laptops', 'width' => '8%', 'align' => 'center', 'value' => fn ($row) => (string) (self::availableLaptops($row) ?? '')],
            ] : []) + [
                'status' => $this->coeStatusColumn(),
            ],
            fn ($query, string $term) => $query->where(fn ($q) => $q
                ->where('room_name', 'like', '%' . $term . '%')
                ->orWhere('room_full_name', 'like', '%' . $term . '%')
                ->orWhere('building_name', 'like', '%' . $term . '%')
                ->orWhere('room_type', 'like', '%' . $term . '%')),
            'Room Master',
            'RoomMaster'
        );
    }
}
