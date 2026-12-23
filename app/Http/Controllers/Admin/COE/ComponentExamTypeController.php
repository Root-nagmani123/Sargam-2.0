<?php

namespace App\Http\Controllers\Admin\COE;

use App\DataTables\ComponentExamTypeMasterDataTable;
use App\Http\Controllers\Admin\COE\Concerns\ExportsCoeMaster;
use App\Http\Controllers\Admin\COE\Concerns\RendersSimpleMaster;
use App\Http\Controllers\Controller;
use App\Models\COE\ComponentExamType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * COE → Master Data → Component Exam Type Master (2026-12-23): the Exam Type a drive's
 * component takes on the faculty setup (MCQs, Descriptive, …), independent of its Exam Mode.
 * Same shared master page as Examination Type / Term. A component keeps the type's name, so a
 * rename is carried to `examination_drive_component_maps.exam_type`; MCQs drives the answer key
 * and invigilator rules (ComponentExamType) and cannot be renamed.
 */
class ComponentExamTypeController extends Controller
{
    use RendersSimpleMaster;
    use ExportsCoeMaster;

    public function index(ComponentExamTypeMasterDataTable $dataTable)
    {
        $master = [
            'title' => 'Component Exam Type Master',
            'entity' => 'Exam Type',
            'prefix' => 'cet',
            'colvisKey' => 'coeComponentExamType:hiddenColumns:v1',
            'labels' => [
                'createButton' => 'Create Exam Type',
                'createTitle' => 'Create Exam Type',
                'editTitle' => 'Edit Exam Type',
                'createSubmit' => 'Create',
                'editSubmit' => 'Update',
            ],
            'sno' => ['show' => true, 'label' => 'S. No.'],
            'filters' => [],
            'statusFilter' => true,
            'pinActions' => true,
            'fields' => [
                $this->nameField('exam_type_name', 'Exam Type', 'eg. MCQs'),
            ],
            'endpoints' => [
                'list' => route('admin.coe.component-exam-type.index'),
                'export' => route('admin.coe.component-exam-type.export', ['format' => '__FORMAT__']),
                'store' => route('admin.coe.component-exam-type.store'),
                'destroy' => route('admin.coe.component-exam-type.destroy', ['id' => '__ID__']),
                'toggle' => route('admin.coe.component-exam-type.toggle-status', ['id' => '__ID__']),
            ],
        ];
        $master['formOrder'] = array_column($master['fields'], 'key');

        return $dataTable->render('admin.coe.examination_term.index', ['master' => $master]);
    }

    public function store(Request $request): JsonResponse
    {
        $id = $request->filled('pk') ? decrypt($request->input('pk')) : null;

        $validated = $request->validate([
            'exam_type_name' => [
                'required', 'string', 'max:100',
                Rule::unique('coe_component_exam_type_master', 'exam_type_name')->ignore($id, 'pk'),
            ],
            'active_inactive' => ['required', 'in:0,1'],
        ]);
        $name = trim($validated['exam_type_name']);

        $model = $id ? ComponentExamType::findOrFail($id) : new ComponentExamType();
        $oldName = $id ? trim((string) $model->exam_type_name) : null;
        if ($oldName === ComponentExamType::MCQS && $name !== $oldName) {
            return response()->json(['status' => 'error', 'message' => 'MCQs cannot be renamed: the answer key and the invigilator rules depend on it.'], 422);
        }

        DB::transaction(function () use ($model, $id, $name, $oldName, $validated) {
            $model->exam_type_name = $name;
            $model->active_inactive = $validated['active_inactive'];
            if (! $id) {
                $model->created_date = now();
            }
            $model->modified_date = now();
            $model->save();

            // Components keep the name: a rename follows on them.
            if ($oldName !== null && $oldName !== $name) {
                DB::table('examination_drive_component_maps')->where('exam_type', $oldName)->update(['exam_type' => $name]);
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Exam type ' . ($id ? 'updated' : 'created') . ' successfully.',
            'row' => [
                'pk' => encrypt($model->pk),
                'values' => ['name' => $model->exam_type_name],
                'active' => (bool) $model->active_inactive,
            ],
        ]);
    }

    /** Inactive: no longer offered on the faculty setup; a component that has it keeps it. */
    public function toggleStatus(Request $request, string $id): JsonResponse
    {
        $model = ComponentExamType::findOrFail(decrypt($id));
        $model->active_inactive = $request->boolean('active') ? 1 : 0;
        $model->modified_date = now();
        $model->save();

        return response()->json(['status' => 'success']);
    }

    /** Only an inactive type that no component uses can be deleted. */
    public function destroy(string $id): JsonResponse
    {
        $model = ComponentExamType::findOrFail(decrypt($id));

        if ((int) $model->active_inactive === 1) {
            return response()->json(['status' => 'error', 'message' => 'An active exam type cannot be deleted. Deactivate it first.'], 422);
        }
        if ($model->exam_type_name === ComponentExamType::MCQS) {
            return response()->json(['status' => 'error', 'message' => 'MCQs cannot be deleted: the answer key and the invigilator rules depend on it.'], 422);
        }
        $used = DB::table('examination_drive_component_maps')->where('exam_type', $model->exam_type_name)->count();
        if ($used > 0) {
            return response()->json(['status' => 'error',
                'message' => "This exam type is used by {$used} examination drive component(s) and cannot be deleted."], 422);
        }

        $model->delete();

        return response()->json(['status' => 'success', 'message' => 'Exam type deleted successfully.']);
    }

    /** CSV / Excel / PDF / Print of the grid as filtered on screen (ExportsCoeMaster). */
    public function export(Request $request, string $format)
    {
        return $this->exportCoeMaster(
            $request,
            $format,
            ComponentExamType::query()->orderBy('pk'),
            [
                'sno' => $this->coeSnoColumn(),
                'name' => ['heading' => 'Exam Type', 'width' => '68%', 'align' => 'left', 'value' => fn ($row) => $row->exam_type_name],
                'status' => $this->coeStatusColumn(),
            ],
            fn ($query, string $term) => $query->where('exam_type_name', 'like', '%' . $term . '%'),
            'Component Exam Type Master',
            'ComponentExamTypeMaster'
        );
    }
}
