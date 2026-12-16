<?php

namespace App\Http\Controllers\Admin;

use Auth;
use Storage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Http\Requests\FacultyRequest;
use App\Http\Requests\FacultyUpdateRequest;
use App\Models\{Country, State, City, District, FacultyMaster, FacultyQualificationMap, FacultyExperienceMap, FacultyExpertiseMaster, FacultyExpertiseMap, FacultyTypeMaster, MDOEscotDutyMap, StudentMaster, MDODutyTypeMaster};
use App\DataTables\FacultyDataTable;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Log;
use App\Models\AppellationMaster;
use App\Models\FacultyMasterHistory;

class FacultyController extends Controller
{
    use \App\Http\Controllers\Concerns\ExportsMasterGrid;

    public function index(FacultyDataTable $dataTable)
    {
        return $dataTable->render('admin.faculty.index');
    }

    public function create()
    {
        $facultyTypeList    = $this->facultyTypeOptions();
        $faculties          = FacultyExpertiseMaster::where('active_inactive', 1)->pluck('expertise_name', 'pk')->toArray();
        $country            = Country::pluck('country_name', 'pk')->toArray();
        $state              = State::pluck('state_name', 'pk')->toArray();
        $district           = District::pluck('district_name', 'pk')->toArray();
        $city               = City::pluck('city_name', 'pk')->toArray();

        $appellationMasterList = AppellationMaster::where('active_inactive', 1)
            ->pluck('appettation_name', 'pk')
            ->toArray();

        $years = [];
        for ($i = date('Y'); $i >= 1950; $i--) {
            $years[$i] = $i;
        }

        $facultySectorList = DB::table('faculty_sector_master')
            ->where('active_inactive', 1)
            ->pluck('name', 'pk')
            ->toArray();

        $serviceMasterList = \App\Models\ServiceMaster::where('active_inactive', 1)
            ->pluck('service_name', 'pk')
            ->toArray();

        return view("admin.faculty.create", compact('faculties', 'country', 'state', 'city', 'district', 'facultyTypeList', 'years', 'appellationMasterList', 'facultySectorList', 'serviceMasterList'));
    }

    /**
     * Store a newly created faculty in the database.
     * New implementation that properly handles all data storage.
     *
     * @param FacultyRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(FacultyRequest $request)
    {

        try {
            DB::beginTransaction();

            // Check for missing country
            if (empty($request->country)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Country is required.'
                ], 422);
            }

            // Step 1: Prepare Faculty Details
            $faculty_sector = is_numeric($request->current_sector) ? (int)$request->current_sector : null;
            $validSectors = DB::table('faculty_sector_master')->where('active_inactive', 1)->pluck('pk')->toArray();
            if (!in_array($faculty_sector, $validSectors)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Please select a valid sector.'
                ], 422);
            }

         $appellationName = null;
            if ($request->appellation) {
                $appellationName = AppellationMaster::where('pk', $request->appellation)->value('appettation_name');
            }

            $facultyDetails = [
                'faculty_type' => $request->facultyType,
                'appellation' => $request->appellation,
                'first_name' => $request->firstName,
                'middle_name' => $request->middlename,
                'last_name' => $request->lastname,
                'full_name' => trim(
                    ($appellationName ? $appellationName . ' ' : '') .
                    $request->firstName . ' ' .
                    ($request->middlename ? $request->middlename . ' ' : '') .
                    $request->lastname
                ),
                // Curated initials for the printed weekly timetable.
                'abbreviation' => $request->abbreviation ?: null,
                'gender' => $request->gender,
                'landline_no' => $request->landline,
                'mobile_no' => $request->mobile,
                'country_master_pk' => $request->country,
                'state_master_pk' => $request->state,
                'state_district_mapping_pk' => $request->district,
                'current_designation' => $request->current_designation,
                'current_department' => $request->current_department,
                'email_id' => $request->email,
                'alternate_email_id' => $request->alternativeEmail,
                'residence_address' => $request->residence_address,
                'permanent_address' => $request->permanent_address,
                'bank_name' => $request->bankname,
                'Account_No' => $request->accountnumber,
                'IFSC_Code' => $request->ifsccode,
                'PAN_No' => $request->pannumber,
                'faculty_sector' => $faculty_sector,
                'service_master_pk' => $request->service_master_pk ?: null,
                'faculty_pa' => $request->facultyType == '1' ? $request->faculty_pa : null, // Only save for Internal faculty type
                //'created_by' => Auth::id(),
                'created_by' => Auth::user()->user_id,  // Employee Master PK,
                //'last_update' => now(),
                'active_inactive' => 1,
            ];
            // abbreviation arrives with migration 2026_09_22_090000; until it has
            // run, writing it would fail every Faculty save.
            if (!FacultyMaster::hasAbbreviationColumn()) {
                unset($facultyDetails['abbreviation']);
            }

            // Handle City - create new city if "other_city" is provided
            if (!empty($request->other_city)) {
                $otherCity = City::create([
                    'country_master_pk' => $request->country,
                    'state_master_pk' => $request->state,
                    'district_master_pk' => $request->district,
                    'city_name' => $request->other_city,
                    'active_inactive' => 1
                ]);
                $facultyDetails['city_master_pk'] = $otherCity->pk;
            } else {
                $facultyDetails['city_master_pk'] = $request->city;
            }

            // Handle File Uploads
            if ($request->hasFile('photo')) {
                $facultyDetails['photo_uplode_path'] = $request->file('photo')->store('faculty/faculty_photos', 'public');
            }

            if ($request->hasFile('document')) {
                $facultyDetails['Doc_uplode_path'] = $request->file('document')->store('faculty/faculty_documents', 'public');
            }

            if ($request->hasFile('researchpublications')) {
                $facultyDetails['Rech_Publi_Upload_path'] = $request->file('researchpublications')->store('faculty/research_publications', 'public');
            }

            if ($request->hasFile('professionalmemberships')) {
                $facultyDetails['Professional_Memberships_doc_upload_path'] = $request->file('professionalmemberships')->store('faculty/professional_memberships', 'public');
            }

            if ($request->hasFile('recommendationdetails')) {
                $facultyDetails['Reference_Recommendation'] = $request->file('recommendationdetails')->store('faculty/recommendation_details', 'public');
            }

            // Handle Joining Date
            if ($request->joiningdate) {
                $facultyDetails['joining_date'] = Carbon::parse($request->joiningdate)->format('Y-m-d');
            }

            // Create or Update Faculty
            $isUpdate = !empty($request->faculty_id);

            if ($isUpdate) {
                $faculty = FacultyMaster::find($request->faculty_id);
                if (!$faculty) {
                    DB::rollBack();
                    return response()->json([
                        'status' => false,
                        'message' => 'Faculty not found'
                    ], 404);
                }
                $originalFacultyType = $faculty->faculty_type;

                // The Faculty edit form saves through here (custom.js posts to faculty/store
                // with faculty_id). The faculty_master_history triggers record only while this
                // flag is set; it stays on through the experience rewrite below and is cleared
                // before commit and in `finally`. Not set for a new faculty, as for Employee.
                $this->setFacultyFormHistory(true);

                $faculty->fill($facultyDetails);
                $faculty->save();
                // Regenerate faculty code if faculty type changed or code is missing
                if ($originalFacultyType != $request->facultyType || empty($faculty->faculty_code)) {
                    $this->generateFacultyCode($faculty, $request->facultyType);
                    FacultyMaster::where('pk', $faculty->pk)->update(['faculty_code' => $faculty->faculty_code]);
                }
            } else {
                $faculty = FacultyMaster::create($facultyDetails);
                $this->generateFacultyCode($faculty, $request->facultyType);
                // Directly update the faculty code in the database for new faculty
                FacultyMaster::where('pk', $faculty->pk)->update(['faculty_code' => $faculty->faculty_code]);
            }

            // Step 2: Handle Qualification Details
            if (!empty($request->degree) && is_array($request->degree)) {
                // Delete existing qualifications for update
                FacultyQualificationMap::where('faculty_master_pk', $faculty->pk)->delete();

                foreach ($request->degree as $key => $degree) {
                    // Skip empty degree entries
                    if (empty($degree)) {
                        continue;
                    }

                    $qualificationData = [
                        'Degree_name' => $degree,
                        'University_Institution_Name' => $request->university_institution_name[$key] ?? null,
                        'Year_of_passing' => $request->year_of_passing[$key] ?? null,
                        'Percentage_CGPA' => $request->percentage_CGPA[$key] ?? null,
                        'faculty_master_pk' => $faculty->pk,
                    ];

                    // Handle certificate file upload for this qualification
                    if ($request->hasFile('certificate') && isset($request->file('certificate')[$key])) {
                        $qualificationData['Certifcates_upload_path'] = $request->file('certificate')[$key]->store('faculty/certificates', 'public');
                    }

                    FacultyQualificationMap::create($qualificationData);
                }
            }

            // Step 3: Handle Experience Details
            if (!empty($request->experience) && is_array($request->experience)) {
                // Delete existing experience for update
                FacultyExperienceMap::where('faculty_master_pk', $faculty->pk)->delete();

                foreach ($request->experience as $key => $experience) {
                    // Skip empty experience entries
                    if (empty($experience)) {
                        continue;
                    }

                    $experienceData = [
                        'Years_Of_Experience' => $experience,
                        'Specialization' => $request->specialization[$key] ?? null,
                        'pre_Institutions' => $request->institution[$key] ?? null,
                        'Position_hold' => $request->position[$key] ?? null,
                        'duration' => $request->duration[$key] ?? null,
                        'Nature_of_Work' => $request->work[$key] ?? null,
                        'faculty_master_pk' => $faculty->pk,
                    ];

                    FacultyExperienceMap::create($experienceData);
                }
            }

            // Step 4: Handle Expertise/Area of Expertise Details
            if (!empty($request->faculties) && is_array($request->faculties)) {
                // Delete existing expertise mappings for update
                FacultyExpertiseMap::where('faculty_master_pk', $faculty->pk)->delete();

                foreach ($request->faculties as $expertisePk) {
                    // Skip empty values
                    if (empty($expertisePk)) {
                        continue;
                    }

                    FacultyExpertiseMap::create([
                        'faculty_master_pk' => $faculty->pk,
                        'faculty_expertise_pk' => $expertisePk,
                        'created_by' => Auth::user()->user_id ?? 1, // Employee Master PK
                        'created_date' => now(),
                        'updated_date' => now(),
                    ]);
                }
            }

            // Clear before commit: the history rows the triggers wrote commit with the edit.
            $this->setFacultyFormHistory(false);

            DB::commit();

            FacultyDataTable::bumpListingCacheEpoch();

            return response()->json([
                'status' => true,
                'message' => $isUpdate ? 'Faculty updated successfully' : 'Faculty created successfully',
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Faculty Store Error: ' . $e->getMessage(), [
                'line' => $e->getLine(),
                'file' => $e->getFile(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Something went wrong: ' . $e->getMessage()
            ], 500);
        } finally {
            $this->setFacultyFormHistory(false);
        }
    }

    /*
    * OLD STORE METHOD - COMMENTED OUT (DO NOT MODIFY)
    * ================================================
    *
    *    public function store(FacultyRequest $request)
    *   // public function store(Request $request)
    *    { //FacultyRequest
    *        try {
    *
    *      //  $existingFaculty = FacultyMaster::where('mobile_no', $request->mobile)
    *        ->when($request->faculty_id, function ($q) use ($request) {
    *            $q->where('pk', '!=', $request->faculty_id);
    *        })
    *        ->first();
    *
    *        if ($existingFaculty) {
    *        return response()->json([
    *            'duplicate' => true,
    *            'message' => 'Mobile number already exists',
    *            'data' => $existingFaculty
    *        ]);
    *    }
    *            //
    *
    *        DB::beginTransaction();
    *
    *        # Step : 1
    *        // Store Faculty Details
    *
    *        $facultyDetails = [
    *            'faculty_type' => $request->facultyType,
    *            'first_name'  => $request->firstName,
    *            'middle_name' => $request->middlename,
    *            'last_name'   => $request->lastname,
    *            'full_name'   => trim(
    *                $request->firstName . ' ' .
    *                ($request->middlename ?? '') . ' ' .
    *                $request->lastname
    *            ),
    *
    *            'gender' => $request->gender,
    *            'landline_no' => $request->landline,
    *            'mobile_no' => $request->mobile,
    *            'country_master_pk' => $request->country,
    *            'state_master_pk' => $request->state,
    *            'state_district_mapping_pk' => $request->district,
    *            'current_designation' => $request->current_designation,
    *            'current_department'  => $request->current_department,
    *            'email_id' => $request->email,
    *            'alternate_email_id' => $request->alternativeEmail,
    *            'residence_address' => $request->residence_address,
    *            'permanent_address' => $request->permanent_address,
    *
    *            // Store Bank Details
    *            'bank_name' => $request->bankname,
    *            'Account_No' => $request->accountnumber,
    *            'IFSC_Code' => $request->ifsccode,
    *            'PAN_No' => $request->pannumber,
    *        ];
    *
    *        //if (!$request->faculty_id) {
    *
    *            $facultyDetails['first_name']  = $request->firstName;
    *            $facultyDetails['middle_name'] = $request->middlename;
    *            $facultyDetails['last_name']   = $request->lastname;
    *
    *            $facultyDetails['full_name'] = trim(
    *                $request->firstName . ' ' .
    *                ($request->middlename ?? '') . ' ' .
    *                $request->lastname
    *            );
    *        }
    *        //
    *
    *        if(!empty($request->other_city)) {
    *            $otherCity = City::create([
    *                'country_master_pk' => $request->country,
    *                'state_master_pk' => $request->state,
    *                'district_master_pk' => $request->district,
    *                'city_name' => $request->other_city,
    *                'active_inactive' => 1
    *            ]);
    *            $facultyDetails['city_master_pk'] = $otherCity->pk;
    *        } else {
    *            $facultyDetails['city_master_pk'] = $request->city;
    *        }
    *
    *
    *        if (!empty($request->photo) && $request->hasFile('photo')) {
    *            $facultyDetails['photo_uplode_path'] = $request->file('photo')->store('faculty/faculty_photos', 'public');
    *        }
    *
    *        if (!empty($request->document) && $request->hasFile('document')) {
    *            $facultyDetails['Doc_uplode_path'] = $request->file('document')->store('faculty/faculty_documents', 'public');
    *        }
    *
    *        if (!empty($request->researchpublications) && $request->hasFile('researchpublications')) {
    *            $facultyDetails['Rech_Publi_Upload_path'] = $request->file('researchpublications')->store('faculty/research_publications', 'public');
    *        }
    *
    *        if (!empty($request->professionalmemberships) && $request->hasFile('professionalmemberships')) {
    *            $facultyDetails['Professional_Memberships_doc_upload_path'] = $request->file('professionalmemberships')->store('faculty/professional_memberships', 'public');
    *        }
    *
    *        if (!empty($request->recommendationdetails) && $request->hasFile('recommendationdetails')) {
    *            $facultyDetails['Reference_Recommendation'] = $request->file('recommendationdetails')->store('faculty/recommendation_details', 'public');
    *        }
    *
    *        // Joining Date
    *        $facultyDetails['joining_date'] = Carbon::parse($request->joiningdate);
    *
    *        $facultyDetails['created_by'] = Auth::id();
    *        $facultyDetails['faculty_sector'] = $request->current_sector;
    *
    *        $facultyDetails['last_update'] = now();
    *        $facultyDetails['active_inactive'] = 1;
    *
    *        if($request->faculty_id) {
    *
    *            // unset(
    *                $facultyDetails['first_name'],
    *                $facultyDetails['middle_name'],
    *                $facultyDetails['last_name'],
    *                $facultyDetails['full_name']
    *            ); //
    *
    *            $faculty = FacultyMaster::find($request->faculty_id);
    *            $faculty->update($facultyDetails);
    *        }
    *        else {
    *            $faculty = FacultyMaster::create($facultyDetails);
    *            $this->generateFacultyCode($faculty, $request->facultyType);
    *        }
    *
    *
    *        if ($faculty) {
    *
    *            # Step : 2
    *
    *            $degreeDetails = [];
    *
    *            if (!empty($request->degree) && $request->degree[0] != null) {
    *
    *                FacultyQualificationMap::where('faculty_master_pk', $faculty->pk)->delete();
    *
    *                foreach ($request->degree as $key => $degree) {
    *
    *                    $degreeDetails[] = [
    *                        'Degree_name' => $degree,
    *                        'University_Institution_Name' => $request->university_institution_name[$key],
    *                        'Year_of_passing' => $request->year_of_passing[$key],
    *                        'Percentage_CGPA' => $request->percentage_CGPA[$key],
    *                        'faculty_master_pk' => $faculty->pk,
    *                    ];
    *
    *                    if ($request->hasFile('certificate')) {
    *                        $degreeDetails[$key]['Certifcates_upload_path'] = $request->file('certificate')[$key]->store('faculty/certificates', 'public');
    *                    }
    *                }
    *
    *                FacultyQualificationMap::insert(values: $degreeDetails);
    *            }
    *
    *            # Step : 3
    *            $experienceDetails = [];
    *
    *            if (!empty($request->experience) && $request->experience[0] != null) {
    *
    *                FacultyExperienceMap::where('faculty_master_pk', $faculty->pk)->delete();
    *
    *                foreach ($request->experience as $key => $experience) {
    *
    *                    $experienceDetails[] = [
    *                        'Years_Of_Experience' => $experience,
    *                        'Specialization' => $request->specialization[$key],
    *                        'pre_Institutions' => $request->institution[$key],
    *                        'Position_hold' => $request->position[$key],
    *                        'duration' => $request->duration[$key], //
    *                        'Nature_of_Work' => $request->work[$key],
    *                        'faculty_master_pk' => $faculty->pk
    *                    ];
    *                }
    *
    *                FacultyExperienceMap::insert($experienceDetails);
    *            }
    *
    *            # Step : 4
    *            $expertiseDetails = [];
    *
    *            if (!empty($request->faculties) && $request->faculties[0] != null) {
    *
    *                FacultyExpertiseMap::where('faculty_master_pk', $faculty->pk)->delete();
    *
    *                foreach ($request->faculties as $key => $expertise) {
    *
    *                    $expertiseDetails[] = [
    *                        'faculty_master_pk' => $faculty->pk,
    *                        'faculty_expertise_pk' => $expertise,
    *                        'created_by' => 1,
    *                        'created_date' => now(),
    *                        'updated_date' => now(),
    *                    ];
    *                }
    *
    *                FacultyExpertiseMap::insert($expertiseDetails);
    *            }
    *        }
    *        DB::commit();
    *        //return response()->json([
    *            'status' => true,
    *            'message' => 'Faculty created successfully',
    *            'data' => $faculty
    *        ]);//
    *
    *            return response()->json([
    *            'status' => true,
    *            'message' => $request->faculty_id
    *                ? 'Faculty updated successfully'
    *                : 'Faculty created successfully',
    *            //'redirect' => route('faculty.index'),
    *            'data' => $faculty
    *        ]);
    *
    *         //return redirect()->route('faculty.index')->with('success', 'Faculty created successfully');
    *    } catch (\Exception $e) {
    *        DB::rollBack();
    *       // dump($e->getLine());
    *       // dd('' . $e->getMessage());
    *        return redirect()->back()->with('error', ' Something went wrong: ' . $e->getMessage());
    *    }
    * }
    * END OLD STORE METHOD
    */


    public function edit(Request $request, $id)
    {
        $faculty = FacultyMaster::with(['facultyExpertiseMap', 'facultyExperienceMap', 'facultyQualificationMap'])->find(decrypt($id));
        if (!$faculty) {
            return redirect()->route('faculty.index')->with('error', 'Faculty not found');
        }

        // Check if user is a student and verify authorization
        $user = Auth::user();
        $userCategory = DB::table('user_credentials')
            ->where('pk', $user->pk)
            ->value('user_category');

        // If user is a student, check if they have access to edit this faculty
        if ($userCategory === 'S') {
            $userId = DB::table('user_credentials')
                ->where('pk', $user->pk)
                ->where('user_category', 'S')
                ->value('user_id');

            if (!$userId) {
                return redirect()->back()->with('error', 'Access Denied. Student record not found.');
            }

            // Get escort duty type ID
            $escortDutyTypeId = MDOEscotDutyMap::getMdoDutyTypes()['escort'] ?? null;

            if (!$escortDutyTypeId) {
                return redirect()->back()->with('error', 'Access Denied. Escort duty type not found.');
            }

            // Check if this faculty is assigned to the student in an escort duty
            $hasAccess = MDOEscotDutyMap::where('selected_student_list', $userId)
                ->where('faculty_master_pk', $faculty->pk)
                ->where('mdo_duty_type_master_pk', $escortDutyTypeId)
                ->exists();

            if (!$hasAccess) {
                return redirect()->back()->with('error', 'Access Denied. You can only edit faculty assigned to you in escort duties.');
            }
        }

        $faculties  = FacultyExpertiseMaster::where('active_inactive', 1)->pluck('expertise_name', 'pk')->toArray();
        $country    = Country::pluck('country_name', 'pk')->toArray();
        $state      = State::pluck('state_name', 'pk')->toArray();
        $district   = District::pluck('district_name', 'pk')->toArray();
        $city       = City::pluck('city_name', 'pk')->toArray();
        $appellationMasterList = AppellationMaster::where('active_inactive', 1)
            ->pluck('appettation_name', 'pk')
            ->toArray();

        $years = [];
        for ($i = date('Y'); $i >= 1950; $i--) {
            $years[$i] = $i;
        }

        $facultExpertise = $faculty->facultyExpertiseMap->isNotEmpty() ? $faculty->facultyExpertiseMap->pluck('faculty_expertise_pk')->toArray() : [];

        $facultySectorList = DB::table('faculty_sector_master')
            ->where('active_inactive', 1)
            ->pluck('name', 'pk')
            ->toArray();

        $serviceMasterList = \App\Models\ServiceMaster::where('active_inactive', 1)
            ->pluck('service_name', 'pk')
            ->toArray();

        $facultyTypeList = $this->facultyTypeOptions($faculty->faculty_type);

        return view('admin.faculty.edit', compact('faculties', 'faculty', 'country', 'state', 'district', 'city', 'facultExpertise', 'years', 'appellationMasterList', 'facultySectorList', 'serviceMasterList', 'facultyTypeList'));
    }

    public function update(Request $request)
    {
        /* Log::info('Faculty update called', [
            'request' => $request->all(),
            'user_id' => auth()->id()
        ]);*/
        // Outside the try: the catch below would swallow the ValidationException.
        $request->validate([
            'abbreviation' => 'nullable|string|max:12',
        ], [
            'abbreviation.max' => 'Abbreviation may not be longer than 12 characters.',
        ]);

        try {
            DB::beginTransaction();

            // Fetch faculty and check if it exists
            $faculty = FacultyMaster::find($request->faculty_id);
            if (!$faculty) {
                return redirect()->route('faculty.index')->with('error', 'Faculty not found');
            }

            // Capture the original faculty type to detect changes
            $originalFacultyType = $faculty->faculty_type;

            // The faculty_master_history triggers record a change only while this flag is set,
            // so history comes from the Faculty edit form alone. Cleared in `finally` below.
            $this->setFacultyFormHistory(true);

            # Step : 1
            // Store Faculty Details

             // Get the display name for the appellation
            $appellationName = null;
            if ($request->appellation) {
                $appellationName = AppellationMaster::where('pk', $request->appellation)->value('appettation_name');
            }

            $facultyDetails = [
                'faculty_type'  => $request->facultyType,
                'appellation'   => $request->appellation,
                'first_name'    => $request->firstName,
                'middle_name'   => $request->middlename,
                'last_name'     => $request->lastname,
               'full_name'     => trim(
                    ($appellationName ? $appellationName . ' ' : '') .
                    $request->firstName . ' ' .
                    ($request->middlename ? $request->middlename . ' ' : '') .
                    $request->lastname
                ),
                // Curated initials for the printed weekly timetable.
                'abbreviation'  => $request->abbreviation ?: null,
                'gender'        => $request->gender,
                'landline_no'   => $request->landline,
                'mobile_no'        => $request->mobile,
              //  'current_designation'        => $request->current_designation,
				//'current_department'        => $request->current_department,
                'country_master_pk' => $request->country,
                'state_master_pk'   => $request->state,
                'state_district_mapping_pk' => $request->district,
                'city_master_pk'        => $request->city,
                'email_id'              => $request->email,
                'alternate_email_id'    => $request->alternativeEmail,
                'residence_address'     => $request->residence_address,
                'permanent_address'     => $request->permanent_address,

                // Store Bank Details
                'bank_name'             => $request->bankname,
                'Account_No'            => $request->accountnumber,
                'IFSC_Code'             => $request->ifsccode,
                'PAN_No'                => $request->pannumber,
                'faculty_pa'            => $request->facultyType == '1' ? $request->faculty_pa : null, // Only save for Internal faculty type
            ];
            if (!FacultyMaster::hasAbbreviationColumn()) {
                unset($facultyDetails['abbreviation']);
            }

            if(!empty($request->other_city)) {
                $otherCity = City::create([
                    'country_master_pk' => $request->country,
                    'state_master_pk' => $request->state,
                    'district_master_pk' => $request->district,
                    'city_name' => $request->other_city,
                    'active_inactive' => 1
                ]);
                $facultyDetails['city_master_pk'] = $otherCity->pk;
            } else {
                $facultyDetails['city_master_pk'] = $request->city;
            }


            if ($request->hasFile('photo')) {
                $facultyDetails['photo_uplode_path'] = $request->file('photo')->store('faculty/faculty_photos', 'public');
            }

            if ($request->hasFile('document')) {
                $facultyDetails['Doc_uplode_path'] = $request->file('document')->store('faculty/faculty_documents', 'public');
            }

            if ($request->hasFile('researchpublications')) {
                $facultyDetails['Rech_Publi_Upload_path'] = $request->file('researchpublications')->store('faculty/research_publications', 'public');
            }

            if ($request->hasFile('professionalmemberships')) {
                $facultyDetails['Professional_Memberships_doc_upload_path'] = $request->file('professionalmemberships')->store('faculty/professional_memberships', 'public');
            }

            if ($request->hasFile('recommendationdetails')) {
                $facultyDetails['Reference_Recommendation'] = $request->file('recommendationdetails')->store('faculty/recommendation_details', 'public');
            }

            // Joining Date
            $facultyDetails['joining_date'] = Carbon::parse($request->joiningdate);
            //$facultyDetails['created_by']   = Auth::id();
            $facultyDetails['created_by']   = Auth::user()->user_id; // Employee Master PK
            $facultyDetails['faculty_sector'] = $request->current_sector;
            $facultyDetails['service_master_pk'] = $request->service_master_pk ?: null;
            //$facultyDetails['last_update']   = now();
            $facultyDetails['active_inactive'] = 1;

            //print_r($facultyDetails);die;
           //$faculty->update($facultyDetails);

           $faculty->fill($facultyDetails);

            /* 🔥 Force mark fields as changed */
            $faculty->current_designation = trim($request->current_designation);
            $faculty->current_department  = trim($request->current_department);

            $faculty->save();

            // Regenerate faculty code if faculty type has changed or code is missing
            $facultyTypeChanged = ($originalFacultyType != $request->facultyType);
            if ($facultyTypeChanged || empty($faculty->faculty_code)) {
                $this->generateFacultyCode($faculty, $request->facultyType);
                // Directly update the faculty code in the database
                //FacultyMaster::where('pk', $faculty->pk)->update(['faculty_code' => $faculty->faculty_code, 'last_update' => now()]);
            FacultyMaster::where('pk', $faculty->pk)->update(['faculty_code' => $faculty->faculty_code]);
                }

            if ($faculty) {

                # Step : 2

                $degreeDetails = [];

                if (!empty($request->degree) && $request->degree[0] != null) {

                    // Delete old qualifications
                    // FacultyQualificationMap::where('faculty_master_pk', $faculty->pk)->delete();

                    // what we do if user only open edit page and click on save/submit button
                    if (empty($request->degree[0])) {
                        return redirect()->route('faculty.index')->with('error', 'Please add at least one qualification');
                    }

                    foreach ($faculty->facultyQualificationMap as $oldQualification) {
                        if ($oldQualification->Certifcates_upload_path) {
                            Storage::disk('public')->delete($oldQualification->Certifcates_upload_path);
                        }
                    }

                    $faculty->facultyQualificationMap()->delete();

                    foreach ($request->degree as $key => $degree) {

                        $degreeDetails[] = [
                            'Degree_name' => $degree,
                            'University_Institution_Name' => $request->university_institution_name[$key],
                            'Year_of_passing' => $request->year_of_passing[$key],
                            'Percentage_CGPA' => $request->percentage_CGPA[$key],
                            'faculty_master_pk' => $faculty->pk,
                        ];

                        if ($request->hasFile('certificate')) {
                            $degreeDetails[$key]['Certifcates_upload_path'] = $request->file('certificate')[$key]->store('faculty/certificates', 'public');
                        }
                    }

                    FacultyQualificationMap::insert($degreeDetails);
                }

                # Step : 3
                $experienceDetails = [];

                if (!empty($request->experience) && $request->experience[0] != null) {

                    $faculty->facultyExperienceMap()->delete();

                    foreach ($request->experience as $key => $experience) {

                        $experienceDetails[] = [
                            'Years_Of_Experience' => $experience,
                            'Specialization' => $request->specialization[$key],
                            'pre_Institutions' => $request->institution[$key],
                            'Position_hold' => $request->position[$key],
                            'duration' => $request->duration[$key], //
                            'Nature_of_Work' => $request->work[$key],
                            'faculty_master_pk' => $faculty->pk
                        ];
                    }

                    FacultyExperienceMap::insert($experienceDetails);
                }

                # Step : 4
                $expertiseDetails = [];

                # Delete First Then Insert

                if (!empty($request->faculties) && $request->faculties[0] != null) {

                    // Delete old expertise
                    FacultyExpertiseMap::where('faculty_master_pk', $faculty->pk)->delete();

                    foreach ($request->faculties as $key => $expertise) {

                        $expertiseDetails[] = [
                            'faculty_master_pk' => $faculty->pk,
                            'faculty_expertise_pk' => $expertise,
                            'created_by' => Auth::user()->user_id ?? 1,
                            'created_date' => now(),
                            'updated_date' => now(),
                        ];
                    }

                    FacultyExpertiseMap::insert($expertiseDetails);
                }
            }

            // Clear before commit: the history rows the triggers wrote commit with the edit.
            $this->setFacultyFormHistory(false);

            DB::commit();

            FacultyDataTable::bumpListingCacheEpoch();

            return response()->json([
                'status' => true,
                'message' => 'Faculty updated successfully',
                'data' => $faculty
            ]);

            // return redirect()->route('faculty.index')->with('success', 'Faculty created successfully');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Faculty Update Error: ' . $e->getMessage(), [
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);
            return redirect()->back()->with('error', 'Something went wrong while updating the faculty.');
        } finally {
            // Every exit, including the early returns and exceptions above.
            $this->setFacultyFormHistory(false);
        }
    }

    /**
     * Set or clear the connection flag @sargam_history_source = 'faculty_form', which the
     * faculty_master_history triggers require before they record anything, together with the
     * experience-tracking variables those triggers keep for the duration of one save.
     */
    private function setFacultyFormHistory(bool $on): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('SET @sargam_history_source = '.($on ? "'faculty_form'" : 'NULL')
            .', @sargam_fexp_faculty = NULL, @sargam_fexp_old = NULL, @sargam_fexp_hist_pk = NULL');
    }

    /**
     * Faculty Type dropdown options for the Add and Edit forms, from Faculty Type Master:
     * active types only, plus $currentPk when it is set and inactive, so an existing faculty
     * whose type was later deactivated still opens with its own type selected.
     *
     * @return array<int|string, string>
     */
    private function facultyTypeOptions($currentPk = null): array
    {
        $options = FacultyTypeMaster::where('active_inactive', 1)
            ->orderBy('pk')
            ->pluck('faculty_type_name', 'pk')
            ->toArray();

        if (filled($currentPk) && ! array_key_exists($currentPk, $options)) {
            $current = FacultyTypeMaster::where('pk', $currentPk)->value('faculty_type_name');
            if ($current !== null) {
                $options[$currentPk] = $current.' (Inactive)';
            }
        }

        return $options;
    }

    function generateFacultyCode($faculty, $facultyType)
    {
        $prefix = FacultyTypeMaster::where('pk', $facultyType)->value('shot_faculty_type_name');

        if (empty($prefix)) {
            return;
        }

        // Fetch latest code with this prefix, ordered by the numeric suffix
        $latestFaculty = FacultyMaster::where('faculty_code', 'like', $prefix . '-%')
            ->where('pk', '!=', $faculty->pk)
            ->orderByRaw('CAST(SUBSTRING_INDEX(faculty_code, \'-\', -1) AS UNSIGNED) DESC')
            ->first();

        if ($latestFaculty && preg_match('/-0*(\d+)$/', $latestFaculty->faculty_code, $matches)) {
            $nextNumber = (int) $matches[1] + 1;
        } else {
            $nextNumber = 1;
        }

        $facultyCode = $prefix . '-' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

        // Set the faculty code on the object (caller will handle saving)
        $faculty->faculty_code = $facultyCode;
    }

    function show(String $id)
    {
        $faculty = FacultyMaster::with([
            'cityMaster:pk,city_name',
            'stateMaster:Pk,state_name',
            'countryMaster:pk,country_name',
            'districtMaster:pk,district_name',
            'facultyTypeMaster:pk,faculty_type_name',
            'facultyExpertiseMap.facultyExpertise:pk,expertise_name',
            'facultyExpertiseMap:faculty_master_pk,faculty_expertise_pk',
            'facultyExperienceMap:pk,Years_Of_Experience,Specialization,pre_Institutions,Position_hold,duration,Nature_of_Work,faculty_master_pk',
            'facultyQualificationMap:faculty_master_pk,Degree_name,University_Institution_Name,Year_of_passing,Percentage_CGPA,Certifcates_upload_path'
        ])->find(decrypt($id));

        if (!$faculty) {
            return redirect()->route('faculty.index')->with('error', 'Faculty not found');
        }

        // Neither of these is a relation on the model, so they were being queried
        // from a @php block in the view. Resolved here instead — the view should
        // not be issuing SQL.
        $sectorName = $faculty->faculty_sector
            ? DB::table('faculty_sector_master')->where('pk', $faculty->faculty_sector)->value('name')
            : null;

        $serviceName = $faculty->service_master_pk
            ? DB::table('service_master')->where('pk', $faculty->service_master_pk)->value('service_name')
            : null;

        $history = $this->facultyHistory($faculty);

        return view('admin.faculty.show', compact('faculty', 'sectorName', 'serviceName', 'history'));
    }

    /**
     * Latest 50 Change History entries, newest first, each holding the record as it was BEFORE
     * that change (the View page shows the current values). Empty when faculty_master_history
     * is not migrated here.
     */
    private function facultyHistory(FacultyMaster $faculty): \Illuminate\Support\Collection
    {
        if (! FacultyMasterHistory::tableExists()) {
            return collect();
        }

        // A few more rows than are shown, so the oldest shown save still has an older row to work
        // out its values from (a save is at most two rows).
        $rows = FacultyMasterHistory::with('changedBy:pk,user_name,first_name,last_name')
            ->where('faculty_master_pk', $faculty->pk)
            ->orderByDesc('pk')
            ->limit(102)
            ->get();

        $this->fillFacultyBeforeValues($rows);

        return $this->mergeSameSaveFacultyHistory($rows)->take(50)->values();
    }

    /**
     * Give each history row the record as it was BEFORE that change. $rows is newest first.
     *
     * Rows with snapshot = 'before' (2026_12_16_000002 onward) already hold exactly that. Older
     * rows hold the values AFTER the change: a changed field's earlier value is taken from the
     * history row written just before it (every row is a full snapshot); with no earlier row it
     * was never recorded, and the field is listed in unknownFields. field_changes keeps both the
     * old and the new value in either kind of row, so it needs nothing here.
     */
    private function fillFacultyBeforeValues(\Illuminate\Support\Collection $rows): void
    {
        $olderAfterState = null;

        foreach ($rows->reverse() as $row) {
            $values = $row->displayValues();
            $unknown = [];

            if (($row->snapshot ?? 'after') !== 'before') {
                foreach ($row->changedFieldList() as $field) {
                    if (! array_key_exists($field, $values)) {
                        continue;
                    }
                    if ($olderAfterState !== null) {
                        $values[$field] = $olderAfterState[$field];
                    } else {
                        $values[$field] = null;
                        $unknown[] = $field;
                    }
                }
                $olderAfterState = $row->displayValues();
            }

            $row->beforeValues = $values;
            $row->unknownFields = $unknown;
        }
    }

    /**
     * One Save of the Faculty edit form writes faculty_master and then rewrites
     * faculty_experience_map, and each has its own history row, so a save that changes both has
     * two rows. Show them as one.
     *
     * $rows is newest first. A row is folded into the newer row above it when both have the same
     * user, were written within a few seconds, and come from different tables. The older of the
     * two (faculty_master, written before the experience rows) holds the state before the whole
     * save, so its before-values are kept, with the changed fields of both and its field_changes.
     * Display only: the stored rows are not touched.
     */
    private function mergeSameSaveFacultyHistory(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        $merged = [];
        $group = null;
        $groupSources = [];

        foreach ($rows as $row) {
            if ($group
                && $group->changed_by === $row->changed_by
                && $group->changed_at && $row->changed_at
                && abs($group->changed_at->diffInSeconds($row->changed_at, false)) <= 5
                && ! in_array($row->change_source, $groupSources, true)) {
                $group->setAttribute('changed_fields', implode(',', array_unique(array_merge(
                    $group->changedFieldList(),
                    $row->changedFieldList()
                ))));
                $group->beforeValues = $row->beforeValues;
                $group->unknownFields = $row->unknownFields;
                if (empty($group->field_changes) && ! empty($row->field_changes)) {
                    $group->field_changes = $row->field_changes;
                }
                $groupSources[] = $row->change_source;

                continue;
            }

            $merged[] = $group = $row;
            $groupSources = [$row->change_source];
        }

        return collect($merged);
    }

    /**
     * Full-detail workbook: 34 columns (personal, qualification, experience,
     * bank, expertise). Kept alongside export() below — it is the only way to
     * get the child-table data out, so the grid exports do not replace it.
     */
    function excelExportFaculty()
    {
        // The widest personal-data export in the module - 34 columns including
        // bank account, IFSC and PAN. Audited for the same reason the grid
        // exports are (see ExportsMasterGrid), and deliberately not left as
        // the one unaudited way out of the module.
        Log::info('Faculty full-detail workbook export', \App\Support\LogSafe::context([
            'actor'  => optional(auth()->user())->getKey(),
            'slug'   => 'faculty_full_details',
            'format' => 'excel',
            'ip'     => request()->ip(),
        ]));

        return Excel::download(new \App\Exports\FacultyExport(), 'Faculty_FullDetails_' . date('YmdHis') . '.xlsx');
    }

    /* ====================================================================
     * Grid export - CSV | Excel | PDF | Print  (rendering: ExportsMasterGrid)
     *
     * These carry the columns the LISTING shows, so a download reconciles with
     * the screen. The deep dump above is a separate, clearly-labelled item in
     * the same Download menu.
     * ================================================================= */

    /**
     * Canonical export columns, in display order.
     *
     * Keys must match FACULTY_EXPORT_COLUMN_KEYS in faculty/index.blade.php.
     * Action is not exportable; 'sno' only drives the running serial.
     *
     * @return array<string, array<string, mixed>>
     */
    private function exportColumnDefs(): array
    {
        return [
            'sno' => [
                'heading' => 'S. No.',
                'width'   => '6%',
                'align'   => 'center',
                'value'   => fn ($row, int $index) => $index + 1,
            ],
            'faculty_code' => [
                'heading' => 'Faculty Code',
                'width'   => '12%',
                'align'   => 'left',
                'value'   => fn ($row) => $row->faculty_code ?: '-',
            ],
            'faculty_name' => [
                'heading' => 'Faculty Name',
                'width'   => '20%',
                'align'   => 'left',
                'value'   => fn ($row) => $row->full_name ?: '-',
            ],
            'faculty_email' => [
                'heading' => 'Faculty Email',
                'width'   => '22%',
                'align'   => 'left',
                'value'   => fn ($row) => $row->email_id ?: '-',
            ],
            'mobile_number' => [
                'heading' => 'Mobile Number',
                'width'   => '12%',
                'align'   => 'left',
                'value'   => fn ($row) => $row->mobile_no ?: '-',
            ],
            'modified_date' => [
                'heading' => 'Modified Date',
                'width'   => '12%',
                'align'   => 'center',
                'value'   => fn ($row) => $row->last_update
                    ? \Carbon\Carbon::parse($row->last_update)->format('d-m-Y H:i')
                    : 'N/A',
            ],
            // Heading says what the value IS. The relation is createdByUser on
            // faculty_master.created_by; the table records no last-modifier, so
            // labelling this "Modified By" put the creator's name under a claim
            // the data does not make — on a branded, official-looking export.
            'created_by' => [
                'heading' => 'Created By',
                'width'   => '10%',
                'align'   => 'left',
                'value'   => fn ($row) => $row->createdByUser?->name ?: 'N/A',
            ],
            'status' => [
                'heading' => 'Status',
                'width'   => '6%',
                'align'   => 'center',
                'value'   => fn ($row) => ((int) $row->active_inactive === 1) ? 'Active' : 'Inactive',
            ],
        ];
    }

    /**
     * The grid's own query, minus paging.
     *
     * Mirrors FacultyDataTable: same `pk desc` ordering and the same four
     * searched columns as its ->filter() closure, so the export is the screen
     * the user is looking at rather than the whole table.
     */
    private function exportQuery(string $search)
    {
        $query = FacultyMaster::with('createdByUser')->orderBy('pk', 'desc');

        // Same whitelist and predicate as the grid's status tab.
        FacultyDataTable::applyStatusFilter($query, FacultyDataTable::resolveStatusFilter());

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', '%' . $search . '%')
                  ->orWhere('mobile_no', 'like', '%' . $search . '%')
                  ->orWhere('faculty_code', 'like', '%' . $search . '%')
                  ->orWhere('email_id', 'like', '%' . $search . '%');
            });
        }

        return $query;
    }

    public function export(Request $request, string $format = 'csv')
    {
        $format = strtolower($format);
        abort_unless(in_array($format, self::$exportFormats, true), 404);

        $search = trim((string) $request->query('q', ''));
        $status = FacultyDataTable::resolveStatusFilter();
        $scope = implode(' · ', array_filter([
            $status !== '' ? 'Status: ' . ucfirst($status) : null,
            $search !== '' ? 'Search: ' . $search : null,
        ]));

        return $this->renderMasterExport(
            $format,
            $this->exportQuery($search)->get(),
            $this->resolveExportColumns($request, $this->exportColumnDefs()),
            'Faculty',
            'Faculty',
            $scope !== '' ? $scope : null,
            'No faculty to export',
            // Eight columns do not fit A4 portrait without crushing the email.
            'landscape'
        );
    }

    public function generateFacultyCodeAjax(Request $request)
    {
        $facultyType = $request->faculty_type;

        $prefix = FacultyTypeMaster::where('pk', $facultyType)->value('shot_faculty_type_name');

        if (!$prefix) {
            return response()->json(['status' => false, 'message' => 'Invalid faculty type'], 422);
        }

        $latestFaculty = FacultyMaster::where('faculty_code', 'like', $prefix . '-%')
            ->orderByDesc('faculty_code')
            ->first();

        if ($latestFaculty && preg_match('/\d+$/', $latestFaculty->faculty_code, $matches)) {
            $nextNumber = (int) $matches[0] + 1;
        } else {
            $nextNumber = 1;
        }

        $code = $prefix . '-' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

        return response()->json(['status' => true, 'code' => $code]);
    }

	//check existing record implemented
	public function checkUnique(Request $request)
		{
			$type = $request->type; // 'email' or 'mobile'
			$value = $request->value;

			$query = FacultyMaster::query();

			if ($type === 'email') {
				$exists = $query->where('email_id', $value)->exists();
			} elseif ($type === 'mobile') {
				$exists = $query->where('mobile_no', $value)->exists();
			} else {
				return response()->json(['status' => false, 'message' => 'Invalid type']);
			}

			return response()->json([
				'status' => true,
				'exists' => $exists,
				'message' => $exists ? ucfirst($type) . ' already exists.' : ucfirst($type) . ' is available.'
			]);
		}

	public function searchFirstName(Request $request)
		{
			$query = $request->get('q', '');

			$names = \App\Models\FacultyMaster::where('first_name', 'like', "%{$query}%")
				->limit(10)
				->pluck('first_name');

			return response()->json($names);
		}

	public function checkFullName(Request $request)
			{
				$query = trim($request->get('query', ''));

				if ($query == '') {
					return response()->json(['suggestions' => [], 'exists' => false]);
				}

				$names = \App\Models\FacultyMaster::select('pk','first_name','middle_name','last_name','faculty_code')
					->where(function($q) use ($query) {
						$q->where('first_name', 'like', "%{$query}%")
						  ->orWhere('middle_name', 'like', "%{$query}%")
						  ->orWhere('last_name', 'like', "%{$query}%");
					})
					->limit(10)
					->get();

				$suggestions = $names->map(function ($item) {
					return [
						'id' => $item->pk,
						'full_name' => trim($item->first_name.' '.$item->middle_name.' '.$item->last_name),
						'faculty_code' => $item->faculty_code
					];
				});

				$exists = \App\Models\FacultyMaster::whereRaw(
					"TRIM(CONCAT(first_name,' ',COALESCE(middle_name,''),' ',last_name)) = ?",
					[$query]
				)->first();

				return response()->json([
					'suggestions' => $suggestions,
					'exists' => $exists ? true : false,
					'id' => $exists->id ?? null
				]);
			}

		public function getFacultyDetails($id)
		{
			$faculty = FacultyMaster::with([
			 'cityMaster:pk,city_name',
            'stateMaster:Pk,state_name',
            'countryMaster:pk,country_name',
            'districtMaster:pk,district_name',
            'facultyTypeMaster:pk,faculty_type_name',
            'facultyQualificationMap:faculty_master_pk,Degree_name,University_Institution_Name,Year_of_passing,Percentage_CGPA,Certifcates_upload_path',
            'facultyExperienceMap:pk,Years_Of_Experience,Specialization,pre_Institutions,Position_hold,duration,Nature_of_Work,faculty_master_pk',
            'facultyExpertiseMap.facultyExpertise:pk,expertise_name','facultyExpertiseMap:faculty_master_pk,faculty_expertise_pk',

				])->find($id);
		   return response()->json($faculty);
		}

    /**
     * Delete a faculty record from the database.
     *
     * @param string $id Encrypted faculty ID
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        try {
            DB::beginTransaction();

            $faculty = FacultyMaster::find(decrypt($id));

            if (!$faculty) {
                return response()->json([
                    'status' => false,
                    'message' => 'Faculty not found'
                ], 404);
            }

            // Restrict deletion of active faculty
            if ($faculty->active_inactive == 1) {
                return response()->json([
                    'status' => false,
                    'message' => 'Active faculty cannot be deleted. Please deactivate the faculty first before deleting.'
                ], 422);
            }

            // Delete related records first
            // Delete qualifications and their uploaded certificates
            $qualifications = FacultyQualificationMap::where('faculty_master_pk', $faculty->pk)->get();
            foreach ($qualifications as $qualification) {
                if ($qualification->Certifcates_upload_path) {
                    Storage::disk('public')->delete($qualification->Certifcates_upload_path);
                }
            }
            FacultyQualificationMap::where('faculty_master_pk', $faculty->pk)->delete();

            // Delete experience records
            FacultyExperienceMap::where('faculty_master_pk', $faculty->pk)->delete();

            // Delete expertise mappings
            FacultyExpertiseMap::where('faculty_master_pk', $faculty->pk)->delete();

            // Delete uploaded files for faculty
            if ($faculty->photo_uplode_path) {
                Storage::disk('public')->delete($faculty->photo_uplode_path);
            }
            if ($faculty->Doc_uplode_path) {
                Storage::disk('public')->delete($faculty->Doc_uplode_path);
            }
            if ($faculty->Rech_Publi_Upload_path) {
                Storage::disk('public')->delete($faculty->Rech_Publi_Upload_path);
            }
            if ($faculty->Professional_Memberships_doc_upload_path) {
                Storage::disk('public')->delete($faculty->Professional_Memberships_doc_upload_path);
            }
            if ($faculty->Reference_Recommendation) {
                Storage::disk('public')->delete($faculty->Reference_Recommendation);
            }

            // Delete the faculty record
            $faculty->delete();

            DB::commit();

            FacultyDataTable::bumpListingCacheEpoch();

            return response()->json([
                'status' => true,
                'message' => 'Faculty deleted successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Faculty Delete Error: ' . $e->getMessage(), [
                'line' => $e->getLine(),
                'file' => $e->getFile()
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Something went wrong: ' . $e->getMessage()
            ], 500);
        }
    }
}
