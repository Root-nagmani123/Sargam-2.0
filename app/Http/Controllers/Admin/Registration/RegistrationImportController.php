<?php

namespace App\Http\Controllers\Admin\Registration;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\FcRegistrationImport;
use App\Imports\PreviewImport;
use App\Models\FcRegistrationMaster;
use Illuminate\Support\Facades\Session;
use App\Exports\FcRegistrationExport;
use Barryvdh\DomPDF\Facade\Pdf;
use App\DataTables\FC\FcRegistrationMasterListDaTable;
use App\Models\CourseMaster;
use App\Models\FcRegistrationExportMaster as ModelsFcRegistrationExportMaster;
use Carbon\Carbon;
use App\Services\FC\FcRosterApplicationGuardService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;



class RegistrationImportController extends Controller
{
    public function showForm()
    {
        return view('admin.registration.fcregistration_import');
    }

    public function preview(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:,xls,csv,xlsx'
        ]);

        $path = $request->file('file')->store('temp');
        $data = Excel::toArray(new PreviewImport, storage_path('app/' . $path));

        Session::put('import_data', $data[0]);

        return view('admin.registration.fcregistration_preview', ['rows' => $data[0]]);
    }

    // public function importConfirmed()
    // {
    //     $importData = Session::get('import_data');

    //     if (!$importData) {
    //         return redirect()->back()->with('error', 'No data to import.');
    //     }

    //     foreach ($importData as $row) {
    //         FcRegistrationMaster::updateOrCreate(
    //             ['email' => $row['email']],
    //             [
    //                 'contact_no'        => $row['contact_no'] ?? null,
    //                 'display_name'      => $row['display_name'] ?? null,
    //                 'schema_id'         => $row['schema_id'] ?? null,
    //                 'first_name'        => $row['first_name'] ?? null,
    //                 'middle_name'       => $row['middle_name'] ?? null,
    //                 'last_name'         => $row['last_name'] ?? null,
    //                 'rank'              => $row['rank'] ?? null,
    //                 'exam_year'         => $row['exam_year'] ?? null,
    //                 'service_master_pk' => $row['service_master_pk'] ?? 0,
    //                 'web_auth'          => $row['web_auth'] ?? null,
    //             ]
    //         );
    //     }

    //     Session::forget('import_data');

    //     return redirect()->route('admin.registration.index')->with('success', 'Data imported successfully.');
    // }

    // public function importConfirmed()
    // {
    //     $importData = Session::get('import_data');

    //     if (!$importData) {
    //         return redirect()->back()->with('error', 'No data to import.');
    //     }

    //     foreach ($importData as $row) {
    //         if (empty($row['email'])) {
    //             continue; // skip if no email
    //         }

    //         // Find existing record by email
    //         $existing = FcRegistrationMaster::where('email', $row['email'])->first();

    //         if ($existing) {
    //             if ($existing->service_master_pk == ($row['service_master_pk'] ?? 0)) {
    //                 // ✅ Same service → update existing record
    //                 $existing->update([
    //                     'contact_no'        => $row['contact_no'] ?? null,
    //                     'display_name'      => $row['display_name'] ?? null,
    //                     'schema_id'         => $row['schema_id'] ?? null,
    //                     'first_name'        => $row['first_name'] ?? null,
    //                     'middle_name'       => $row['middle_name'] ?? null,
    //                     'last_name'         => $row['last_name'] ?? null,
    //                     'rank'              => $row['rank'] ?? null,
    //                     'exam_year'         => $row['exam_year'] ?? null,
    //                     'web_auth'          => $row['web_auth'] ?? null,
    //                 ]);
    //             } else {
    //                 // ❌ Different service → insert as NEW record
    //                 FcRegistrationMaster::create([
    //                     'email'             => $row['email'],
    //                     'contact_no'        => $row['contact_no'] ?? null,
    //                     // 'display_name'      => $row['display_name'] ?? null,
    //                     'schema_id'         => $row['schema_id'] ?? null,
    //                     'first_name'        => $row['first_name'] ?? null,
    //                     'middle_name'       => $row['middle_name'] ?? null,
    //                     'last_name'         => $row['last_name'] ?? null,
    //                     'rank'              => $row['rank'] ?? null,
    //                     'exam_year'         => $row['exam_year'] ?? null,
    //                     'service_master_pk' => $row['service_master_pk'] ?? 0,
    //                     'web_auth'          => $row['web_auth'] ?? null,
    //                 ]);
    //             }
    //         } else {
    //             // No existing record → create new one
    //             FcRegistrationMaster::create([
    //                 'email'             => $row['email'],
    //                 'contact_no'        => $row['contact_no'] ?? null,
    //                 // 'display_name'      => $row['display_name'] ?? null,
    //                 'schema_id'         => $row['schema_id'] ?? null,
    //                 'first_name'        => $row['first_name'] ?? null,
    //                 'middle_name'       => $row['middle_name'] ?? null,
    //                 'last_name'         => $row['last_name'] ?? null,
    //                 'rank'              => $row['rank'] ?? null,
    //                 'exam_year'         => $row['exam_year'] ?? null,
    //                 'service_master_pk' => $row['service_master_pk'] ?? 0,
    //                 'web_auth'          => $row['web_auth'] ?? null,
    //             ]);
    //         }
    //     }

    //     Session::forget('import_data');

    //     return redirect()->route('admin.registration.index')->with('success', 'Data imported successfully.');
    // }



    // working version

    //     public function importConfirmed()
    // {
    //     $importData = Session::get('import_data');

    //     if (!$importData) {
    //         return redirect()->back()->with('error', 'No data to import.');
    //     }

    //     foreach ($importData as $row) {
    //         // Skip if email is empty
    //         if (empty($row['email'])) {
    //             continue;
    //         }

    //         $email = $row['email'];
    //         $contactNo = $row['contact_no'] ?? null;
    //         $serviceMaster = $row['service_master_pk'] ?? 0;

    //         // 1️⃣ Check if record exists by email + contact_no
    //         $existing = FcRegistrationMaster::where('email', $email)
    //                     ->where('contact_no', $contactNo)
    //                     ->first();

    //         if ($existing) {
    //             // Update existing record
    //             $existing->update([
    //                 'display_name' => $row['display_name'] ?? null,
    //                 'schema_id'    => $row['schema_id'] ?? null,
    //                 'first_name'   => $row['first_name'] ?? null,
    //                 'middle_name'  => $row['middle_name'] ?? null,
    //                 'last_name'    => $row['last_name'] ?? null,
    //                 'rank'         => $row['rank'] ?? null,
    //                 'exam_year'    => $row['exam_year'] ?? null,
    //                 'service_master_pk' => $serviceMaster,
    //                 'web_auth'     => $row['web_auth'] ?? null,
    //             ]);
    //         } else {
    //             // 2️⃣ Check if a record exists with same email + service_master_pk
    //             $existingService = FcRegistrationMaster::where('email', $email)
    //                                 ->where('service_master_pk', $serviceMaster)
    //                                 ->first();

    //             if ($existingService) {
    //                 // Update existing record for the same service
    //                 $existingService->update([
    //                     'contact_no'  => $contactNo,
    //                     'display_name' => $row['display_name'] ?? null,
    //                     'schema_id'    => $row['schema_id'] ?? null,
    //                     'first_name'   => $row['first_name'] ?? null,
    //                     'middle_name'  => $row['middle_name'] ?? null,
    //                     'last_name'    => $row['last_name'] ?? null,
    //                     'rank'         => $row['rank'] ?? null,
    //                     'exam_year'    => $row['exam_year'] ?? null,
    //                     'web_auth'     => $row['web_auth'] ?? null,
    //                 ]);
    //             } else {
    //                 // 3️⃣ Insert as new record
    //                 FcRegistrationMaster::create([
    //                     'email'             => $email,
    //                     'contact_no'        => $contactNo,
    //                     'display_name'      => $row['display_name'] ?? null,
    //                     'schema_id'         => $row['schema_id'] ?? null,
    //                     'first_name'        => $row['first_name'] ?? null,
    //                     'middle_name'       => $row['middle_name'] ?? null,
    //                     'last_name'         => $row['last_name'] ?? null,
    //                     'rank'              => $row['rank'] ?? null,
    //                     'exam_year'         => $row['exam_year'] ?? null,
    //                     'service_master_pk' => $serviceMaster,
    //                     'web_auth'          => $row['web_auth'] ?? null,
    //                 ]);
    //             }
    //         }
    //     }

    //     // Clear session after import
    //     Session::forget('import_data');

    //     return redirect()->route('admin.registration.index')->with('success', 'Data imported successfully.');
    // }

    public function importConfirmed()
    {
        $importData = Session::get('import_data');

        if (!$importData) {
            return redirect()->back()->with('error', 'No data to import.');
        }

        foreach ($importData as $row) {
            if (empty($row['email'])) {
                continue; // skip if no email
            }

            $email = trim($row['email']);
            $contactNo = $row['contact_no'] ?? null;
            $serviceMaster = $row['service_master_pk'] ?? 0;

            // 1️⃣ Check if record exists with same email + service
            $existingSameService = FcRegistrationMaster::where('email', $email)
                ->where('service_master_pk', $serviceMaster)
                ->first();

            if ($existingSameService) {
                // ✅ Update existing record with same email & service
                $existingSameService->update($this->mapTemplate1ImportAttributes($row, $contactNo, $serviceMaster));
                continue;
            }

            // 2️⃣ Check if record exists with same email + contact_no but DIFFERENT service
            $existingDifferentService = FcRegistrationMaster::where('email', $email)
                ->where('contact_no', $contactNo)
                ->where('service_master_pk', '!=', $serviceMaster)
                ->first();

            if ($existingDifferentService) {
                // ✅ Insert new record since service changed
                FcRegistrationMaster::create(array_merge(
                    ['email' => $email, 'service_master_pk' => $serviceMaster],
                    $this->mapTemplate1ImportAttributes($row, $contactNo, $serviceMaster)
                ));
                continue;
            }

            // 3️⃣ Check if record exists with same email + contact_no (no service difference)
            $existing = FcRegistrationMaster::where('email', $email)
                ->where('contact_no', $contactNo)
                ->first();

            if ($existing) {
                // ✅ Update existing record (same contact & email)
                $existing->update($this->mapTemplate1ImportAttributes($row, $contactNo, $serviceMaster));
            } else {
                // 4️⃣ Completely new record
                FcRegistrationMaster::create(array_merge(
                    ['email' => $email, 'service_master_pk' => $serviceMaster],
                    $this->mapTemplate1ImportAttributes($row, $contactNo, $serviceMaster)
                ));
            }
        }

        Session::forget('import_data');

        return redirect()->route('admin.registration.index')->with('success', 'Data imported successfully.');
    }






    public function fc_masterindex(FcRegistrationMasterListDaTable $dataTable)
    {
        // Courses stay uncached: programmeCoursesForStatus() is scoped per role via
        // get_Role_by_course(), so a shared cache entry could leak another role's list.
        $courses = $this->programmeCoursesForStatus('active');
        $applicationTypes = [1 => 'Registration', 2 => 'Exemption'];

        // The three filter dropdowns below are global reference data, identical for
        // every admin, but were re-queried on every page view. Cached under the FC
        // lookup version so fc_flush_lookup_cache() publishes changes immediately.
        $ttl = (int) config('fc.lookup_cache_ttl', 600);

        $remember = static function (string $key, callable $fetch) use ($ttl) {
            if ($ttl <= 0) {
                return $fetch();
            }

            try {
                return Cache::remember(
                    'fc_lookup:'.DB::getDatabaseName().':v'.fc_lookup_cache_version().':'.$key,
                    $ttl,
                    $fetch
                );
            } catch (\Throwable $e) {
                return $fetch();
            }
        };

        $exemptionCategories = $remember('fcmaster_exemptions', static fn () => DB::table('fc_exemption_master')
            ->pluck('Exemption_name', 'Pk'));

        $serviceMasters = $remember('fcmaster_services', static fn () => DB::table('service_master')
            ->pluck('service_name', 'pk'));

        $years = $remember('fcmaster_exam_years', static fn () => DB::table('fc_registration_master')
            ->select(DB::raw('DISTINCT exam_year'))
            ->orderBy('exam_year', 'desc')
            ->pluck('exam_year', 'exam_year'));


        return $dataTable->render('admin.registration.fcregistrationmaster_list', [
            'courses' => $courses,
            'exemptionCategories' => $exemptionCategories,
            'applicationTypes' => $applicationTypes,
            'serviceMasters' => $serviceMasters,
            'years' => $years
        ]);
    }


    // {
    //     $registrations = FcRegistrationMaster::select('pk', 'email', 'contact_no','display_name','schema_id','first_name', 'middle_name', 'last_name', 'rank', 'exam_year','service_master_pk', 'web_auth', 'dob')->get();
    //     return view('admin.registration.fcregistrationmaster_list', compact('registrations'));
    // }
    public function fc_masteredit($id)
    {
        $registration = FcRegistrationMaster::findOrFail($id);
        $serviceMasters = \DB::table('service_master')->pluck('service_name', 'pk');

        $cadres = \DB::table('cadre_master')
            ->where('active_inactive', 1) // only active
            ->pluck('cadre_name', 'pk'); // key = pk, value = cadre_name

        $guard = app(FcRosterApplicationGuardService::class);
        $applicationTypeOptions = $guard->adminApplicationTypeOptions();
        $currentApplicationTypeLabel = $guard->applicationTypeLabel($registration->application_type);

        $exemptionCategories = \DB::table('fc_exemption_master')
            ->select('Pk', 'Exemption_name')
            ->orderBy('Exemption_name')
            ->get();

        // The roster's own generated_OT_code is never filled; user_id is the login username.
        $otCode = DB::selectOne('SELECT '.fc_report_ot_code_sql('?').' AS code', [trim((string) $registration->user_id)])->code ?? null;

        return view('admin.registration.fcregistrationmaster_edit', compact(
            'otCode',
            'registration',
            'serviceMasters',
            'cadres',
            'applicationTypeOptions',
            'currentApplicationTypeLabel',
            'exemptionCategories',
        ));
    }


    public function fc_masterupdate(Request $request, $id)
    {
        $applicationType = (int) $request->input('application_type');
        $isExemption = $applicationType === FcRosterApplicationGuardService::APPLICATION_EXEMPTION;

        $rules = [
            'email' => 'required|email',
            'contact_no' => 'required',
            'first_name' => 'required',
            'dob' => 'nullable|date',
            'display_name' => 'nullable|string|max:255',
            'schema_id' => 'nullable|string|max:255',
            'service_master_pk' => 'nullable|string|max:255',
            'exam_year' => 'nullable|string|max:255',
            'cadre_master_pk' => 'nullable|string|max:255',
            'application_type' => [
                'required',
                Rule::in([
                    FcRosterApplicationGuardService::APPLICATION_NA,
                    FcRosterApplicationGuardService::APPLICATION_REGISTRATION,
                    FcRosterApplicationGuardService::APPLICATION_EXEMPTION,
                ]),
            ],
        ];

        if ($isExemption) {
            $rules['exemption_category'] = 'required|exists:fc_exemption_master,Pk';
            $rules['exemption_doc'] = 'nullable|file|mimes:pdf,jpg,jpeg,png|max:4096';
            // Same file rules as the public exemption form's completion certificate upload.
            $rules['fc_prev_comp_doc'] = [
                'nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:5120',
                new \App\Rules\SingleFileExtension(),
                new \App\Rules\SafeUploadedDocument(['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png']),
            ];
        }

        $request->validate($rules);

        $record = FcRegistrationMaster::findOrFail($id);

        $guard = app(FcRosterApplicationGuardService::class);
        $exemptionPk = $isExemption ? (int) $request->input('exemption_category') : null;
        $statusPayload = $guard->adminApplicationTypePayload($applicationType, $exemptionPk ?: null);

        // Handle document upload
        $docPath = $record->medical_exemption_doc;
        if ($isExemption && $request->hasFile('exemption_doc') && $request->file('exemption_doc')->isValid()) {
            $docPath = $request->file('exemption_doc')->store('medical_docs', 'public');
        } elseif (!$isExemption) {
            $docPath = null;
        }

        // Foundation Course completion certificate — same handling as the medical document.
        // Only touched when the column exists (code is deployed ahead of migrations here).
        $prevFcDocValues = [];
        if (fc_schema_has_column('fc_registration_master', 'fc_Prev_comp_doc')) {
            if ($isExemption && $request->hasFile('fc_prev_comp_doc') && $request->file('fc_prev_comp_doc')->isValid()) {
                $prevFcDocValues['fc_Prev_comp_doc'] = $request->file('fc_prev_comp_doc')->store('previous_fc_docs', 'public');
            } elseif (!$isExemption) {
                $prevFcDocValues['fc_Prev_comp_doc'] = null;
            }
        }

        $record->update(array_merge(
            $request->only([
                'email',
                'contact_no',
                'first_name',
                'middle_name',
                'last_name',
                'rank',
                'exam_year',
                'web_auth',
                'dob',
                'display_name',
                'schema_id',
                'service_master_pk',
                'cadre_master_pk',
            ]),
            $statusPayload,
            ['medical_exemption_doc' => $docPath],
            $prevFcDocValues
        ));

        return redirect()->route('admin.registration.index')->with('success', 'Record updated successfully.');
    }


    public function fc_masterdestroy($id)
    {
        FcRegistrationMaster::destroy($id);
        return back()->with('success', 'Record deleted.');
    }

    /**
     * Programme (course_master) options — same rules as /programme Active / Archived tabs.
     *
     * @return \Illuminate\Support\Collection<int|string, string>
     */
    private function programmeCoursesForStatus(string $status = 'active')
    {
        $currentDate = Carbon::now()->format('Y-m-d');
        $data_course_id = get_Role_by_course();

        $query = CourseMaster::query();
        if (! empty($data_course_id)) {
            $query->whereIn('pk', $data_course_id);
        }

        if ($status === 'archive') {
            $query->where('end_date', '<', $currentDate);
        } else {
            $query->where('end_date', '>=', $currentDate);
        }

        return $query->orderBy('course_name')->pluck('course_name', 'pk');
    }

    /**
     * Apply programme course + Active/Archive scope to FC registration queries.
     */
    private function applyFcMasterCourseFilters($query, Request $request): void
    {
        if ($course = $request->input('course_name')) {
            $query->where('fc_registration_master.course_master_pk', $course);
        }

        $statusFilter = $request->input('course_status_filter', 'active');
        if ($statusFilter === 'archive') {
            $query->where('fc_registration_master.active_inactive', 0);
        } else {
            $query->where('fc_registration_master.active_inactive', 1);
        }
    }

    // Export filtered data
    public function export(Request $request)
    {
        // dd($request->all());
        $query = FcRegistrationMaster::query()
            ->leftJoin('service_master as s', 'fc_registration_master.service_master_pk', '=', 's.pk')
            ->leftJoin('fc_exemption_master as e', 'fc_registration_master.fc_exemption_master_pk', '=', 'e.Pk')
            ->leftJoin('cadre_master as c', 'fc_registration_master.cadre_master_pk', '=', 'c.pk')
            ->leftJoin('course_master as cm', 'fc_registration_master.course_master_pk', '=', 'cm.pk')
            ->select(
                'fc_registration_master.course_master_pk',
                'cm.course_name',
                'fc_registration_master.application_type',
                'fc_registration_master.fc_exemption_master_pk',
                's.service_short_name',     // optional, if you want short name
                'fc_registration_master.schema_id',
                'fc_registration_master.display_name',
                'fc_registration_master.first_name',
                'fc_registration_master.middle_name',
                'fc_registration_master.last_name',
                'fc_registration_master.email',
                'fc_registration_master.contact_no',
                'fc_registration_master.rank',
                'fc_registration_master.dob',
                'fc_registration_master.web_auth',
                'fc_registration_master.exam_year',
                'e.Exemption_name as exemption_name',
                'c.cadre_name',
                's.group_service_name as group_type',        // <-- alias here
                DB::raw('(SELECT COUNT(*) FROM fc_registration_master f2 WHERE f2.email = fc_registration_master.email) as email_count')

            );

        $this->applyFcMasterCourseFilters($query, $request);

        if ($exemption = $request->exemption_category) {
            $query->where('e.Exemption_name', $exemption);
        }

        if ($type = $request->application_type) {
            $query->where('fc_registration_master.application_type', $type);
        }

        if ($service = $request->service_master) {
            $query->where('fc_registration_master.service_master_pk', $service);
        }
        if ($year = $request->year) {
            $query->where('fc_registration_master.exam_year', $year);
        }
        if ($group = $request->group_type) {
            $query->where('s.group_service_name', $group);
        }

        // ✅ Show only duplicates if the flag is set
        if ($request->show_duplicates == 1) {
            $query->havingRaw('email_count > 1');
        }

        $registrations = $query->get();

        $format = $request->format;

        if ($format === 'xlsx') {
            return Excel::download(new FcRegistrationExport($registrations), 'fc-registrations.xlsx');
        } elseif ($format === 'csv') {
            return Excel::download(new FcRegistrationExport($registrations), 'fc-registrations.csv');
        } elseif ($format === 'pdf') {
            $pdf = Pdf::loadView('admin.forms.export.fcregistrationmaster_pdf', compact('registrations'))
                ->setPaper('a4', 'landscape');
            return $pdf->download('fc-registrations.pdf');
        }

        return redirect()->back()->with('error', 'Invalid format selected.');
    }

    /**
     * Template1 (Bulk Upload) column mapping → fc_registration_master.
     */
    private function mapTemplate1ImportAttributes(array $row, ?string $contactNo, $serviceMaster): array
    {
        $courseMasterPk = $row['course_master_pk'] ?? null;
        if ($courseMasterPk === '' || $courseMasterPk === null) {
            $courseMasterPk = null;
        } else {
            $courseMasterPk = (int) $courseMasterPk;
        }

        $phValue = $row['ph_value'] ?? null;
        if ($phValue === '' || $phValue === null || ! is_numeric($phValue)) {
            $phValue = null;
        } else {
            $phValue = (float) $phValue;
        }

        return [
            'contact_no'        => $contactNo,
            'display_name'      => $row['display_name'] ?? null,
            'schema_id'         => $row['schema_id'] ?? null,
            'first_name'        => $row['first_name'] ?? null,
            'middle_name'       => $row['middle_name'] ?? null,
            'last_name'         => $row['last_name'] ?? null,
            'rank'              => $row['rank'] ?? null,
            'exam_year'         => $row['exam_year'] ?? null,
            'service_master_pk' => $serviceMaster,
            'course_master_pk'  => $courseMasterPk,
            'web_auth'          => $row['web_auth'] ?? null,
            'ph_value'          => $phValue,
        ];
    }

    // Download FC Registration Template
public function downloadFcRegistrationTemplate(): StreamedResponse
{
    // Updated columns
    $headers = [
        'email',
        'contact_no',
        'display_name',
        'schema_id',
        'first_name',
        'middle_name',
        'last_name',
        'rank',
        'exam_year',
        'service_master_pk',
        'course_master_pk',
        'web_auth',
        'ph_value',
    ];

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray($headers, NULL, 'A1');

    $lastColumn = $sheet->getHighestColumn();
    $lastRow    = $sheet->getHighestRow();

    // Apply border + alignment
    $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->applyFromArray([
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['argb' => 'FF000000'],
            ],
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
        ],
    ]);

    // Header row style
    $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => 'FFCC00'],
        ],
    ]);

    // Auto-size columns
    foreach (range('A', $lastColumn) as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    $writer = new Xlsx($spreadsheet);

    return response()->streamDownload(function () use ($writer) {
        $writer->save('php://output');
    }, 'fc_registration_template.xlsx');
}

    // Download Excel Template
    public function downloadTemplate(): StreamedResponse
    {
        $headers = [
            'display_name',
            'contact_no',
            'rank',
            'generated_OT_code',
            'service_master_pk',
            'cadre_master_pk'
        ];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headers, NULL, 'A1');

        $lastColumn = $sheet->getHighestColumn();
        $lastRow    = $sheet->getHighestRow();

        // Apply border + alignment
        $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FF000000'],
                ],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        // Header row style
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FFCC00'],
            ],
        ]);

        // Auto-size columns
        foreach (range('A', $lastColumn) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'fc_registration_template.xlsx');
    }


    // preview and confirm upload
    public function previewUpload(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,csv,xls|max:2048',
        ]);

        $rows = Excel::toCollection(new FcRegistrationImport, $request->file('file'))->first();

        $previewData = collect($rows)->map(function ($row) {
            $display_name = trim($row['display_name'] ?? '');
            $rank         = trim($row['rank'] ?? '');
            $contact_no   = trim($row['contact_no'] ?? '');
            $generated_ot_code = trim($row['generated_ot_code'] ?? '');
            $service_master_pk = trim($row['service_master_pk'] ?? '');
            $cadre_master_pk   = trim($row['cadre_master_pk'] ?? '');

            $exists = FcRegistrationMaster::where([
                ['display_name', $display_name],
                ['rank', $rank],
                ['contact_no', $contact_no],
            ])->exists();

            return [
                'display_name'      => $display_name,
                'contact_no'        => $contact_no,
                'rank'              => $rank,
                'generated_OT_code' => $generated_ot_code,
                'service_master_pk' => $service_master_pk,
                'cadre_master_pk'   => $cadre_master_pk,
                'exists'            => $exists ? 'Update' : 'Not Found',
            ];
        });

        return view('admin.registration.fclist_preview', compact('previewData'));
    }


    public function confirmUpload(Request $request)
    {
        $data = json_decode($request->data, true);

        foreach ($data as $row) {
            $display_name = trim($row['display_name'] ?? '');
            $rank         = trim($row['rank'] ?? '');
            $contact_no   = trim($row['contact_no'] ?? '');
            $generated_ot_code = trim($row['generated_OT_code'] ?? '');
            $service_master_pk = trim($row['service_master_pk'] ?? '');
            $cadre_master_pk   = trim($row['cadre_master_pk'] ?? '');

            if (!$display_name || !$contact_no) continue; // skip invalid

            // Only update if record exists based on display_name + rank + contact_no
            $existing = FcRegistrationMaster::where([
                ['display_name', $display_name],
                ['rank', $rank],
                ['contact_no', $contact_no],
            ])->first();

            if ($existing) {
                FcRegistrationMaster::where('pk', $existing->pk)->update([
                    'generated_OT_code' => $generated_ot_code ?: $existing->generated_OT_code,
                    'service_master_pk' => $service_master_pk ?: $existing->service_master_pk,
                    'cadre_master_pk'   => $cadre_master_pk ?: $existing->cadre_master_pk,
                ]);
            }
            // Skip if not exists
        }

        return redirect()->route('admin.registration.index')
            ->with('success', 'Bulk update completed successfully!');
    }


    public function deactivateFiltered(Request $request)
    {
        $query = FcRegistrationMaster::query()
            ->leftJoin('service_master as s', 'fc_registration_master.service_master_pk', '=', 's.pk');

        // Always filter only for Group Type B
        $query->where('s.group_service_name', 'B');

        // Only deactivate active records
        $updated = $query->where('fc_registration_master.active_inactive', 1)
            ->update(['fc_registration_master.active_inactive' => 0]);

        return redirect()->back()->with('success', "$updated record(s) deactivated successfully.");
    }
}
