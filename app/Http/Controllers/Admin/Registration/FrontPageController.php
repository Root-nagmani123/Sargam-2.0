<?php

namespace App\Http\Controllers\Admin\Registration;

// namespace App\Models;
use App\Http\Controllers\Controller;
use App\Services\FC\FcRegistrationIntentService;
use App\Services\FC\FcRegistrationStatusService;
use App\Services\FC\FcRosterApplicationGuardService;
use App\Services\FC\FcRosterAuthService;
use App\Services\FC\FcNotifyService;
use App\Services\FC\FcOtpService;
use App\Support\FcEncryptedFormId;
use App\Rules\SafeUploadedDocument;
use App\Rules\SingleFileExtension;
use Illuminate\Http\Request;
use App\Models\FC\FcForm;
use App\Models\FrontPage;
use App\Models\FacultyMaster;
use App\Models\DesignationMaster;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\PathPage;
use App\Models\PathPageFaq;
use App\Models\ExemptionCategory;
use App\Models\FoundationCourseStatus;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Carbon\Carbon;


class FrontPageController extends Controller
{
    /** Matches validation rule max:5120 (kilobytes) for medical_doc uploads. */
    private const MEDICAL_DOC_MAX_KB = 5120;

    public function __construct(
        private FcRegistrationIntentService $fcRegistrationIntent,
        private FcRegistrationStatusService $fcRegistrationStatus,
        private FcRosterApplicationGuardService $rosterGuard,
        private FcNotifyService $fcNotify,
        private FcOtpService $fcOtp,
    ) {
    }

    private function redirectToChoosePathWithWarning(string $message)
    {
        return redirect()
            ->route('fc.choose.path', $this->intentQueryForFcFormLinks())
            ->with('warning', $message);
    }

    /**
     * Faculty / designation dropdown data for the front-page form.
     *
     * These are master records that change only when an admin edits faculty or
     * designations, but were re-queried on every page view. Cached under the FC
     * lookup version, so fc_flush_lookup_cache() publishes edits immediately;
     * otherwise they refresh within fc.lookup_cache_ttl.
     */
    private function cachedFrontPageLookup(string $key, callable $fetch): array
    {
        $ttl = (int) config('fc.lookup_cache_ttl', 600);
        if ($ttl <= 0) {
            return $fetch();
        }

        try {
            return Cache::remember(
                'fc_lookup:'.DB::getDatabaseName().':v'.fc_lookup_cache_version().':frontpage_'.$key,
                $ttl,
                $fetch
            );
        } catch (\Throwable $e) {
            return $fetch();
        }
    }

    public function index()
    {
        $data = FrontPage::first(); // fetch latest/only record

        // Faculty list for the Coordinator Name dropdown (same source as Create Course).
        // Keyed by full_name so the saved value remains a name string and the public
        // front page (which prints coordinator_name directly) keeps working unchanged.
        $facultyList = $this->cachedFrontPageLookup(
            'faculty_names',
            static fn () => FacultyMaster::orderBy('full_name')->pluck('full_name', 'full_name')->toArray()
        );

        // Preserve a previously saved coordinator name even if it is no longer in the faculty list.
        if ($data && !empty($data->coordinator_name) && !isset($facultyList[$data->coordinator_name])) {
            $facultyList = [$data->coordinator_name => $data->coordinator_name] + $facultyList;
        }

        // Map of coordinator (faculty) name => their designation name, so the
        // Coordinator Designation field can auto-fill when a coordinator is picked.
        // Chain: faculty_master.employee_master_pk -> employee_master.designation_master_pk -> designation_master.
        $coordinatorDesignations = $this->cachedFrontPageLookup(
            'coordinator_designations',
            static fn () => FacultyMaster::query()
                ->join('employee_master', 'faculty_master.employee_master_pk', '=', 'employee_master.pk')
                ->join('designation_master', 'employee_master.designation_master_pk', '=', 'designation_master.pk')
                ->whereNotNull('faculty_master.full_name')
                ->pluck('designation_master.designation_name', 'faculty_master.full_name')
                ->toArray()
        );

        // Options for the Coordinator Designation searchable dropdown. Keyed by name so the
        // saved value stays a string (the public front page prints coordinator_designation directly).
        $designationList = $this->cachedFrontPageLookup(
            'active_designations',
            static fn () => DesignationMaster::where('active_inactive', 1)
                ->orderBy('designation_name')
                ->pluck('designation_name', 'designation_name')
                ->toArray()
        );

        // Ensure every designation that a coordinator can auto-fill is selectable (even if inactive).
        foreach ($coordinatorDesignations as $desigName) {
            if (!empty($desigName) && !isset($designationList[$desigName])) {
                $designationList[$desigName] = $desigName;
            }
        }

        // Preserve the currently saved designation even if it is inactive or no longer in the master.
        if ($data && !empty($data->coordinator_designation) && !isset($designationList[$data->coordinator_designation])) {
            $designationList[$data->coordinator_designation] = $data->coordinator_designation;
        }
        asort($designationList);

        return view('admin.forms.home_page', compact('data', 'facultyList', 'coordinatorDesignations', 'designationList'));
    }

    public function storeOrUpdate(Request $request)
    {
        $request->validate([
            'course_start_date' => 'nullable|date',
            'course_end_date' => 'nullable|date',
            'registration_start_date' => 'nullable|date',
            'registration_end_date' => 'nullable|date',
            'important_updates' => 'nullable|string',
            'course_title' => 'nullable|string|max:255',
            'coordinator_name' => 'nullable|string|max:255',
            'coordinator_designation' => 'nullable|string|max:255',
            'coordinator_info' => 'nullable|string|max:255',
            'coordinator_signature' => 'nullable|mimes:jpeg,png,jpg,gif,pdf|max:5120',
        ]);

        // Whitelist the real columns. This used to be $request->except([...]) — a
        // blacklist — and FrontPage has $guarded = [], so EVERY posted field was
        // mass-assigned straight into the UPDATE. Any extra input then produced
        // "Unknown column": `files` from the Summernote image uploader, and `menu`
        // whenever the form was submitted from a ?menu=183 URL.
        $data = $request->only([
            'course_start_date',
            'course_end_date',
            'registration_start_date',
            'registration_end_date',
            'course_title',
            'coordinator_name',
            'coordinator_designation',
            'coordinator_info',
        ]);
        $data['important_updates'] = html_entity_decode($request->input('important_updates'));

        // File Upload
        if ($request->hasFile('coordinator_signature')) {
            $file = $request->file('coordinator_signature');
            $filePath = $file->store('signatures', 'public'); // stored in storage/app/public/signatures
            $data['coordinator_signature'] = $filePath;
        }


        $frontPage = FrontPage::first();

        if ($frontPage) {
            $frontPage->update($data);
        } else {
            FrontPage::create($data);
        }

        return redirect()->back()->with('success', 'Front Page content saved successfully.');
    }
    // foundation page
    public function foundationIndex(Request $request)
    {
        $this->fcRegistrationIntent->ingestFormQuery($request);
        $data = FrontPage::first();
        $pathPage = PathPage::first();
        $intentQuery = $this->intentQueryForFcFormLinks();
        // Only show programme name when this visit used a form-specific landing URL (?form= token).
        $programmeIntentLabel = $this->fcRegistrationIntent->requestHasFormToken($request)
            ? $this->resolvedIntendedProgrammeName()
            : null;

        return view('fc.front_page', compact('data', 'pathPage', 'intentQuery', 'programmeIntentLabel'));
    }

    /**
     * Public programme name for the active intended form (never the raw id).
     */
    private function resolvedIntendedProgrammeName(): ?string
    {
        $id = session(FcRegistrationIntentService::SESSION_FORM_ID);
        if (! is_numeric($id) || (int) $id < 1) {
            return null;
        }

        return FcForm::query()
            ->whereKey((int) $id)
            ->where('is_active', true)
            ->value('form_name');
    }

    //Authentication method
    public function authindex(Request $request)
    {
        $this->fcRegistrationIntent->ingestFormQuery($request);

        return view('fc.login');
    }

    /**
     * A1 — Send registration OTP (web_auth must match; existing verify flow unchanged).
     */
    public function sendRegistrationOtp(Request $request)
    {
        $request->validate([
            'reg_mobile' => 'required|digits:10',
            'reg_web_code' => 'required|string',
        ]);

        // OTP-flooding guard: max 5 sends per number, then a 10-minute cool-down.
        if (($wait = $this->fcOtp->sendBlockedSeconds('registration', $request->reg_mobile)) > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Too many OTP requests for this number. Please try again after '.(int) ceil($wait / 60).' minute(s).',
            ], 429);
        }

        $registration = DB::table('fc_registration_master')
            ->where('contact_no', $request->reg_mobile)
            ->where('web_auth', $request->reg_web_code)
            ->first();

        if (!$registration) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid contact number or web auth code.',
            ], 422);
        }

        if ($blocked = $this->rosterGuard->registrationBlockedReason($registration)) {
            return response()->json(['success' => false, 'message' => $blocked], 422);
        }

        $programmeName = $this->resolvedIntendedProgrammeName()
            ?: (string) config('gupshup.default_programme_name', 'Foundation Course');

        $result = $this->fcNotify->registrationOtp(
            $request->reg_mobile,
            trim((string) ($registration->display_name ?? '')),
            $programmeName,
            isset($registration->pk) ? (int) $registration->pk : null,
        );

        if (!($result['sent'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to send OTP SMS right now. Please try again, or check SMS gateway / DLT delivery.',
            ], 502);
        }

        // Count this successful send toward the 5-per-number limit.
        $this->fcOtp->registerSend('registration', $request->reg_mobile);

        return response()->json([
            'success' => true,
            'message' => 'OTP sent to your registered mobile number and email address.',
            'validity_minutes' => $this->fcOtp->validityMinutes(),
        ]);
    }

    //validates user exists
    public function verify(Request $request)
    {
        // Step 1: Validate input, including captcha + mandatory OTP (A1)
        $request->validate([
            'reg_mobile'   => 'required|digits:10',
            'reg_web_code' => 'required|string',
            'otp'          => 'required|digits:6',
            'captcha'      => 'required|captcha',
        ], [
            'otp.required' => 'Please enter the OTP sent to your mobile.',
            'otp.digits' => 'OTP must be a 6-digit code.',
            'captcha.captcha' => 'Invalid captcha.',
        ]);

        // Step 2: Check if user exists in the registration table
        $registration = DB::table('fc_registration_master')
            ->where('contact_no', $request->reg_mobile)
            ->where('web_auth', $request->reg_web_code)
            ->first();
        // @dd($registration);
        if (!$registration) {
            return back()
                ->withErrors(['web_auth' => 'Invalid contact number or web auth code.'])
                ->withInput();
        }

        // Verify-attempt guard: 5 wrong OTPs per number, then a 10-minute cool-down.
        if (($wait = $this->fcOtp->verifyBlockedSeconds('registration', $request->reg_mobile)) > 0) {
            return back()
                ->withErrors(['otp' => 'Too many incorrect OTP attempts. Please try again after '.(int) ceil($wait / 60).' minute(s).'])
                ->withInput();
        }

        // A1: OTP is mandatory — wrong / expired / missing OTP must block login.
        if (!$this->fcOtp->hasPending('registration', $request->reg_mobile)) {
            return back()
                ->withErrors(['otp' => 'Please click Send OTP and enter the code sent to your mobile.'])
                ->withInput();
        }

        if (!$this->fcOtp->verify('registration', $request->reg_mobile, $request->input('otp'))) {
            $this->fcOtp->registerVerifyFailure('registration', $request->reg_mobile);

            return back()
                ->withErrors(['otp' => 'Invalid or expired OTP. Please request a new OTP.'])
                ->withInput();
        }

        // Correct OTP — reset the wrong-attempt counter for this number.
        $this->fcOtp->clearVerifyFailures('registration', $request->reg_mobile);

        if ($blocked = $this->rosterGuard->registrationBlockedReason($registration)) {
            return $this->redirectToChoosePathWithWarning($blocked);
        }


        // Step 4: Find the first visible form
        $form = DB::table('local_form')
            ->where('visible', 1)
            ->orderBy('id')
            ->first();

        if (!$form) {
            return back()
                ->withErrors(['formid' => 'No visible form found.']);
        }

        // Step 4: Store session if needed (optional)
        session([
            'fc_user_id' => $registration->pk,
            'fc_user_mobile' => $registration->contact_no,
            'fc_user_web_auth' => $registration->web_auth,
            'fc_user_name' => $registration->name ?? null,
        ]);

        // Step 5: Redirect to form
        // return redirect()->route('credential.registration.create')->with([
        //     'success' => 'You have been successfully authenticated. Please create your credentials.'
        // ]);

        return redirect()->route('credential.registration.create', $this->intentQueryForFcFormLinks())->with([
            'sweet_success' => 'You have been successfully authenticated. Please create your credentials.',
        ]);
    }

    // Show the registration form
    public function credential_index(Request $request)
    {
        $this->fcRegistrationIntent->ingestFormQuery($request);

        $mobile = session('fc_user_mobile');
        $webAuth = session('fc_user_web_auth');
        if ($mobile && $webAuth) {
            $registration = DB::table('fc_registration_master')
                ->where('contact_no', $mobile)
                ->where('web_auth', $webAuth)
                ->first();

            if ($registration && ($blocked = $this->rosterGuard->registrationBlockedReason($registration))) {
                return $this->redirectToChoosePathWithWarning($blocked);
            }
        }

        return view('fc.credentials');
    }

    // Store user credentials
    public function credential_store(Request $request)
    {
        // The mobile must be the one verify() put in the session after a correct OTP.
        // The posted reg_mobile is client-controlled: trusting it let anyone stage a
        // username/password on any roster row without an OTP.
        $verifiedMobile = trim((string) session('fc_user_mobile', ''));
        if ($verifiedMobile === '') {
            return redirect()
                ->route('verify.authindex', $this->intentQueryForFcFormLinks())
                ->withErrors(['reg_mobile' => 'Please verify your mobile number with OTP before creating credentials.']);
        }

        $request->merge([
            'reg_name' => Str::lower(trim((string) $request->input('reg_name', ''))),
            'reg_mobile' => $verifiedMobile,
        ]);

        $request->validate([
            'reg_name' => [
                'required',
                'string',
                'min:6',
                'max:20',
                'lowercase',
                'regex:/^(?=.{6,20}$)(?!.*[_.]{2})[a-z][a-z0-9._]*[a-z0-9]$/',
                'unique:user_credentials,user_name',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    // Exclude the applicant's own roster row, matched on the mobile
                    // they submitted. Read from $request rather than the request()
                    // helper so this sees the same merged input as the rest of the
                    // rule set.
                    $mobile = trim((string) $request->input('reg_mobile', ''));

                    // Without a usable mobile there is no "own row" to exclude, and
                    // Laravel compiles a null binding to `contact_no IS NOT NULL`,
                    // which would match the applicant's own row and report a false
                    // "username already taken". reg_mobile carries its own
                    // required|digits:10 rules, so the submission still fails — just
                    // with the correct message instead of two.
                    if ($mobile === '') {
                        return;
                    }

                    $takenOnRoster = DB::table('fc_registration_master')
                        ->where('user_id', $value)
                        ->where('contact_no', '!=', $mobile)
                        ->exists();
                    if ($takenOnRoster) {
                        $fail('The username has already been taken.');
                    }
                },
            ],

            'reg_mobile' => 'required|digits:10',

            'reg_password' => [
                'required',
                'string',
                'min:8',
                // Strong password policy (CWE-521): upper + lower + number + special char.
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'reg_confirm_password' => 'required|same:reg_password',
        ], [
            'reg_name.regex' => 'Username must be lowercase, start with a letter, and may contain letters, numbers, dots, and underscores. No consecutive dots/underscores or ending with a special character.',
            'reg_name.lowercase' => 'Username must not contain capital letters.',
            'reg_name.unique' => 'The username has already been taken.',
            'reg_mobile.required' => 'Mobile number is required.',
            'reg_mobile.digits' => 'Mobile number must be 10 digits.',
            'reg_password.min' => 'The password must be at least 8 characters.',
            'reg_password.regex' => 'Password must include uppercase, lowercase, a number and a special character.',
            'reg_confirm_password.same' => 'The confirm password and password must match.',
        ], [
            // Define custom field labels
            'reg_name' => 'Username',
            'reg_mobile' => 'Mobile number',
            'reg_password' => 'Password',
            'reg_confirm_password' => 'Confirm password',
        ]);


        $registration = DB::table('fc_registration_master')
            ->where('contact_no', $request->reg_mobile)
            ->first();

        if (!$registration) {
            return back()->withErrors(['reg_mobile' => 'No foundation course registration found for this mobile number.'])->withInput();
        }

        if ($blocked = $this->rosterGuard->registrationBlockedReason($registration)) {
            return $this->redirectToChoosePathWithWarning($blocked);
        }

        // Stage credentials only; application_type = 1 is set with is_registered after steps 1 & 2.
        DB::table('fc_registration_master')
            ->where('contact_no', $request->reg_mobile)
            ->update([
                'user_id' => $request->reg_name,
                'password' => Hash::make($request->reg_password),
            ]);

        // A2 SMS + Email (best-effort) — does not affect save/redirect.
        $programmeName = $this->resolvedIntendedProgrammeName()
            ?: (string) config('gupshup.default_programme_name', 'Foundation Course');
        $this->fcNotify->credentialsCreated(
            $request->reg_mobile,
            trim((string) ($registration->display_name ?? '')),
            $programmeName,
            $request->reg_name,
            $request->reg_password,
            isset($registration->pk) ? (int) $registration->pk : null,
            $registration->email ?? null,
        );

        return redirect()->route('fc.login', $this->intentQueryForFcFormLinks())->with(
            'sweet_success',
            'Credentials created successfully. Please log in to complete your registration form.'
        );
    }

    // Show the login form
    public function showLoginForm(Request $request)
    {
        $this->fcRegistrationIntent->ingestFormQuery($request);

        return view('fc.fc_login'); // Adjust to your login blade path
    }

    // Log the foundation-course (staged) user out and return to the FC login page.
    // session()->invalidate() flushes the staged roster pk, so the user is fully signed out.
    public function logout(Request $request)
    {
        // Capture the programme (?form=) token before invalidating the session so the
        // trainee returns to the same login URL they logged out from.
        $formQuery = $this->fcRegistrationIntent->formQueryForHeaderLinks($request);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('fc.login', $formQuery);
    }

    //user login verification
    public function verifyLogin(Request $request, FcRosterAuthService $rosterAuth)
    {
        // Validate input
        $request->validate([
            'reg_name' => 'required|string',
            'reg_password' => 'required|string',
            'captcha' => 'required|captcha',
        ], [
            'captcha.required' => 'Please enter the captcha code.',
            'captcha.captcha'  => 'The captcha you entered is incorrect. Please try again.',
        ]);

        // The login page encrypts reg_password (AES-256-CBC) in the browser before
        // POST, so the field is not literal plaintext in an intercepting proxy. Undo
        // that here. When no key is configured (or the client sent plaintext), this
        // returns the value unchanged so logins keep working during rollout.
        $plainPassword = $this->decryptLoginPassword($request->input('reg_password'));

        $regName = $rosterAuth->normalizeLoginUsername($request->reg_name);

        $intentFormId = session(FcRegistrationIntentService::SESSION_FORM_ID);
        $intentSetAt = session(FcRegistrationIntentService::SESSION_FORM_SET_AT);
        $intentFormId = is_numeric($intentFormId) ? (int) $intentFormId : null;
        $intentSetAt = is_numeric($intentSetAt) ? (int) $intentSetAt : null;

        if ($rosterAuth->usernameExistsInUserCredentials($regName)) {
            return back()->withErrors([
                'reg_name' => 'User already exists. Your account has been migrated — please use the main login page.',
            ])->withInput();
        }

        // ── Lockout check (CWE-307): 5 attempts → 15-minute lock ─────────────
        $rosterRow = DB::table('fc_registration_master')
            ->where('user_id', $regName)
            ->first();

        if ($rosterRow) {
            if ($rosterRow->locked_until && now()->lt($rosterRow->locked_until)) {
                $minutesLeft = (int) ceil(now()->diffInSeconds($rosterRow->locked_until) / 60);
                return back()->withErrors([
                    'login' => "Account locked due to too many failed login attempts. Try again in {$minutesLeft} minute(s).",
                ])->withInput();
            }
        }

        // FC login: authenticate only against fc_registration_master (main /login uses user_credentials).
        $roster = $rosterAuth->findStagedRosterByLogin($regName);
        if ($roster && $rosterAuth->verifyStagedPassword($roster, $plainPassword)) {
            // Reset lockout counters on success
            DB::table('fc_registration_master')
                ->where('pk', $roster->pk)
                ->update(['failed_login_attempts' => 0, 'locked_until' => null]);

            $this->fcRegistrationIntent->forgetIntent();
            $rosterAuth->establishStagedSession($roster);

            return $this->fcRegistrationIntent->redirectAfterFcWebLogin($intentFormId, $intentSetAt);
        }

        // Record failed attempt
        if ($rosterRow) {
            $attempts = ((int) $rosterRow->failed_login_attempts) + 1;
            DB::table('fc_registration_master')
                ->where('pk', $rosterRow->pk)
                ->update([
                    'failed_login_attempts' => $attempts,
                    'locked_until'          => $attempts >= 5 ? now()->addMinutes(15) : null,
                ]);
        }

        return back()->withErrors(['login' => 'Invalid username or password.'])->withInput();
    }

    /**
     * Decrypt the AES-256-CBC login password produced by the login page (CryptoJS),
     * mirroring fc_login.blade.php: same key (config app.password_enc_key, base64 →
     * 32 bytes) and the same fixed IV.
     *
     * Rollout-safe fallbacks (all return the input unchanged, never break login):
     *  - key not configured / malformed  → treat input as plaintext (logged once)
     *  - input is not valid base64        → '' (auth fails naturally)
     *  - decrypt fails (wrong/plain data) → '' (auth fails naturally)
     */
    private function decryptLoginPassword(?string $cipher): string
    {
        $cipher = (string) $cipher;
        if ($cipher === '') {
            return '';
        }

        $b64Key = (string) config('app.password_enc_key');
        if ($b64Key === '') {
            // Key not set yet — the client also skips encryption in this state, so the
            // value really is plaintext. Keep login working; surface the misconfig.
            logger()->warning('PASSWORD_ENC_KEY not set; FC login password treated as plaintext.');
            return $cipher;
        }

        $key = base64_decode($b64Key, true);
        if ($key === false || strlen($key) !== 32) {
            logger()->warning('PASSWORD_ENC_KEY is not a base64-encoded 32-byte key; FC login treated as plaintext.');
            return $cipher;
        }

        $raw = base64_decode($cipher, true);
        if ($raw === false) {
            return '';
        }

        $plain = openssl_decrypt($raw, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, '1234567890123456');

        return $plain === false ? '' : $plain;
    }

    // FC Form Show (session-based auth for FC users)
    public function fcFormShow($formId)
    {
        $form = DB::table('local_form')->where('id', $formId)->first();
        if (!$form) abort(404, 'Form not found');

        $parentFormId = ($form->parent_id && $form->parent_id != 0) ? $form->parent_id : $form->id;

        $childForms = DB::table('local_form')
            ->where('parent_id', $parentFormId)
            ->where('visible', 1)
            ->orderBy('sortorder')
            ->get();

        if (($form->parent_id == 0 || $form->parent_id == null) && $childForms->isNotEmpty()) {
            return redirect()->route('fc.form.show', $childForms->first()->id);
        }

        $fields = DB::table('form_data')
            ->where('formid', $form->id)
            ->orderBy('id')
            ->orderBy('row_index')
            ->orderBy('col_index')
            ->get();

        $fieldsBySection = [];
        $gridFields = [];
        foreach ($fields as $field) {
            if ($field->format === 'table') {
                $fieldsBySection[$field->section_id][$field->row_index][$field->col_index] = $field;
            } else {
                $gridFields[$field->section_id][] = $field;
            }
        }

        $sections = DB::table('form_sections')
            ->where('formid', $form->id)
            ->get();

        $headersBySection = [];
        foreach ($fields as $field) {
            if ($field->format === 'table') {
                $headersBySection[$field->section_id][$field->col_index] = $field->header;
            }
        }

        $fcUserId = session('fc_user_id');
        $submissions = DB::table('fc_registration_master')
            ->where('formid', $form->id)
            ->where('uid', $fcUserId)
            ->get()
            ->keyBy('fieldname');

        $data = DB::table('registration_logo')->first();
        $fcMode = true;

        return view('admin.forms.show', compact(
            'form', 'data', 'childForms', 'sections',
            'fieldsBySection', 'gridFields', 'headersBySection',
            'submissions', 'fcMode'
        ));
    }

    // FC Form Submit (session-based auth for FC users)
    public function fcFormSubmit(Request $request, $formId)
    {
        try {
            $userId = session('fc_user_id');
            $timestamp = now()->timestamp;

            $existingSubmission = DB::table('fc_registration_master')
                ->where('formid', $formId)
                ->where('uid', $userId)
                ->first();

            $dynamicFields = [];
            foreach ($request->all() as $key => $value) {
                if (Str::startsWith($key, 'field_')) {
                    if ($value instanceof UploadedFile) {
                        $request->validate([$key => 'file|mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx|max:5120']);
                        $filename = time() . '_' . $value->getClientOriginalName();
                        $path = $value->storeAs('form-uploads', $filename, 'public');
                        $dynamicFields[Str::replaceFirst('field_', '', $key)] = $path;
                    } elseif (is_array($value)) {
                        $dynamicFields[Str::replaceFirst('field_', '', $key)] = implode(',', $value);
                    } else {
                        $dynamicFields[Str::replaceFirst('field_', '', $key)] = $value;
                    }
                }
            }

            if (!empty($dynamicFields)) {
                $dynamicFields['formid'] = $formId;
                $dynamicFields['uid'] = $userId;
                $dynamicFields['timecreated'] = $timestamp;

                if ($existingSubmission) {
                    DB::table('fc_registration_master')
                        ->where('formid', $formId)
                        ->where('uid', $userId)
                        ->update($dynamicFields);
                } else {
                    DB::table('fc_registration_master')->insert($dynamicFields);
                }
            }

            $tableDataInserted = false;
            $headers_table_data_values = [];
            foreach ($request->all() as $key => $value) {
                if (preg_match('/^header_(\d+)_(\d+)$/', $key, $matches)) {
                    $sectionId = (int)$matches[1];
                    $colIndex = (int)$matches[2];
                    $headers_table_data_values[$sectionId]['headers'][$colIndex] = $value;
                }
                if (preg_match('/^table_(\d+)_(\d+)_(\d+)$/', $key, $matches)) {
                    $sectionId = (int)$matches[1];
                    $rowIndex = (int)$matches[2];
                    $colIndex = (int)$matches[3];
                    $headers_table_data_values[$sectionId]['values'][$rowIndex][$colIndex] = $value;
                }
            }

            DB::table('form_submission_tabledata')
                ->where('formid', $formId)
                ->where('uid', $userId)
                ->delete();

            foreach ($headers_table_data_values as $sectionId => $sectionData) {
                $headers = $sectionData['headers'] ?? [];
                $values = $sectionData['values'] ?? [];
                foreach ($values as $rowIndex => $cols) {
                    foreach ($cols as $colIndex => $columnValue) {
                        $columnKey = $headers[$colIndex] ?? 'column_' . $colIndex;
                        $fieldType = 'text';
                        $filePath = null;
                        $valueKey = "table_{$sectionId}_{$rowIndex}_{$colIndex}";

                        if ($request->hasFile($valueKey)) {
                            $filePath = $request->file($valueKey)->store('form-uploads' . $formId . $userId, 'public');
                            $fieldType = 'file';
                            $columnValue = null;
                        } elseif (is_array($columnValue)) {
                            $fieldType = 'checkbox';
                            $columnValue = implode(',', array_map('trim', $columnValue));
                        } elseif (in_array($columnValue, ['on', 'off', '1', '0'], true)) {
                            $fieldType = 'checkbox';
                            $columnValue = ($columnValue === 'on' || $columnValue === '1') ? 1 : 0;
                        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $columnValue)) {
                            $fieldType = 'date';
                        } elseif (filter_var($columnValue, FILTER_VALIDATE_EMAIL)) {
                            $fieldType = 'email';
                        } elseif (in_array($columnValue, ['male', 'female', 'other'], true)) {
                            $fieldType = 'radio';
                        } elseif (strlen($columnValue) > 100) {
                            $fieldType = 'textarea';
                        }

                        DB::table('form_submission_tabledata')->insert([
                            'formid' => $formId,
                            'uid' => $userId,
                            'section_id' => $sectionId,
                            'row_index' => $rowIndex,
                            'col_index' => $colIndex,
                            'column_key' => $columnKey,
                            'field_type' => $fieldType,
                            'column_value' => $columnValue,
                            'file_path' => $filePath,
                            'timecreated' => $timestamp,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $tableDataInserted = true;
                    }
                }
            }

            if (!$dynamicFields && !$tableDataInserted) {
                return redirect()->back()->with('error', 'Nothing to submit.');
            }

            return redirect()->back()->with('success', 'Form submitted successfully!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'An error occurred while submitting the form. Please try again later.');
        }
    }

    //choose path
    // public function choosePath()
    // {
    //     $pathPage = PathPage::with(['faqs' => function ($query) {
    //         $query->take(5); // Load only 5 FAQs
    //     }])->first();

    //     return view('fc.path', compact('pathPage'));
    // }


    public function choosePath(Request $request)
    {
        $this->fcRegistrationIntent->ingestFormQuery($request);

        $pathPage = PathPage::first();

        // Defaults
        $showRegistration = false;
        $showExemption    = false;

        if ($pathPage) {
            $today = Carbon::today();

            // Only allow registration if course dates are valid
            if (
                $pathPage->course_start_date &&
                $pathPage->course_end_date &&
                $pathPage->registration_start_date &&
                $pathPage->registration_end_date &&
                $pathPage->course_end_date->gt($pathPage->course_start_date) &&
                $today->between($pathPage->registration_start_date, $pathPage->registration_end_date)
            ) {
                $showRegistration = true;
            }

            // Only allow exemption if registration start exists and within course
            if (
                $pathPage->exemption_start_date &&
                $pathPage->exemption_end_date &&
                $today->between($pathPage->exemption_start_date, $pathPage->exemption_end_date)
            ) {
                $showExemption = true;
            }
        }

        $intentQuery = $this->intentQueryForFcFormLinks();

        return view('fc.path', compact('pathPage', 'showRegistration', 'showExemption', 'intentQuery'));
    }

    /**
     * @return array<string, string>
     */
    private function intentQueryForFcFormLinks(): array
    {
        $id = session(FcRegistrationIntentService::SESSION_FORM_ID);
        if (! is_numeric($id) || (int) $id < 1) {
            return [];
        }

        return ['form' => FcEncryptedFormId::encode((int) $id)];
    }



    // path page method

    public function pathPageForm()
    {
        $pathPage = PathPage::with('faqs')->first(); // Only one record expected
        return view('admin.forms.path', compact('pathPage'));
    }

    // Save or update path page
    public function pathPageSave(Request $request)
    {

        $oneDayBeforeEnd   = $request->course_end_date
            ? Carbon::parse($request->course_end_date)->subDay()->toDateString()
            : null;

        $oneDayBeforeStart = $request->course_start_date
            ? Carbon::parse($request->course_start_date)->subDay()->toDateString()
            : null;

        $request->validate([
            'register_course'    => 'required|string',
            'apply_exemption'    => 'required|string',
            'already_registered' => 'required|string',
            'guidelines'         => 'required|string',

            // Course Dates
            // No after_or_equal:today on any of these — an admin has to be able to record a
            // course or registration window that already began (back-dating). Every rule
            // BETWEEN the dates is unchanged and still enforced here.
            'course_start_date'  => ['required', 'date'],
            'course_end_date'    => ['required', 'date', 'after:course_start_date'],

            // Registration Dates
            'registration_start_date' => [
                'nullable',
                'date',
                'before:course_start_date', // strictly before course start date
            ],
            'registration_end_date' => [
                'nullable',
                'date',
                'after_or_equal:registration_start_date',
                'before_or_equal:' . $oneDayBeforeStart, // course_start_date - 1 day
            ],


            // Exemption Dates
            'exemption_start_date' => [
                'nullable',
                'date',
            ],
            'exemption_end_date' => [
                'nullable',
                'date',
                'after_or_equal:exemption_start_date',
                'before_or_equal:' . $oneDayBeforeEnd, // <= course_end_date - 1
            ],

            // FAQs
            'faq_header.*'  => 'nullable|string',
            'faq_content.*' => 'nullable|string',
        ]);


        DB::beginTransaction();

        try {
            $existingPage = PathPage::first();

            $pathPage = PathPage::updateOrCreate(
                ['id' => $existingPage?->id],
                [
                    'register_course'       => $request->register_course,
                    'apply_exemption'       => $request->apply_exemption,
                    'already_registered'    => $request->already_registered,
                    'guidelines'            => $request->guidelines,

                    'course_start_date'     => $request->course_start_date ? Carbon::parse($request->course_start_date)->format('Y-m-d') : null,
                    'course_end_date'       => $request->course_end_date ? Carbon::parse($request->course_end_date)->format('Y-m-d') : null,

                    'registration_start_date' => $request->registration_start_date ? Carbon::parse($request->registration_start_date)->format('Y-m-d') : null,
                    'registration_end_date'   => $request->registration_end_date ? Carbon::parse($request->registration_end_date)->format('Y-m-d') : null,

                    'exemption_start_date' => $request->exemption_start_date ? Carbon::parse($request->exemption_start_date)->format('Y-m-d') : null,
                    'exemption_end_date'   => $request->exemption_end_date ? Carbon::parse($request->exemption_end_date)->format('Y-m-d') : null,
                ]
            );

            // Remove old FAQs
            $pathPage->faqs()->delete();

            // Re-insert FAQs
            foreach ($request->faq_header ?? [] as $index => $header) {
                $content = $request->faq_content[$index] ?? null;
                if ($header || $content) {
                    PathPageFaq::create([
                        'path_page_id' => $pathPage->id,
                        'header'       => $header,
                        'content'      => $content,
                    ]);
                }
            }

            DB::commit();
            return back()->with('success', 'Path Page saved successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('PathPage Save Error: ' . $e->getMessage());
            return back()->with('error', 'An error occurred while saving the Path Page.');
        }
    }


    //destroy method for path page faq
    public function destroyFaq($id)
    {
        DB::table('fc_path_page_faqs')->where('id', $id)->delete();

        return back()->with('success', 'FAQ deleted successfully.');
    }

    //all faqs method
    public function allFaqs()
    {
        $faqs = PathPageFaq::all(); // Fetch all FAQs
        return view('fc.all-faqs', compact('faqs'));
    }


    public function showExemptionCategory(Request $request)
    {
        $this->fcRegistrationIntent->ingestFormQuery($request);

        $userMobile = session('fc_user_mobile');
        $webAuth = session('fc_user_web_auth');
        if ($userMobile && $webAuth) {
            $registration = DB::table('fc_registration_master')
                ->where('contact_no', $userMobile)
                ->where('web_auth', $webAuth)
                ->first();

            if ($registration && ($blocked = $this->rosterGuard->exemptionBlockedReason($registration))) {
                return $this->redirectToChoosePathWithWarning($blocked);
            }
        }

        $exemptions = DB::table('fc_exemption_master')
            ->where('is_notice', false)
            ->where('visible', true)
            ->orderBy('pk')
            ->get();

        // Fetch the important notice
        $notice = DB::table('fc_exemption_master')
            ->where('is_notice', true)
            ->first();

        return view('fc.exemption_category', compact('exemptions', 'notice'));
    }




    public function exemptionIndex()
    {

        $headings = ExemptionCategory::with(['creator', 'updater'])
            ->where('is_notice', 0)
            ->paginate(10);

        $notice = ExemptionCategory::with(['creator', 'updater'])
            ->where('is_notice', true)
            ->first();

        return view('admin.forms.exemption_category', compact('headings', 'notice'));
    }


    public function exemptionCreate()
    {
        return view('admin.forms.exemption.exemption_cat_create');
    }

    // Store new heading and subheading
    public function exemptionStore(Request $request)
    {
        $request->validate([
            'Exemption_name' => 'required|string|max:255',
            'description' => 'required|string',
        ]);


        DB::table('fc_exemption_master')->insert([
            'Exemption_name' => $request->Exemption_name,
            'description' => $request->description,
            'is_notice' => false,
            'created_by' => auth()->check() ? auth()->id() : null,
            // 'modified_by' => auth()->check() ? auth()->id() : null,
            'Created_date' => now(),
        ]);

        return redirect()->route('admin.exemptionIndex')->with('success', 'Exemption category added successfully.');
    }

    // Show form to edit heading/description
    public function exemptionEdit($id)
    {

        $item = DB::table('fc_exemption_master')
            ->where('pk', $id)
            ->where('is_notice', false)
            ->first();

        if (!$item) {
            return redirect()->route('admin.exemptionIndex')->with('error', 'Entry not found.');
        }

        return view('admin.forms.exemption.exemption_cat_edit', compact('item'));
    }

    // Update heading/description
    public function exemptionUpdate(Request $request, $id)
    {
        $request->validate([
            'Exemption_name' => 'required|string|max:255',
            'description' => 'required|string'
        ]);

        DB::table('fc_exemption_master')->where('pk', $id)->update([
            'Exemption_name' => $request->Exemption_name,
            'description' => $request->description,
            'modified_by' => auth()->check() ? auth()->user()->id : null,
            'Modified_date' => now(),
        ]);


        return redirect()->route('admin.exemptionIndex')->with('success', 'Exemption category updated successfully.');
    }

    // Update or create the important notice
    public function exemptionUpdateNotice(Request $request)
    {
        $request->validate([
            'important_notice' => 'required|string',
        ]);

        $existingNotice = DB::table('fc_exemption_master')->where('is_notice', true)->first();

        if ($existingNotice) {
            // Update existing notice
            DB::table('fc_exemption_master')->where('pk', $existingNotice->pk)->update([
                'description' => $request->important_notice,
                'Modified_by' => auth()->check() ? auth()->user()->id : null,
                'Modified_date' => now(),
            ]);
        } else {
            // Insert new notice
            DB::table('fc_exemption_master')->insert([
                'Exemption_name' => 'Important Notice',
                'description' => $request->important_notice,
                'is_notice' => true,
                'created_by' => auth()->check() ? auth()->user()->id : null,
                'Created_date' => now(),
            ]);
        }

        return redirect()->route('admin.exemptionIndex')->with('success', 'Important notice updated successfully.');
    }

    //show exemption application form
    public function exemptionApplication($id)
    {
        $exemption = DB::table('fc_exemption_master')
            ->where('pk', $id)
            ->where('visible', 1)
            ->first();

        if (!$exemption) {
            abort(404, 'Exemption category not found.');
        }

        // "Registered but Now Seeking Exemption" is a chooser, not a form of its own:
        // show the OTHER exemption categories and let the user pick one, which opens
        // that category's existing application form (no new form, same save flow).
        // View-only change — the save logic and flag handling are untouched.
        if (stripos((string) $exemption->Exemption_name, 'now seeking exemption') !== false) {
            $otherCategories = DB::table('fc_exemption_master')
                ->where('visible', 1)
                ->where('is_notice', false)
                ->where('pk', '!=', $exemption->pk)
                ->orderBy('pk')
                ->get()
                ->reject(fn ($c) => stripos((string) $c->Exemption_name, 'now seeking exemption') !== false)
                ->values();

            return view('fc.exemption_registered_select', [
                'exemption'       => $exemption,
                'otherCategories' => $otherCategories,
            ]);
        }

        return view('fc.exemption_application', [
            'exemption' => $exemption,
            'medicalDocMaxKb' => self::MEDICAL_DOC_MAX_KB,
            'medicalDocMaxBytes' => self::MEDICAL_DOC_MAX_KB * 1024,
        ]);
    }

    // apply exemption store
    public function apply_exemptionstore(Request $request)
    {
        $rules = [
            'ex_mobile' => 'required|digits_between:7,15',
            'reg_web_code' => 'required|string|no_html',
            'exemption_category' => 'required|exists:fc_exemption_master,Pk',
            'captcha' => 'required|captcha',
            'course' => 'nullable|string|max:255|no_html',   // Blade field -> DB previous_fc_course_name
            'year' => 'nullable|digits:4',           // Blade field -> DB fc_date
            'institution_name' => 'nullable|string|max:255|no_html', // Blade field -> DB previous_fc_institution_name
            'roll_number' => 'nullable|string|max:50|no_html', // Blade field -> DB appearing_roll_no
        ];

        // Custom error messages
        $messages = [
            'ex_mobile.required' => 'Mobile number is required.',
            'ex_mobile.digits_between' => 'Mobile number must be between 7 and 15 digits.',

            'reg_web_code.required' => 'Web authentication code is required.',
            'reg_web_code.string' => 'Web authentication code must be a valid string.',

            'exemption_category.required' => 'Please select an exemption category.',
            'exemption_category.exists' => 'The selected exemption category is invalid.',

            'captcha.required' => 'Captcha is required.',
            'captcha.captcha' => 'The captcha you entered is incorrect. Please try again.',
            'course.string' => 'Course name must be a valid string.',
            'year.digits' => 'Year must be a valid 4-digit year.',
            'institution_name.string' => 'Institution name must be a valid string.',
            'roll_number.string' => 'Roll number must be a valid string.',
        ];

        $exemption = DB::table('fc_exemption_master')
            ->where('Pk', $request->exemption_category)
            ->first();

        if ($request->hasFile('medical_doc')) {
            $ext = strtolower($request->file('medical_doc')->getClientOriginalExtension());
            if (in_array($ext, ['xls', 'xlsx'])) {
                return redirect()->back()
                    ->withErrors(['medical_doc' => 'Excel files are not allowed.'])
                    ->withInput();
            }
        }

        if ($exemption && stripos($exemption->Exemption_name, 'completed foundation course') !== false) {
            $rules['course'] = 'required|string|max:255|no_html';
            $rules['year'] = 'required|digits:4';
            $rules['institution_name'] = 'required|string|max:255|no_html';
            // Completion certificate of the previously attended Foundation Course. Same file
            // rules as the medical document: type + size, single extension, and byte-level
            // inspection for script/macro content (this is a public, unauthenticated upload).
            $rules['fc_prev_comp_doc'] = [
                'required', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:'.self::MEDICAL_DOC_MAX_KB,
                new SingleFileExtension(),
                new SafeUploadedDocument(['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png']),
            ];
            $messages['course.required'] = 'Course name is required for this exemption category.';
            $messages['year.required'] = 'Year is required for this exemption category.';
            $messages['institution_name.required'] = 'Institution name is required for this exemption category.';
            $messages['fc_prev_comp_doc.required'] = 'The Foundation Course completion certificate is required for this exemption category.';
            $messages['fc_prev_comp_doc.max'] = 'The completion certificate must not be larger than '.(self::MEDICAL_DOC_MAX_KB / 1024).' MB.';
            $messages['fc_prev_comp_doc.mimes'] = 'The completion certificate must be PDF, Word (.doc, .docx), JPG, JPEG, or PNG.';
        }

        // Match "Medical Grounds" (and any medical-named category) — the previous exact
        // `=== 'medical'` never matched the real category name, so the file rules below
        // (required / type / size / active-content / double-extension) were skipped.
        if ($exemption && stripos($exemption->Exemption_name, 'medical') !== false) {
            $rules['medical_doc'] = [
                'required', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:'.self::MEDICAL_DOC_MAX_KB,
                new SingleFileExtension(),                                   // block double extension (name.pdf.pdf)
                new SafeUploadedDocument(['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png']), // verify bytes; block script/macro/active content
            ];
            $messages['medical_doc.required'] = 'Medical exemption document is required for medical exemptions.';
            $messages['medical_doc.max'] = 'Medical document must not be larger than '.(self::MEDICAL_DOC_MAX_KB / 1024).' MB.';
            $messages['medical_doc.mimes'] = 'Medical document must be PDF, Word (.doc, .docx), JPG, JPEG, or PNG.';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('captcha_refresh', true);
        }

        // Check against fc_registration_master
        $registration = DB::table('fc_registration_master')
            ->where('contact_no', $request->ex_mobile)
            ->where('web_auth', $request->reg_web_code)
            ->first();

        if (!$registration) {
            return redirect()->back()
                ->withErrors(['reg_web_code' => 'Invalid Web Code or Mobile Number.'])
                ->withInput();
        }

        if ($blocked = $this->rosterGuard->exemptionBlockedReason($registration)) {
            return $this->redirectToChoosePathWithWarning($blocked);
        }

        $username = $registration->user_id ?? null;

        $medicalDocPath = null;
        if ($request->hasFile('medical_doc') && $request->file('medical_doc')->isValid()) {
            $medicalDocPath = $request->file('medical_doc')->store('medical_docs', 'public');
        }

        $prevFcDocPath = null;
        if ($request->hasFile('fc_prev_comp_doc') && $request->file('fc_prev_comp_doc')->isValid()) {
            $prevFcDocPath = $request->file('fc_prev_comp_doc')->store('previous_fc_docs', 'public');
        }

        $registrationValues = [
            'user_id' => $username,
            'fc_exemption_master_pk' => $request->exemption_category,
            'previous_fc_course_name' => !empty($request->course) ? $request->course : null,
            'fc_date'                 => !empty($request->year) ? $request->year : null,
            'previous_fc_institution_name' => !empty($request->institution_name) ? $request->institution_name : null,
            'appearing_roll_no'       => !empty($request->roll_number) ? $request->roll_number : null,
        ];

        // Document columns are written ONLY when a file was actually uploaded. Assigning them
        // unconditionally set the other category's column to NULL on every submission, so a
        // trainee who re-applied under a different category (possible once an admin resets
        // application_type) silently lost the document reference from the first application —
        // the file stayed on disk with nothing pointing at it. The exemption list picks the
        // document that matches the category, so keeping both columns cannot show a stale one.
        if ($medicalDocPath !== null) {
            $registrationValues['medical_exemption_doc'] = $medicalDocPath;
        }

        // Written only when the column exists, so the form keeps working on an environment
        // where 2026_08_02_000000_add_fc_prev_comp_doc_to_fc_registration_master has not run
        // yet (code is routinely deployed ahead of migrations here).
        if ($prevFcDocPath !== null && fc_schema_has_column('fc_registration_master', 'fc_Prev_comp_doc')) {
            $registrationValues['fc_Prev_comp_doc'] = $prevFcDocPath;
        }

        try {
            // Both writes together: without the transaction a failure between them left a row
            // carrying the exemption answers but never marked as an exemption application.
            DB::transaction(function () use ($request, $registrationValues) {
                DB::table('fc_registration_master')->updateOrInsert(
                    [
                        'contact_no' => $request->ex_mobile,
                        'web_auth' => $request->reg_web_code
                    ],
                    $registrationValues
                );

                DB::table('fc_registration_master')
                    ->where('contact_no', $request->ex_mobile)
                    ->where('web_auth', $request->reg_web_code)
                    ->update([
                        'application_type' => FcRosterApplicationGuardService::APPLICATION_EXEMPTION,
                        'exemption_count' => DB::raw('GREATEST(COALESCE(exemption_count, 0), 1)'),
                    ]);
            });
        } catch (\Throwable $e) {
            // The uploads are written to disk before the row exists; drop them rather than
            // leave files nothing will ever reference.
            foreach (array_filter([$medicalDocPath, $prevFcDocPath]) as $orphan) {
                try {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($orphan);
                } catch (\Throwable $ignored) {
                    // Best effort.
                }
            }

            Log::error('FC exemption application save failed', [
                'contact_no' => $request->ex_mobile,
                'message' => $e->getMessage(),
            ]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Your application could not be saved. Please try again, or contact the Academy office if the problem continues.');
        }

        // C1 SMS (best-effort via Gupshup/log driver) — does not affect save/redirect.
        $programmeName = $this->resolvedIntendedProgrammeName()
            ?: (string) config('gupshup.default_programme_name', 'Foundation Course');
        $applicationNo = 'EXM'.now()->format('Y').str_pad((string) ($registration->pk ?? 0), 4, '0', STR_PAD_LEFT);
        $this->fcNotify->exemptionConfirmation(
            $request->ex_mobile,
            trim((string) ($registration->display_name ?? '')),
            $programmeName,
            trim((string) ($exemption->Exemption_name ?? '')),
            $applicationNo,
            isset($registration->pk) ? (int) $registration->pk : null,
        );

        return redirect()->route('fc.thank_you')->with('success', 'Exemption form submitted successfully.');
    }


    //show reset password form
    public function showForgotPasswordForm()
    {
        return view('fc.forgot_password');
    }

    //reset password method
    public function resetPassword(Request $request)
    {
        // @dd($request->all());
        $request->validate([
            'mobile_number' => 'required|digits:10',
            'new_password' => [
                'required',
                'string',
                'min:8',
                // Strong password policy (CWE-521): upper + lower + number + special char.
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'confirm_password' => 'required|same:new_password',
            'otp' => 'required|string',
        ], [
            'new_password.min' => 'The password must be at least 8 characters.',
            'new_password.regex' => 'Password must include uppercase, lowercase, a number and a special character.',
            'confirm_password.same' => 'The confirm password and password must match.',
            'otp.required' => 'Please verify web auth again to receive an OTP.',
        ]);

        // The reset applies only to the roster record verifyWebAuth() matched on mobile + web_auth.
        // Resolving by mobile alone reached every account sharing the number (staff included).
        $verified = session('fc_password_reset');
        if (! is_array($verified) || ($verified['mobile'] ?? null) !== $request->mobile_number || empty($verified['roster_pk'])) {
            return back()
                ->withErrors(['otp' => 'Please verify your mobile number and Web Auth code again to receive a new OTP.'])
                ->withInput($request->only('mobile_number'));
        }

        // Verify-attempt guard: 5 wrong OTPs per number, then a 10-minute cool-down.
        if (($wait = $this->fcOtp->verifyBlockedSeconds('forgot_password', $request->mobile_number)) > 0) {
            return back()
                ->withErrors(['otp' => 'Too many incorrect OTP attempts. Please try again after '.(int) ceil($wait / 60).' minute(s).'])
                ->withInput();
        }

        // A4: a verified forgot_password OTP is mandatory — no bypass when none is pending.
        if (!$this->fcOtp->verify('forgot_password', $request->mobile_number, $request->input('otp'))) {
            $this->fcOtp->registerVerifyFailure('forgot_password', $request->mobile_number);

            return back()
                ->withErrors(['otp' => 'Invalid or expired OTP. Please verify web auth again to receive a new OTP.'])
                ->withInput();
        }

        // Correct OTP — reset the wrong-attempt counter for this number.
        $this->fcOtp->clearVerifyFailures('forgot_password', $request->mobile_number);

        $roster = DB::table('fc_registration_master')
            ->where('pk', (int) $verified['roster_pk'])
            ->where('contact_no', $request->mobile_number)
            ->first();
        $login = trim((string) ($roster->user_id ?? ''));
        if (! $roster || $login === '') {
            return back()
                ->withErrors(['mobile_number' => 'No login credentials were found for this registration.'])
                ->withInput($request->only('mobile_number'));
        }

        $hashed = Hash::make($request->new_password);

        DB::transaction(function () use ($request, $roster, $login, $hashed) {
            // Staged FC login (/fc/login authenticates against the roster row).
            DB::table('fc_registration_master')
                ->where('pk', $roster->pk)
                ->update(['password' => $hashed]);

            // Migrated login (main /login): only this candidate's own row — same user
            // name AND same mobile, never every account that shares the number.
            DB::table('user_credentials')
                ->where('user_name', $login)
                ->where('mobile_no', $request->mobile_number)
                ->update(['jbp_password' => $hashed]);
        });

        $request->session()->forget('fc_password_reset');

        return redirect()->route('fc.login', $this->intentQueryForFcFormLinks())
            ->with('sweet_success', 'Password reset successful. Please login with new credentials.');
    }

    //verify web auth forgot password
    public function verifyWebAuth(Request $request)
    {

        // @dd($request->all());
        $request->validate([
            'mobile_number' => 'required|digits:10',
            'web_auth' => 'required|string',
        ]);

        // OTP-flooding guard: max 5 sends per number, then a 10-minute cool-down.
        if (($wait = $this->fcOtp->sendBlockedSeconds('forgot_password', $request->mobile_number)) > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Too many OTP requests for this number. Please try again after '.(int) ceil($wait / 60).' minute(s).',
            ], 429);
        }

        // Step 1: Check if the mobile number and web_auth exist in fc_registration_master
        $user = DB::table('fc_registration_master')
            ->where('contact_no', $request->mobile_number)
            ->where('web_auth', $request->web_auth)
            ->first();

        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Invalid mobile number or Web Auth code.']);
        }

        // Step 2: the login being reset is this roster row's own user name. It used to be
        // the first user_credentials row with the same mobile — possibly someone else's.
        $loginName = trim((string) ($user->user_id ?? ''));
        if ($loginName === '') {
            return response()->json([
                'success' => false,
                'message' => 'No login credentials have been created for this registration yet. Please create your credentials from the registration page first.',
            ]);
        }

        // Bind the reset to this record; resetPassword() refuses anything else.
        $request->session()->put('fc_password_reset', [
            'mobile' => $request->mobile_number,
            'roster_pk' => (int) $user->pk,
        ]);

        // A4 — send forgot-password OTP after web_auth succeeds (best-effort).
        $this->fcNotify->forgotPasswordOtp(
            $request->mobile_number,
            trim((string) ($user->display_name ?? '')),
            isset($user->pk) ? (int) $user->pk : null,
        );

        // Count this successful send toward the 5-per-number limit.
        $this->fcOtp->registerSend('forgot_password', $request->mobile_number);

        return response()->json([
            'success' => true,
            'user_name' => $loginName,
            'otp_sent' => true,
            'message' => 'OTP sent to your registered mobile number and email address.',
            'validity_minutes' => $this->fcOtp->validityMinutes(),
        ]);
    }

    /**
     * A5 — Send password-change OTP for logged-in / staged FC trainee.
     */
    public function sendPasswordChangeOtp(Request $request)
    {
        $mobile = session('fc_user_mobile') ?: Auth::user()?->mobile_no;
        $mobile = is_string($mobile) ? trim($mobile) : '';

        if ($mobile === '') {
            return response()->json(['success' => false, 'message' => 'Session expired. Please login again.'], 401);
        }

        // OTP-flooding guard: max 5 sends per number, then a 10-minute cool-down.
        if (($wait = $this->fcOtp->sendBlockedSeconds('password_change', $mobile)) > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Too many OTP requests for this number. Please try again after '.(int) ceil($wait / 60).' minute(s).',
            ], 429);
        }

        $registration = DB::table('fc_registration_master')
            ->where('contact_no', $mobile)
            ->orderByDesc('pk')
            ->first();

        if (!$registration) {
            return response()->json(['success' => false, 'message' => 'Registration not found.'], 404);
        }

        $this->fcNotify->passwordChangeOtp(
            $mobile,
            trim((string) ($registration->display_name ?? '')),
            isset($registration->pk) ? (int) $registration->pk : null,
        );

        // Count this successful send toward the 5-per-number limit.
        $this->fcOtp->registerSend('password_change', $mobile);

        return response()->json([
            'success' => true,
            'message' => 'OTP sent to your registered mobile number and email address.',
            'validity_minutes' => $this->fcOtp->validityMinutes(),
        ]);
    }

    /**
     * A5 — Change FC roster password after OTP verification.
     */
    public function changePasswordWithOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|string',
            'new_password' => [
                'required',
                'string',
                'min:8',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'confirm_password' => 'required|same:new_password',
        ], [
            'new_password.regex' => 'Password must include uppercase, lowercase, a number and a special character.',
            'confirm_password.same' => 'The confirm password and password must match.',
        ]);

        $mobile = session('fc_user_mobile') ?: Auth::user()?->mobile_no;
        $mobile = is_string($mobile) ? trim($mobile) : '';

        if ($mobile === '') {
            return back()->withErrors(['otp' => 'Session expired. Please login again.']);
        }

        // Verify-attempt guard: 5 wrong OTPs per number, then a 10-minute cool-down.
        if (($wait = $this->fcOtp->verifyBlockedSeconds('password_change', $mobile)) > 0) {
            return back()
                ->withErrors(['otp' => 'Too many incorrect OTP attempts. Please try again after '.(int) ceil($wait / 60).' minute(s).'])
                ->withInput();
        }

        if (!$this->fcOtp->verify('password_change', $mobile, $request->input('otp'))) {
            $this->fcOtp->registerVerifyFailure('password_change', $mobile);

            return back()->withErrors(['otp' => 'Invalid or expired OTP.'])->withInput();
        }

        // Correct OTP — reset the wrong-attempt counter for this number.
        $this->fcOtp->clearVerifyFailures('password_change', $mobile);

        $hashed = Hash::make($request->new_password);

        DB::transaction(function () use ($mobile, $hashed) {
            $roster = DB::table('fc_registration_master')
                ->where('contact_no', $mobile)
                ->first();
            if ($roster) {
                DB::table('fc_registration_master')
                    ->where('pk', $roster->pk)
                    ->update(['password' => $hashed]);
            }

            DB::table('user_credentials')
                ->where('mobile_no', $mobile)
                ->update(['jbp_password' => $hashed]);
        });

        return back()->with('sweet_success', 'Password changed successfully.');
    }

    // app/Http/Controllers/FoundationCourseController.php



    // public function student_status()
    // {
    //     // Get counts for each status
    //     $notResponded = DB::table('fc_registration_master')
    //                     ->where('admission_status', 0)
    //                     ->count();

    //     $registered = DB::table('fc_registration_master')
    //                   ->where('admission_status', 1)
    //                   ->count();

    //     $exemption = DB::table('fc_registration_master')
    //                  ->where('application_type', 2)
    //                  ->count();

    //     $incomplete = DB::table('fc_registration_master')
    //                   ->where('final_submit', 1)
    //                   ->count();

    //     // Get service-wise counts
    //     $services = DB::table('fc_registration_master')
    //                 ->select('service_master_pk', DB::raw('count(*) as count'))
    //                 ->groupBy('service_master_pk')
    //                 ->get();

    //     // Get data for each tab
    //     $notRespondedData = DB::table('fc_registration_master')
    //                         ->where('admission_status', 0)
    //                         ->select('first_name', 'middle_name', 'last_name', 'service_master_pk', 'rank')
    //                         ->get();

    //     $registeredData = DB::table('fc_registration_master')
    //                      ->where('admission_status', 1)
    //                      ->select('first_name', 'middle_name', 'last_name', 'service_master_pk', 'rank')
    //                      ->get();

    //     $exemptionData = DB::table('fc_registration_master')
    //                     ->where('application_type', 2)
    //                     ->select('first_name', 'middle_name', 'last_name', 'service_master_pk', 'rank')
    //                     ->get();

    //     $incompleteData = DB::table('fc_registration_master')
    //                     ->where('final_submit', 1)
    //                     ->select('first_name', 'middle_name', 'last_name', 'service_master_pk', 'rank')
    //                     ->get();

    //     return view('fc.foundation_course_status', compact(
    //         'notResponded',
    //         'registered',
    //         'exemption',
    //         'incomplete',
    //         'services',
    //         'notRespondedData',
    //         'registeredData',
    //         'exemptionData',
    //         'incompleteData'
    //     ));
    // }

    public function student_status(Request $request)
    {
        $payload = $this->buildStatusPayload($request);

        return view('fc.status', [
            'activeTab' => $payload['activeTab'],
            'counts' => $this->fcRegistrationStatus->counts(),
            // courseMeta dropped with the course title / date line — it read the whole
            // fc_front_pages row on every page load for output that no longer exists.
            'tabMeta' => $payload['tabMeta'],
            'serviceList' => $payload['serviceList'],
            'participants' => $payload['participants'],
            'loggedUserCount' => auth()->check() ? 1 : 0,
        ]);
    }

    public function student_statusFragment(Request $request)
    {
        $payload = $this->buildStatusPayload($request);

        return response()->json([
            'html' => view('fc.status._results', [
                'activeTab' => $payload['activeTab'],
                'tabMeta' => $payload['tabMeta'],
                'serviceList' => $payload['serviceList'],
                'participants' => $payload['participants'],
            ])->render(),
            'tab' => $payload['activeTab'],
            'theme' => $payload['tabMeta']['theme'],
            'list_title' => $payload['tabMeta']['list_title'],
        ]);
    }

    private function buildStatusPayload(Request $request): array
    {
        $activeTab = $this->fcRegistrationStatus->resolveTab($request->query('tab'));
        $page = max(1, (int) $request->query('page', 1));
        $tabMeta = $this->fcRegistrationStatus->tabMeta($activeTab);

        $serviceList = $activeTab === FcRegistrationStatusService::TAB_SERVICE
            ? $this->fcRegistrationStatus->serviceWiseCounts()
            : collect();

        $participants = $activeTab !== FcRegistrationStatusService::TAB_SERVICE
            ? $this->fcRegistrationStatus->participantsForTab($activeTab, 25, $page)
            : null;

        // Service wise Registration Completed: service rows, paginated like the participant tabs.
        // $participants carries the paginator (toolbar + pagination); $serviceList its rows.
        if ($activeTab === FcRegistrationStatusService::TAB_SERVICE_COMPLETED) {
            $participants = $this->fcRegistrationStatus->serviceWiseCompletedCounts(25, $page);
            $serviceList = $participants->getCollection();
        }

        return compact('activeTab', 'tabMeta', 'serviceList', 'participants');
    }
}
