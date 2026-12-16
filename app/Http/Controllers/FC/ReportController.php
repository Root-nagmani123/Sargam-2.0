<?php

namespace App\Http\Controllers\FC;

use App\Http\Controllers\Controller;
use App\Services\FC\FcRegistrationFlowService;
use App\Services\FC\FcStepApplicabilityService;
use App\Services\FC\RegistrationService;
use App\DataTables\FC\FcFormOverviewDataTable;
use App\Models\FC\FcForm;
use App\Models\FC\{
    StudentMasterFirst, StudentMasterSecond, StudentMaster,
    SessionMaster, ServiceMaster, StateMaster, CategoryMaster,
    NewRegistrationBankDetailsMaster, FcJoiningRelatedDocumentsDetailsMaster,
    StudentConfirmMaster, StudentMasterQualificationDetails,
    StudentMasterLanguageKnown, StudentMasterEmploymentDetails,
    FcJoiningRelatedDocumentsMaster
};
use App\Models\FrontPage;
use App\Models\PathPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\Process\Process;
use App\DataTables\FC\FcDescriptiveRollReportDataTable;
use App\DataTables\FC\FcDocumentVerificationReportDataTable;
use App\DataTables\FC\FcHealthRiskReportDataTable;
use App\Exports\FcHealthRiskExport;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    /** @var array<string,string>|null Memoised course/coordinator header (see fcReportCourseHeader). */
    private ?array $fcReportCourseHeader = null;

    /** @var string|false|null Memoised LBSNAA crest data URI; false = not resolved yet. */
    private string|false|null $fcReportLogoDataUri = false;

    // ── 1. Registration Overview (all students, progress status) ─────
    public function overview(Request $request)
    {
        $sessions = SessionMaster::orderByDesc('id')->get();
        $services = DB::table('service_master')
            ->orderBy('service_name')
            ->select('pk', 'service_name', 'service_short_name')
            ->get();
        $states   = StateMaster::orderBy('state_name')->get();

        $query = StudentMaster::with([
                'session',
            ])
            ->leftJoin('student_master_firsts as s1','student_masters.username','=','s1.username')
            ->leftJoin('service_master as svc','s1.service_id','=','svc.pk')
            ->leftJoin('state_masters as st','s1.allotted_state_id','=','st.id')
            ->leftJoin('student_confirm_masters as sc','student_masters.username','=','sc.username')
            ->select(
                'student_masters.username',
                'student_masters.status',
                'student_masters.step1_done',
                'student_masters.step2_done',
                'student_masters.step3_done',
                'student_masters.bank_done',
                'student_masters.travel_done',
                'student_masters.docs_done',
                'student_masters.session_id',
                's1.full_name',
                's1.gender',
                's1.mobile_no',
                's1.email',
                's1.date_of_birth',
                'svc.service_name',
                DB::raw('COALESCE(svc.service_short_name, svc.service_name) as service_code'),
                's1.cadre',
                'st.state_name as allotted_state',
                'sc.declaration_accepted',
                'sc.confirmed_at',
                DB::raw('(CASE WHEN student_masters.step1_done=1 THEN 1 ELSE 0 END +
                          CASE WHEN student_masters.step2_done=1 THEN 1 ELSE 0 END +
                          CASE WHEN student_masters.step3_done=1 THEN 1 ELSE 0 END +
                          CASE WHEN student_masters.bank_done=1 THEN 1 ELSE 0 END +
                          CASE WHEN student_masters.travel_done=1 THEN 1 ELSE 0 END +
                          CASE WHEN student_masters.docs_done=1 THEN 1 ELSE 0 END) as steps_done')
            );

        // Filters
        if ($request->filled('session_id')) {
            $query->where('student_masters.session_id', $request->session_id);
        }
        if ($request->filled('status')) {
            $query->where('student_masters.status', $request->status);
        }
        if ($request->filled('service_id')) {
            $query->where('s1.service_id', $request->service_id);
        }
        if ($request->filled('state_id')) {
            $query->where('s1.allotted_state_id', $request->state_id);
        }
        if ($request->filled('gender')) {
            $query->where('s1.gender', $request->gender);
        }
        if ($request->filled('search')) {
            $s = '%'.$request->search.'%';
            $query->where(function($q) use ($s) {
                $q->where('student_masters.username','like',$s)
                  ->orWhere('s1.full_name','like',$s)
                  ->orWhere('s1.mobile_no','like',$s)
                  ->orWhere('s1.email','like',$s);
            });
        }

        $students = $query->orderBy('s1.full_name')->paginate(50)->withQueryString();

        // Summary counts
        $summary = [
            'total'      => StudentMaster::count(),
            'submitted'  => StudentMaster::where('status','SUBMITTED')->count(),
            'confirmed'  => StudentConfirmMaster::where('declaration_accepted',1)->count(),
            'incomplete' => StudentMaster::where('status','INCOMPLETE')->count(),
            'step1_done' => StudentMaster::where('step1_done',1)->count(),
            'step2_done' => StudentMaster::where('step2_done',1)->count(),
            'step3_done' => StudentMaster::where('step3_done',1)->count(),
            'bank_done'   => StudentMaster::where('bank_done', 1)->count(),
            'travel_done' => StudentMaster::where('travel_done', 1)->count(),
            'docs_done'   => StudentMaster::where('docs_done', 1)->count(),
        ];

        return view('fc.report.overview', compact(
            'students','summary','sessions','services','states'
        ));
    }

    // ── 1b. Form-specific dynamic overview (any form, any step count) ──
    public function formOverview(Request $request, FcForm $form)
    {
        $dataTable    = new FcFormOverviewDataTable($form);

        // DataTables server-side AJAX → return JSON (same table + filter logic as before).
        if ($request->ajax()) {
            return $dataTable->ajax();
        }

        $steps        = $dataTable->steps;
        $totalSteps   = $dataTable->totalSteps;
        $trackerTable = $form->trackerStorageTable();
        $userKey      = $form->user_identifier ?: 'user_id';

        // Summary counts — always computed from DB (not paginated), in ONE aggregate
        // query. This used to be a count() per step inside a foreach (G5) plus two more,
        // and "Complete" required every tracker column = 1, which no trainee with a
        // not-applicable step could ever satisfy. Each step now reports done + the number
        // of trainees it actually applies to.
        $summary = app(FcStepApplicabilityService::class)
            ->overviewSummary($steps, $trackerTable, $form->id);

        $services = DB::table('service_master')
            ->orderBy('service_name')
            ->select('pk', 'service_name', 'service_short_name')
            ->get();

        return $dataTable->render('fc.report.form-overview', compact(
            'form', 'steps', 'totalSteps', 'summary', 'services', 'userKey'
        ));
    }

    // ── 2. Student Detail View ────────────────────────────────────────
    public function studentDetail(string $username)
    {
        $s1Col  = fc_user_col('student_master_firsts');
        $s2Col  = fc_user_col('student_master_seconds');
        $smCol  = fc_user_col('student_masters');
        $bkCol  = fc_user_col('new_registration_bank_details_masters');
        $scCol  = fc_user_col('student_confirm_masters');
        $sqCol  = fc_user_col('student_master_qualification_details');
        $seCol  = fc_user_col('student_master_employment_details');
        $slCol  = fc_user_col('student_master_language_knowns');

        $step1        = StudentMasterFirst::where($s1Col, $username)->with(['session','service','allottedState'])->first();
        $step2        = StudentMasterSecond::where($s2Col, $username)->with(['category','religion','permState','fatherProfession'])->first();
        $master       = StudentMaster::where($smCol, $username)->first();
        $bank         = NewRegistrationBankDetailsMaster::where($bkCol, $username)->first();
        $confirmation = StudentConfirmMaster::where($scCol, $username)->first();
        $qualifications = DB::table('student_master_qualification_details')
                           ->where($sqCol, $username)
                           ->get()
                           ->map(function ($row) {
                               $row->qualification_name = $this->fcResolveLookupLabel(
                                   ['qualification_masters', 'qualification_master'],
                                   ['id', 'pk'],
                                   'qualification_name',
                                   $row->qualification_id ?? null
                               );
                               $row->board_name = $this->fcResolveLookupLabel(
                                   ['board_name_masters', 'board_name_master'],
                                   ['id', 'pk'],
                                   'board_name',
                                   $row->board_id ?? null
                               );
                               return $row;
                           });
        $employments  = DB::table('student_master_employment_details')
                          ->leftJoin('job_type_masters','student_master_employment_details.job_type_id','=','job_type_masters.id')
                          ->where("student_master_employment_details.{$seCol}", $username)
                          ->select('student_master_employment_details.*','job_type_masters.job_type_name')
                          ->get();
        $languages    = DB::table('student_master_language_knowns')
                          ->where($slCol, $username)
                          ->get()
                          ->map(function ($row) {
                              $row->language_name = $this->fcResolveLookupLabel(
                                  ['language_master', 'language_masters'],
                                  ['id', 'pk'],
                                  'language_name',
                                  $row->language_id ?? null
                              );
                              return $row;
                          });
        abort_unless($step1, 404, "Student '{$username}' not found.");

        $userId      = $username;
        $displayName = trim((string) ($step1->full_name ?? ''))
            ?: trim(implode(' ', array_filter([(string)($step1->first_name ?? ''), (string)($step1->last_name ?? '')])))
            ?: (string) $username;

        // Photo + Step-1 signature for web display. Existence is checked with
        // fc_resolve_storage_file_path() and the URL built by view_file_link(), the same pair
        // the rest of the application uses — a hand-rolled storage/app/public check hid the
        // image on any deployment that keeps uploads elsewhere (e.g. a real public/storage
        // directory where the symlink cannot be created).
        $photoUrl = null;
        if (!empty($step1->photo_path) && fc_resolve_storage_file_path($step1->photo_path) !== null) {
            $photoUrl = view_file_link($step1->photo_path);
        }

        $signatureUrl = null;
        $signaturePath = $this->fcRegistrationSignaturePath($step1, (string) $username);
        if ($signaturePath !== null && fc_resolve_storage_file_path($signaturePath) !== null) {
            $signatureUrl = view_file_link($signaturePath);
        }

        // Course duration (Path Page) + coordinator (Front Page) for the report header.
        $courseHeader = $this->fcReportCourseHeaderForDisplay();
        $lbsnaaLogoUrl = is_file(public_path('images/lbsnaa_logo.jpg')) ? asset('images/lbsnaa_logo.jpg') : null;

        // Form this student is registered under
        $reportForm = ($master?->form_id) ? FcForm::find($master->form_id) : null;

        // Resolve document list: prefer dynamic (new) doc step, fall back to legacy table
        $documentSource = 'legacy';
        $documents      = collect();
        if ($reportForm) {
            $dynamicDocs = app(RegistrationService::class)->dynamicFormDocumentsForDisplay((int) $username, $reportForm);
            if ($dynamicDocs->isNotEmpty()) {
                $documents      = $dynamicDocs;
                $documentSource = 'dynamic';
            }
        }
        if ($documentSource === 'legacy') {
            $documents = app(RegistrationService::class)->joiningDocumentChecklistForDisplay((int) $username);
        }

        // Header meta labels
        $headerMeta = [
            'service_label' => $step1->service?->service_short_name
                            ?? $step1->service?->service_name
                            ?? null,
            'state_label'   => $step1->allottedState?->state_name ?? null,
            'session_label' => $step1->session?->session_name ?? null,
            'email'         => $step1->email ?? null,
        ];

        // Whether every step that APPLIES to this trainee is complete. Requiring all
        // tracker columns = 1 left anyone with a not-applicable step (e.g. Special
        // Assistant without a ph_value) permanently badged INCOMPLETE.
        $registrationComplete = false;
        if ($reportForm && $master) {
            $trackedSteps = $reportForm->activeSteps()
                ->whereNotNull('tracker_column')
                ->orderBy('step_number')
                // Only the columns the applicability check reads (G1) — this replaced a
                // pluck('tracker_column'), so it must not become a SELECT *. The list is owned
                // by FcStepApplicabilityService because applicability_rule has to be selected
                // conditionally: naming it outright throws SQLSTATE[42S22] on any database where
                // 2026_07_27_000000 has not run yet, which breaks this whole page whenever code
                // is deployed ahead of its migrations.
                ->get(FcStepApplicabilityService::stepColumns())
                ->filter(fn ($s) => preg_match('/^[a-zA-Z0-9_]+$/', (string) $s->tracker_column))
                ->values();

            if ($trackedSteps->isNotEmpty()) {
                $registrationComplete = app(FcStepApplicabilityService::class)
                    ->isCompleteForRow($trackedSteps, $master, (int) $userId);
            }
        }

        // Form sections for the detail view (same data as PDF, no sanitisation needed for HTML)
        $sections = app(RegistrationService::class)->buildPdfSectionsFromFormDefinition((int) $username, $reportForm);

        return view('fc.report.student-detail', compact(
            'username','userId','displayName',
            'photoUrl','signatureUrl','courseHeader','lbsnaaLogoUrl',
            'reportForm','headerMeta','registrationComplete',
            'sections',
            'step1','step2','master','bank',
            'documents','documentSource','confirmation','qualifications','employments','languages'
        ));
    }

    /**
     * Standalone per-student Document Verification page.
     *
     * Moved out of the student profile so verification lives behind its own link.
     * The document resolution + verification logic is identical to studentDetail();
     * only the presentation is separated into its own view.
     */
    public function studentDocuments(string $username)
    {
        $s1Col = fc_user_col('student_master_firsts');
        $smCol = fc_user_col('student_masters');

        $step1  = StudentMasterFirst::where($s1Col, $username)->first();
        $master = StudentMaster::where($smCol, $username)->first();

        abort_unless($step1 || $master, 404, "Student '{$username}' not found.");

        $userId      = $username;
        $displayName = trim((string) ($step1->full_name ?? ''))
            ?: trim(implode(' ', array_filter([(string)($step1->first_name ?? ''), (string)($step1->last_name ?? '')])))
            ?: (string) $username;

        // Form this student is registered under
        $reportForm = ($master?->form_id) ? FcForm::find($master->form_id) : null;

        // Resolve document list: prefer dynamic (new) doc step, fall back to legacy table
        $documentSource = 'legacy';
        $documents      = collect();
        if ($reportForm) {
            $dynamicDocs = app(RegistrationService::class)->dynamicFormDocumentsForDisplay((int) $username, $reportForm);
            if ($dynamicDocs->isNotEmpty()) {
                $documents      = $dynamicDocs;
                $documentSource = 'dynamic';
            }
        }
        if ($documentSource === 'legacy') {
            $documents = app(RegistrationService::class)->joiningDocumentChecklistForDisplay((int) $username);
        }

        return view('fc.report.student-documents', compact(
            'username', 'userId', 'displayName', 'reportForm', 'documents', 'documentSource'
        ));
    }

    public function updateStudentDocumentVerification(Request $request, string $username, int $documentMasterId)
    {
        $request->validate([
            'is_verified' => 'nullable|boolean',
            'remarks' => 'nullable|string|max:500',
        ]);

        $docMaster = FcJoiningRelatedDocumentsMaster::where('id', $documentMasterId)
            ->where('is_active', 1)
            ->firstOrFail();

        $doc = FcJoiningRelatedDocumentsDetailsMaster::where(fc_user_col('fc_joining_related_documents_details_masters'), $username)
            ->where('document_master_id', $documentMasterId)
            ->first();

        if (! $doc || ! $doc->is_uploaded) {
            return back()->with('error', "\"{$docMaster->document_name}\" is not uploaded yet, so it cannot be verified.");
        }

        $isVerified = (bool) $request->boolean('is_verified');
        $remarks = trim((string) $request->input('remarks', ''));

        $doc->update([
            'is_verified' => $isVerified,
            'verified_by' => $isVerified ? ((string) (auth()->user()->username ?? auth()->id())) : null,
            'verified_at' => $isVerified ? now() : null,
            'remarks' => $remarks !== '' ? $remarks : null,
        ]);

        return back()->with('success', "\"{$docMaster->document_name}\" verification updated successfully.");
    }

    /**
     * Save admin verification for a dynamic form document field (new form-builder docs).
     * Delegates to RegistrationService::saveDynamicFormDocumentVerification.
     */
    public function updateDynamicFormDocumentVerification(Request $request, int $userId, int $formFieldId)
    {
        $request->validate([
            'is_verified' => 'nullable|boolean',
            'remarks' => 'nullable|string|max:500',
        ]);

        try {
            $documentName = app(RegistrationService::class)->saveDynamicFormDocumentVerification(
                $userId,
                $formFieldId,
                (bool) $request->boolean('is_verified'),
                trim((string) $request->input('remarks', '')) ?: null
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "\"{$documentName}\" verification updated successfully.");
    }

    /**
     * Bilingual “descriptive profile” PDF — prefers headless Chrome when available, else Dompdf.
     * Noto is embedded via data: URLs so fonts actually load (Dompdf ignores many file:// @font-face paths).
     */
    public function studentDetailPdf(string $username)
    {
        // FIRST_TWO_STEP_LIMIT: the admin download is the same document the trainee gets from
        // their dashboard — same steps, same omitted groups, no internal user id. The on-screen
        // report above it still shows every section, including the ones left out here.
        $bytes = $this->fcStudentRegistrationPdfBytes($username, self::FIRST_TWO_STEP_LIMIT);
        abort_unless($bytes !== null, 404, "Student '{$username}' not found.");

        $filename = 'FC_Registration_'.$this->fcPdfFileNameStem($username).'_'.now()->format('Ymd_His').'.pdf';

        return response($bytes, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Browser-print view of the registration profile.
     *
     * Same template and same data as studentDetailPdf(), served as HTML with the print
     * dialog opened on load, so Ctrl+P output is identical to the downloaded PDF instead of
     * being the on-screen report's own layout.
     */
    public function studentDetailPrint(string $username)
    {
        // Same limit as studentDetailPdf() so Print and Download stay identical to each other
        // and to the trainee's own copy.
        $viewData = $this->fcStudentRegistrationPdfViewData($username, self::FIRST_TWO_STEP_LIMIT);
        abort_unless($viewData !== null, 404, "Student '{$username}' not found.");

        // pagedShell: browsers repeat thead/tfoot per printed page, so Ctrl+P keeps the same
        // gap inside the page rule that the Chrome-rendered download has.
        return view('fc.report.student-detail-pdf', $viewData + ['autoPrint' => true, 'pagedShell' => true]);
    }

    /**
     * Dompdf writes .ufm/.ttf font metrics under storage/fonts when rendering @font-face (FcRegPdf).
     * Production often lacks this directory (storage/ is not in git); without it fopen(...ufm) fails.
     */
    private function fcEnsureDompdfFontCacheDir(): void
    {
        $fontDir = storage_path('fonts');

        if (! is_dir($fontDir)) {
            File::makeDirectory($fontDir, 0775, true);
        }

        if (! is_dir($fontDir) || ! is_writable($fontDir)) {
            Log::error('FC registration PDF: storage/fonts missing or not writable for Dompdf', [
                'path' => $fontDir,
                'exists' => is_dir($fontDir),
                'writable' => is_writable($fontDir),
            ]);

            abort(500, 'PDF cannot be generated: the font cache directory (storage/fonts) is missing or not writable by the web server. On the server, run: mkdir -p storage/fonts && chown -R www-data:www-data storage/fonts && chmod -R 775 storage/fonts. Alternatively install Google Chrome/Chromium for headless PDF rendering.');
        }
    }

    /**
     * Embed Noto Sans Devanagari as data: URLs so Dompdf/Chrome both load glyphs (file:// @font-face often fails in Dompdf).
     */
    private function fcRegistrationEmbeddedFontFaceCss(): string
    {
        $dir = resource_path('fonts/mpdf');
        $regular = $dir.'/NotoSansDevanagari-Regular.ttf';
        if (! is_file($regular) || ! is_readable($regular)) {
            return '';
        }

        // ~580 KB of base64 rebuilt from 440 KB of TTF on every render. Keyed by the font
        // files' mtime/size so dropping in a new font file still takes effect immediately.
        $bold = $dir.'/NotoSansDevanagari-Bold.ttf';
        $stamp = [];
        foreach ([$regular, $bold] as $f) {
            $s = is_file($f) ? @stat($f) : null;
            $stamp[] = $f.':'.($s['mtime'] ?? 0).':'.($s['size'] ?? 0);
        }
        $cacheKey = 'fc_pdf_fontface:'.md5(implode('|', $stamp));

        try {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        } catch (\Throwable $e) {
            // Cache store unavailable — build it inline.
        }

        $css = $this->fcRegistrationBuildEmbeddedFontFaceCss($regular, $bold);

        try {
            Cache::put($cacheKey, $css, now()->addDays(30));
        } catch (\Throwable $e) {
            // Not worth failing the download over.
        }

        return $css;
    }

    private function fcRegistrationBuildEmbeddedFontFaceCss(string $regular, string $bold): string
    {
        $rData = base64_encode((string) file_get_contents($regular));
        $css = '@font-face{font-family:\'FcRegPdf\';font-style:normal;font-weight:400;src:url(data:font/ttf;charset=utf-8;base64,'.$rData.') format(\'truetype\');}';
        if (is_file($bold) && is_readable($bold)) {
            $bData = base64_encode((string) file_get_contents($bold));
            $css .= '@font-face{font-family:\'FcRegPdf\';font-style:normal;font-weight:700;src:url(data:font/ttf;charset=utf-8;base64,'.$bData.') format(\'truetype\');}';
        }

        return $css;
    }

    private function fcRegistrationChromeBinary(): ?string
    {
        $fromEnv = env('FC_REGISTRATION_CHROME_BIN');
        if (is_string($fromEnv) && $fromEnv !== '' && @is_executable($fromEnv)) {
            return $fromEnv;
        }
        foreach ([
            '/usr/bin/google-chrome-stable',
            '/usr/bin/google-chrome',
            '/usr/bin/chromium',
            '/usr/bin/chromium-browser',
            '/snap/bin/chromium',
        ] as $path) {
            if (@is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Startup flags shared by the single-PDF and bulk-ZIP Chrome renders.
     *
     * A cold `--headless=new` launch was ~2.4 s, and roughly half of that was Chrome
     * building a throw-away profile and starting services this render never uses. Reusing
     * one profile directory and switching those services off takes it to ~1.4–1.7 s.
     * Nothing here changes how the page is laid out or printed.
     *
     * @return list<string>
     */
    private function fcRegistrationChromeLaunchFlags(): array
    {
        $flags = [
            '--no-first-run',
            '--no-default-browser-check',
            '--disable-extensions',
            '--disable-background-networking',
            '--disable-component-update',
            '--disable-client-side-phishing-detection',
            '--disable-default-apps',
            '--disable-sync',
            '--mute-audio',
            '--disable-features=Translate,BackForwardCache,AcceptCHFrame,MediaRouter,OptimizationHints',
        ];

        // Persistent profile, one per PHP worker: two Chrome processes cannot share a profile
        // (the second fails on its SingletonLock), and a worker only ever renders one PDF at
        // a time, so the worker pid is a collision-free slot that survives across requests.
        $root = storage_path('app/temp/fc-pdf-chrome');
        $profile = $root.'/'.getmypid();
        if (! is_dir($profile)) {
            @mkdir($profile, 0775, true);
            $this->fcRegistrationPruneChromeProfiles($root);
        }
        if (is_dir($profile) && is_writable($profile)) {
            $this->fcRegistrationClearStaleProfileLock($profile);
            $flags[] = '--user-data-dir='.$profile;
            $flags[] = '--crash-dumps-dir='.$profile;
        }

        return $flags;
    }

    /**
     * Drop the process-singleton links a killed Chrome leaves in its profile.
     *
     * A worker pid is reused, so the next render picks the same profile and finds
     * SingletonLock -> "host-pid" pointing at a dead process. Chrome then tries to hand the
     * job to that non-existent instance over a socket that answers nothing, and blocks until
     * our 120 s process timeout — after which every PDF from that worker silently comes out
     * of the lower-quality Dompdf fallback instead. Clearing the links is safe: the lock is
     * only re-created by a live Chrome, and one worker never runs two renders at once.
     */
    private function fcRegistrationClearStaleProfileLock(string $profile): void
    {
        $lock = $profile.'/SingletonLock';
        if (! is_link($lock) && ! file_exists($lock)) {
            return;
        }

        // "hostname-pid": ours only if the hostname matches, otherwise the profile is on a
        // shared mount and another machine may legitimately be holding it.
        $target = is_link($lock) ? (string) @readlink($lock) : '';
        if ($target !== '' && preg_match('/^(.*)-(\d+)$/', $target, $m)) {
            if ($m[1] !== gethostname() || $this->fcProcessIsRunning((int) $m[2])) {
                return;
            }
        }

        foreach (['SingletonLock', 'SingletonCookie', 'SingletonSocket'] as $name) {
            @unlink($profile.'/'.$name);
        }
    }

    /**
     * Drop profile directories left behind by workers that no longer exist, so the pool
     * stays bounded by the number of live PHP workers instead of growing with pid churn.
     * Only runs when a new slot is created, which is once per worker lifetime.
     */
    private function fcRegistrationPruneChromeProfiles(string $root): void
    {
        try {
            $cutoff = time() - 3600;
            foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $pid = (int) basename($dir);
                if ($pid > 0 && $this->fcProcessIsRunning($pid)) {
                    continue;
                }
                if (@filemtime($dir) > $cutoff) {
                    continue;
                }
                File::deleteDirectory($dir);
            }
        } catch (\Throwable $e) {
            // Housekeeping only — never let it affect the download.
        }
    }

    /**
     * Is a PHP worker with this pid still alive? posix_kill(pid, 0) is the portable check;
     * /proc is the fallback where ext-posix is absent. Where neither can answer we report
     * "running" so the age check alone decides — pruning a live worker's profile mid-render
     * is worse than keeping a stale directory for an hour.
     */
    private function fcProcessIsRunning(int $pid): bool
    {
        if (function_exists('posix_kill')) {
            if (@posix_kill($pid, 0)) {
                return true;
            }

            // EPERM (1) means the process exists but belongs to another user — still alive.
            return function_exists('posix_get_last_error') && posix_get_last_error() === 1;
        }

        if (is_dir('/proc')) {
            return file_exists('/proc/'.$pid);
        }

        return true;
    }

    /**
     * Headless Chrome print-to-PDF (best Hindi + Latin shaping). Returns null on failure.
     */
    private function fcRegistrationPdfRenderChrome(string $html): ?string
    {
        $bin = $this->fcRegistrationChromeBinary();
        if ($bin === null) {
            return null;
        }

        $work = storage_path('app/temp/fc-pdf');
        if (! is_dir($work)) {
            mkdir($work, 0755, true);
        }

        $id = uniqid('fcreg_', true);
        $htmlPath = $work.'/'.$id.'.html';
        $pdfPath = $work.'/'.$id.'.pdf';

        if (file_put_contents($htmlPath, $html) === false) {
            return null;
        }

        $fileUri = 'file://'.str_replace('\\', '/', $htmlPath);

        $cmd = array_merge(
            [
                $bin,
                '--headless=new',
                '--disable-gpu',
                '--no-sandbox',
                '--disable-dev-shm-usage',
                '--no-pdf-header-footer',
                '--virtual-time-budget=25000',
            ],
            $this->fcRegistrationChromeLaunchFlags(),
            [
                '--print-to-pdf='.$pdfPath,
                $fileUri,
            ]
        );

        try {
            $process = new Process($cmd);
            $process->setTimeout(120);
            $process->run();
            if (! $process->isSuccessful()) {
                Log::warning('FC registration PDF: Chrome headless failed', [
                    'exit' => $process->getExitCode(),
                    'err' => $process->getErrorOutput(),
                ]);
                @unlink($htmlPath);
                @unlink($pdfPath);

                return null;
            }
        } catch (\Throwable $e) {
            Log::warning('FC registration PDF: Chrome exception', ['message' => $e->getMessage()]);
            @unlink($htmlPath);
            @unlink($pdfPath);

            return null;
        }

        @unlink($htmlPath);

        if (! is_file($pdfPath)) {
            @unlink($pdfPath);

            return null;
        }

        $binary = file_get_contents($pdfPath);
        @unlink($pdfPath);

        return $binary === false ? null : $binary;
    }

    /**
     * PDF-safe text: strip problematic invisibles (keep U+200C/U+200D for Hindi shaping),
     * fold “smart” punctuation to ASCII (PDF engines often show .notdef boxes for these).
     */
    private function fcPdfSanitizeText(string $s): string
    {
        if ($s === '') {
            return '';
        }
        if (function_exists('mb_check_encoding') && ! mb_check_encoding($s, 'UTF-8')) {
            $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8') ?: $s;
        }

        $s = str_replace(["\r\n", "\r", "\n", "\t"], ' ', $s);

        // BOM, ZWSP, LRM/RLM, bidi controls, word joiner, isolate chars — NOT U+200C/U+200D (needed for Devanagari).
        $s = preg_replace('/[\x{FEFF}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}]/u', '', $s) ?? $s;

        // Unicode spaces → ASCII space
        $s = preg_replace('/[\x{00A0}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]/u', ' ', $s) ?? $s;

        $s = str_replace("\xC2\xAD", '', $s); // soft hyphen

        // Dash / minus family → ASCII hyphen (U+2014 em dash is a common tofu source in PDF engines)
        $s = preg_replace('/[\x{2010}\x{2011}\x{2012}\x{2013}\x{2014}\x{2015}\x{2212}\x{FE58}\x{FE63}\x{FF0D}]/u', '-', $s) ?? $s;

        // Smart quotes → ASCII
        $s = str_replace(
            ["\u{2018}", "\u{2019}", "\u{201A}", "\u{201B}", "\u{2032}", "\u{2035}"],
            "'",
            $s
        );
        $s = str_replace(
            ["\u{201C}", "\u{201D}", "\u{201E}", "\u{201F}", "\u{00AB}", "\u{00BB}", "\u{2039}", "\u{203A}"],
            '"',
            $s
        );

        $s = str_replace("\u{2026}", '...', $s);

        // Bullets / operators that often lack glyphs in embedded fonts
        $s = preg_replace('/[\x{2022}\x{2023}\x{25AA}\x{25CF}\x{2219}\x{00B7}\x{30FB}]/u', '*', $s) ?? $s;
        $s = preg_replace('/[\x{2713}\x{2714}\x{2611}\x{2610}\x{2717}\x{2718}]/u', 'Y', $s) ?? $s;

        // Private-use / variation selectors (Word etc. can inject PUA that renders as boxes)
        $s = preg_replace('/[\x{E000}-\x{F8FF}\x{FE00}-\x{FE0F}]/u', '', $s) ?? $s;

        // C0 controls (except we already removed tab/newline)
        $s = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', '', $s) ?? $s;

        $s = preg_replace('/ +/u', ' ', $s) ?? $s;

        if (class_exists(\Normalizer::class)) {
            $n = \Normalizer::normalize(trim($s), \Normalizer::FORM_C);

            return ($n !== false && $n !== null) ? $n : trim($s);
        }

        return trim($s);
    }

    /**
     * @param  list<array<string,mixed>>  $sections
     * @return list<array<string,mixed>>
     */
    /**
     * Steps that are deliberately left OUT of the printed registration profile: the PDF is
     * the descriptive profile, and these two carry only uploaded-file names, which are
     * meaningless on paper. Matched on the step slug, not the display name, because every
     * copied form prefixes it (fc-101-bank / fc99-bank / fc_copy-bank).
     *
     * Only the PDF is filtered — the on-screen report at /admin/reports/student still shows
     * both sections, with working document links.
     */
    private function fcPdfSectionIsExcluded(array $sec): bool
    {
        $slug = (string) ($sec['key'] ?? '');
        // key = "{step_slug}_flat" | "{step_slug}_group_{id}" — recover the slug.
        $slug = (string) preg_replace('/_(flat|group_\d+)$/', '', $slug);

        return str_ends_with($slug, 'bank') || str_contains($slug, 'document');
    }

    /**
     * Name for the PDF header. student_master_firsts.full_name is NULL on records created
     * through the dynamic form (it is only populated by the legacy flow), which printed an
     * empty "Name / नाम" row — so fall back to the name parts, exactly as the report list
     * query already does with COALESCE(NULLIF(full_name,''), CONCAT(first, last)).
     */
    private function fcPdfDisplayName(?object $step1): string
    {
        $full = trim((string) ($step1->full_name ?? ''));
        if ($full !== '') {
            return $full;
        }

        $parts = array_filter(
            [$step1->first_name ?? null, $step1->middle_name ?? null, $step1->last_name ?? null],
            fn ($p) => trim((string) $p) !== ''
        );

        return trim(implode(' ', array_map(fn ($p) => trim((string) $p), $parts)));
    }

    /**
     * @param  bool  $descriptiveRoll  true for the trainee-facing / bulk "Descriptive Roll"
     *                                 document, false for the full admin profile PDF.
     */
    private function fcStudentPdfSanitizeSections(array $sections, bool $descriptiveRoll = false): array
    {
        $sections = array_values(array_filter(
            $sections,
            fn ($sec) => ! $this->fcPdfSectionIsExcluded((array) $sec)
                && ! ($descriptiveRoll && $this->fcDescriptiveRollExcludesGroup((array) $sec))
        ));

        foreach ($sections as &$sec) {
            if (($sec['type'] ?? '') === 'fields' && ! empty($sec['rows'])) {
                foreach ($sec['rows'] as &$row) {
                    $row['en'] = $this->fcPdfSanitizeText((string) ($row['en'] ?? ''));
                    $row['hi'] = $this->fcPdfSanitizeText((string) ($row['hi'] ?? ''));
                    $row['value'] = $this->fcPdfSanitizeScalar($row['value'] ?? null);
                }
                unset($row);
            } elseif (($sec['type'] ?? '') === 'table' && ! empty($sec['body'])) {
                foreach ($sec['body'] as &$tr) {
                    foreach ($tr as $i => $cell) {
                        $tr[$i] = $this->fcPdfSanitizeScalar($cell);
                    }
                }
                unset($tr);
            }
            if (! empty($sec['columns']) && is_array($sec['columns'])) {
                foreach ($sec['columns'] as $i => $col) {
                    $sec['columns'][$i] = $this->fcPdfSanitizeText((string) $col);
                }
            }
            if (! empty($sec['head_hi']) && is_array($sec['head_hi'])) {
                foreach ($sec['head_hi'] as $i => $h) {
                    $sec['head_hi'][$i] = $this->fcPdfSanitizeText((string) $h);
                }
            }
            $sec['title_en'] = $this->fcPdfSanitizeText((string) ($sec['title_en'] ?? ''));
            $sec['title_hi'] = $this->fcPdfSanitizeText((string) ($sec['title_hi'] ?? ''));
            // The PDF prints these instead of title_en for grouped sections, so they need
            // the same sanitisation — otherwise they would bypass it entirely.
            if (isset($sec['group_label'])) {
                $sec['group_label'] = $this->fcPdfSanitizeText((string) $sec['group_label']);
            }
            if (isset($sec['group_label_hi'])) {
                $sec['group_label_hi'] = $this->fcPdfSanitizeText((string) $sec['group_label_hi']);
            }
        }
        unset($sec);

        return $sections;
    }

    /**
     * Groups left OUT of the Descriptive Roll document only.
     *
     * The descriptive roll is the trainee's own printable record; these three groups are
     * administrative (kit sizing, spouse cross-registration, medical history) and are not part
     * of it.
     *
     * Where they still appear — this filter only runs when a step limit is passed, i.e. for the
     * Descriptive Roll:
     *   • the on-screen admin report  /admin/reports/student/{id}        — every section
     *   • the per-form bulk ZIP export (fcStudentRegistrationPdfBytes with no limit,
     *     exportFormStudentPdfZip) — full profile PDFs, User ID row included
     * The single-student download and Print at /admin/reports/student/{id}/pdf and /print are
     * deliberately the SAME document the trainee gets, so they exclude these groups too.
     *
     * If the bulk ZIP is ever expected to match the single download, pass
     * self::FIRST_TWO_STEP_LIMIT there as well — it is the one remaining full-profile path.
     *
     * Matched on the group label, loosely, so an admin renaming a group in the form builder
     * (e.g. adding a suffix) does not silently put it back into the document.
     */
    private function fcDescriptiveRollExcludesGroup(array $sec): bool
    {
        $label = mb_strtolower(trim((string) ($sec['group_label'] ?? $sec['title_en'] ?? '')));
        if ($label === '') {
            return false;
        }

        foreach (['dress code', 'spouse is in civil service', 'pre-medical', 'pre medical'] as $needle) {
            if (str_contains($label, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function fcPdfSanitizeScalar(mixed $v): mixed
    {
        if ($v === null || is_bool($v) || is_int($v) || is_float($v)) {
            return $v;
        }

        return $this->fcPdfSanitizeText((string) $v);
    }

    private function fcResolveLookupLabel(array $tables, array $valueColumns, string $labelColumn, mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        foreach ($tables as $table) {
            if (! fc_schema_has_table($table) || ! fc_schema_has_column($table, $labelColumn)) {
                continue;
            }
            foreach ($valueColumns as $valueColumn) {
                if (! fc_schema_has_column($table, $valueColumn)) {
                    continue;
                }
                $label = DB::table($table)->where($valueColumn, $raw)->value($labelColumn);
                if ($label !== null && $label !== '') {
                    return (string) $label;
                }
            }
        }

        return null;
    }

    /**
     * Embed trainee photo (downscaled for PDF) when file exists on public disk.
     */
    private function fcRegistrationPhotoDataUri(?string $path, int $maxW = 110, int $maxH = 140): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        // fc_resolve_storage_file_path() is the codebase's own resolver and looks in every
        // place an upload can actually live: the public disk (which honours a non-default
        // FILESYSTEM root), storage/app/public, public/storage — a REAL directory on hosts
        // where the symlink cannot be created — public/ itself, and storage/app. Resolving
        // only storage/app/public here meant a deployment using any of the others rendered
        // the placeholder in the PDF while every on-screen view showed the image, because
        // those go through the helper.
        $full = fc_resolve_storage_file_path($path);
        if ($full === null) {
            Log::warning('FC PDF: image not found on any known storage path', ['stored_path' => $path]);

            return null;
        }

        return $this->fcPdfImageDataUri($full, $maxW, $maxH);
    }

    /**
     * Encode an on-disk image as a data: URI, downscaled to fit the PDF box.
     * Extracted from fcRegistrationPhotoDataUri() so the trainee signature and the
     * LBSNAA crest can reuse the same embedding (Dompdf never fetches file:// images).
     */
    private function fcPdfImageDataUri(string $full, int $maxW = 110, int $maxH = 140): ?string
    {
        if (! is_file($full)) {
            return null;
        }

        // Content-addressed cache: the key carries the file's mtime and size, so replacing a
        // photo/signature produces a DIFFERENT key and the next render re-encodes it. Nothing
        // stale can ever be served, and the GD downscale (≈50 ms per image, ≈100 ms for the
        // 1583x1911 crest) stops running on every single download.
        $stat = @stat($full);
        $cacheKey = 'fc_pdf_img:'.md5(implode('|', [
            $full,
            (string) ($stat['mtime'] ?? 0),
            (string) ($stat['size'] ?? 0),
            (string) $maxW,
            (string) $maxH,
        ]));

        // Only a URI with an actual payload counts as a hit. A "data:image/jpeg;base64," with
        // nothing after the comma is a valid string but a blank image, and must never be
        // served or re-stored — see fcPdfEncodeImageDataUri() for how one could arise.
        $isUsable = static fn ($v) => is_string($v)
            && str_starts_with($v, 'data:image/')
            && strlen($v) > 64;

        try {
            $cached = Cache::get($cacheKey);
            if ($isUsable($cached)) {
                return $cached;
            }
            if (is_string($cached)) {
                Cache::forget($cacheKey);   // evict a value cached by an earlier, laxer build
            }
        } catch (\Throwable $e) {
            // Cache store unavailable — fall through and encode.
        }

        $encoded = $this->fcPdfEncodeImageDataUri($full, $maxW, $maxH);

        if ($isUsable($encoded)) {
            try {
                Cache::put($cacheKey, $encoded, now()->addDays(7));
            } catch (\Throwable $e) {
                // Encoding succeeded; failing to cache it is not worth an error.
            }

            return $encoded;
        }

        return null;
    }

    private function fcPdfEncodeImageDataUri(string $full, int $maxW, int $maxH): ?string
    {
        $mime = @mime_content_type($full) ?: 'image/jpeg';
        if (! str_starts_with((string) $mime, 'image/')) {
            return null;
        }

        // A read can fail even when is_file() passed — a file the PHP user cannot read, a
        // half-written upload, a disconnected mount. Bail out instead of continuing with an
        // empty string: the encode below would then return a syntactically valid but empty
        // data: URI, which the caller happily caches for SEVEN DAYS. One transient read
        // failure would blank that trainee's photo in every PDF for a week.
        $binary = @file_get_contents($full);
        if ($binary === false || $binary === '') {
            Log::warning('FC PDF: image present but unreadable', [
                'path' => $full,
                'readable' => is_readable($full),
            ]);

            return null;
        }

        if (function_exists('imagecreatefromstring')) {
            $src = @imagecreatefromstring($binary);
            if ($src !== false) {
                $w = imagesx($src);
                $h = imagesy($src);
                if ($w > 0 && $h > 0 && ($w > $maxW || $h > $maxH)) {
                    $scale = min($maxW / $w, $maxH / $h);
                    $nw = max(1, (int) round($w * $scale));
                    $nh = max(1, (int) round($h * $scale));
                    $dst = imagecreatetruecolor($nw, $nh);
                    if ($dst !== false) {
                        // Flatten onto white before the JPEG re-encode below. Keeping the
                        // alpha channel here made every transparent pixel come out BLACK in
                        // the PDF, which is exactly what a scanned PNG signature is made of.
                        imagealphablending($dst, true);
                        imagefilledrectangle($dst, 0, 0, $nw, $nh, imagecolorallocate($dst, 255, 255, 255));
                        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                        ob_start();
                        imagejpeg($dst, null, 88);
                        $resized = (string) ob_get_clean();
                        // Keep the original bytes if the re-encode produced nothing (GD out of
                        // memory on a large source); a downscale failing is not a reason to
                        // lose the image.
                        if ($resized !== '') {
                            $binary = $resized;
                            $mime = 'image/jpeg';
                        }
                        imagedestroy($dst);
                    }
                }
                imagedestroy($src);
            }
        }

        return 'data:'.$mime.';base64,'.base64_encode($binary);
    }

    /**
     * Course header shown on the descriptive-roll report / PDF.
     *
     * Course duration comes from the Path Page (Setup > FC Forms > Path Page Admin) and the
     * coordinator from the Front Page (Landing Page Admin) — the same single rows those two
     * screens edit, so the report follows whatever an admin last saved there. Read-only.
     * Memoised: the bulk ZIP export renders one PDF per trainee from the same request.
     *
     * @return array{course_title:string,course_start:string,course_end:string,course_duration:string,coordinator_name:string,coordinator_designation:string}
     */
    private function fcReportCourseHeader(): array
    {
        if ($this->fcReportCourseHeader !== null) {
            return $this->fcReportCourseHeader;
        }

        $header = [
            'course_title' => '',
            'course_start' => '',
            'course_end' => '',
            'course_duration' => '',
            'coordinator_name' => '',
            'coordinator_designation' => '',
        ];

        try {
            // Only the columns this header prints. A bare first() pulled every column on each
            // report view and each PDF — including fc_front_pages.important_updates, which is a
            // rich-text blob, once per trainee in the bulk export.
            $path = fc_schema_has_table('fc_path_pages')
                ? PathPage::query()->select(['course_start_date', 'course_end_date'])->first()
                : null;
            if ($path) {
                $start = $path->course_start_date ? format_date($path->course_start_date) : '';
                $end   = $path->course_end_date ? format_date($path->course_end_date) : '';
                $header['course_start'] = $start === '-' ? '' : $start;
                $header['course_end']   = $end === '-' ? '' : $end;
                $header['course_duration'] = trim(implode(' to ', array_filter([
                    $header['course_start'],
                    $header['course_end'],
                ])));
            }

            $front = fc_schema_has_table('fc_front_pages')
                ? FrontPage::query()->select(['course_title', 'coordinator_name', 'coordinator_designation'])->first()
                : null;
            if ($front) {
                $header['course_title'] = trim((string) ($front->course_title ?? ''));
                $header['coordinator_name'] = trim((string) ($front->coordinator_name ?? ''));
                $header['coordinator_designation'] = trim((string) ($front->coordinator_designation ?? ''));
            }
        } catch (\Throwable $e) {
            // A missing/renamed column must not take the whole profile page down.
            Log::warning('FC report: course header lookup failed', ['message' => $e->getMessage()]);
        }

        return $this->fcReportCourseHeader = $header;
    }

    /**
     * The Front Page course title is authored with ordinal markup ("100<sup>th</sup>
     * Foundation Course"), and that screen renders it as HTML — so printing it escaped
     * showed the raw tags. Escape everything, then re-allow <sup> only, and return it as
     * Htmlable so Blade's {{ }} emits it without a second round of escaping.
     */
    private function fcReportSupHtml(string $raw): \Illuminate\Support\HtmlString
    {
        return new \Illuminate\Support\HtmlString(str_replace(
            ['&lt;sup&gt;', '&lt;/sup&gt;'],
            ['<sup>', '</sup>'],
            e($raw)
        ));
    }

    /**
     * fcReportCourseHeader() with the course title marked up for display (see above).
     *
     * @return array<string,mixed>
     */
    private function fcReportCourseHeaderForDisplay(): array
    {
        $header = $this->fcReportCourseHeader();
        if ($header['course_title'] !== '') {
            $header['course_title'] = $this->fcReportSupHtml($header['course_title']);
        }

        return $header;
    }

    /**
     * LBSNAA crest for the PDF masthead, embedded (Dompdf will not load file:// images).
     */
    private function fcReportLbsnaaLogoDataUri(): ?string
    {
        if ($this->fcReportLogoDataUri === false) {
            $this->fcReportLogoDataUri = $this->fcPdfImageDataUri(public_path('images/lbsnaa_logo.jpg'), 150, 150);
        }

        return $this->fcReportLogoDataUri;
    }

    /**
     * Stored path of the Step-1 signature upload, with the same fallbacks the photo uses
     * (records imported before signature_path was populated still have the file on disk).
     */
    private function fcRegistrationSignaturePath(?object $step1, string $username): ?string
    {
        $stored = trim((string) ($step1->signature_path ?? ''));
        if ($stored !== '') {
            return $stored;
        }

        // Same upload roots fc_resolve_storage_file_path() knows about, so the fallback works
        // on a deployment that does not keep uploads under storage/app/public.
        $segment = fc_upload_path_segment((int) $username);
        foreach ([
            storage_path('app/public/uploads/'.$segment),
            public_path('storage/uploads/'.$segment),
            public_path('uploads/'.$segment),
            storage_path('app/uploads/'.$segment),
        ] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            foreach (glob($dir.'/signature*.*') ?: [] as $full) {
                if (is_file($full)) {
                    return 'uploads/'.$segment.'/'.basename($full);
                }
            }
        }

        return null;
    }

    // ── 3. Service-wise Report ────────────────────────────────────────
    public function byService(Request $request)
    {
        $sessions = SessionMaster::orderByDesc('id')->get();
        $services = DB::table('service_master')->orderBy('service_name')->select('pk', 'service_name', 'service_short_name')->get();

        $s1Col = fc_user_col('student_master_firsts');
        $smCol = fc_user_col('student_masters');
        $s2Col = fc_user_col('student_master_seconds');
        $hasFrm = fc_schema_has_table('fc_registration_master');

        $base = DB::table('student_master_firsts as s1')
            ->leftJoin('student_masters as sm', "sm.{$smCol}", '=', "s1.{$s1Col}")
            ->leftJoin('student_master_seconds as s2', "s2.{$s2Col}", '=', "s1.{$s1Col}")
            ->leftJoin('category_masters as cat', 's2.category_id', '=', 'cat.id')
            ->leftJoin('state_masters as st', 's1.allotted_state_id', '=', 'st.id')
            ->leftJoin('service_master as svc', 's1.service_id', '=', 'svc.pk');

        if ($hasFrm) {
            $base->leftJoin('fc_registration_master as frm', 'frm.pk', '=', "s1.{$s1Col}")
                 ->leftJoin('service_master as svc_frm', DB::raw('CAST(frm.service_master_pk AS UNSIGNED)'), '=', 'svc_frm.pk');
        }

        $base->when($request->filled('form_id'), function ($q) use ($request, $smCol) {
                $q->where('sm.form_id', (int) $request->form_id);
            })
            ->when($request->filled('session_id'), fn ($q) => $q->where('sm.session_id', $request->session_id))
            ->when(!empty((array) $request->input('service_ids', [])), function ($q) use ($request, $hasFrm) {
                $serviceIds = array_values(array_filter((array) $request->input('service_ids', []), fn ($v) => $v !== null && $v !== ''));
                if (!empty($serviceIds)) {
                    if ($hasFrm) {
                        $q->where(function ($sub) use ($serviceIds) {
                            $sub->whereIn('s1.service_id', $serviceIds)
                                ->orWhereIn('frm.service_master_pk', $serviceIds);
                        });
                    } else {
                        $q->whereIn('s1.service_id', $serviceIds);
                    }
                }
            })
            ->when($hasFrm,
                fn ($q) => $q->whereRaw("COALESCE(NULLIF(TRIM(s1.service_id),''), NULLIF(TRIM(frm.service_master_pk),'')) IS NOT NULL"),
                fn ($q) => $q->whereNotNull('s1.service_id')->where('s1.service_id', '!=', '')
            );

        $effectiveSvcPk   = $hasFrm ? "COALESCE(NULLIF(svc.pk,''), svc_frm.pk)"       : 'svc.pk';
        $effectiveSvcName = $hasFrm ? "COALESCE(NULLIF(svc.service_name,''), svc_frm.service_name)" : 'svc.service_name';
        $effectiveSvcCode = $hasFrm
            ? "COALESCE(NULLIF(TRIM(svc.service_short_name),''), NULLIF(TRIM(svc.service_name),''), NULLIF(TRIM(svc_frm.service_short_name),''), svc_frm.service_name)"
            : "COALESCE(svc.service_short_name, svc.service_name)";

        $base->select(
                DB::raw("{$effectiveSvcPk} as service_pk"),
                DB::raw("{$effectiveSvcName} as service_name"),
                DB::raw("{$effectiveSvcCode} as service_code"),
                DB::raw("COUNT(s1.{$s1Col}) as total"),
                DB::raw('SUM(CASE WHEN s1.gender="Male" THEN 1 ELSE 0 END) as male'),
                DB::raw('SUM(CASE WHEN s1.gender="Female" THEN 1 ELSE 0 END) as female'),
                DB::raw('SUM(CASE WHEN sm.status="SUBMITTED" THEN 1 ELSE 0 END) as submitted'),
                DB::raw('SUM(CASE WHEN sm.docs_done=1 THEN 1 ELSE 0 END) as docs_done')
            )
            ->groupBy(DB::raw($effectiveSvcPk), DB::raw($effectiveSvcName), DB::raw($effectiveSvcCode))
            ->havingRaw("service_name IS NOT NULL AND TRIM(service_name) != ''")
            ->orderBy(DB::raw($effectiveSvcName));

        if ($request->ajax()) {
            $draw = (int) $request->input('draw', 1);
            $start = max((int) $request->input('start', 0), 0);
            $length = (int) $request->input('length', 10);
            $length = $length > 0 ? $length : 10;
            $search = trim((string) data_get($request->input('search', []), 'value', ''));

            $wrapped = DB::query()->fromSub($base, 'x')
                ->whereNotNull('service_name')
                ->where('service_name', '!=', '');
            $recordsTotal = (clone $wrapped)->count();

            if ($search !== '') {
                $like = '%'.$search.'%';
                $wrapped->where(function ($q) use ($like) {
                    $q->where('service_name', 'like', $like)
                        ->orWhere('service_code', 'like', $like);
                });
            }

            $recordsFiltered = (clone $wrapped)->count();

            $orderColumnIndex = (int) data_get($request->input('order', []), '0.column', 1);
            $orderDir = strtolower((string) data_get($request->input('order', []), '0.dir', 'asc')) === 'desc' ? 'desc' : 'asc';
            $orderable = [
                1 => 'service_name',
                2 => 'total',
                3 => 'male',
                4 => 'female',
            ];
            $orderBy = $orderable[$orderColumnIndex] ?? 'service_name';

            $rows = $wrapped
                ->orderBy($orderBy, $orderDir)
                ->offset($start)
                ->limit($length)
                ->get()
                ->map(function ($row) {
                    return $row;
                })
                ->values();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $rows,
            ]);
        }

        $scopedForm = $request->filled('form_id') ? FcForm::find($request->form_id) : null;
        $forms = FcForm::orderByDesc('id')->get();
        return view('fc.report.by-service', compact('sessions', 'services', 'forms', 'scopedForm'));
    }

    // ── 4. State-wise Report ──────────────────────────────────────────
    public function byState(Request $request)
    {
        $states  = DB::table('state_master')->orderBy('state_name')->selectRaw('Pk as pk, state_name')->get();
        $hasFrm  = fc_schema_has_table('fc_registration_master');
        $s1Col   = fc_user_col('student_master_firsts');
        $smCol   = fc_user_col('student_masters');

        $base = DB::table('student_master_firsts as s1')
            ->leftJoin('student_masters as sm', "sm.{$smCol}", '=', "s1.{$s1Col}")
            ->leftJoin('state_master as st', 's1.allotted_state_id', '=', 'st.Pk');

        if ($hasFrm) {
            $base->leftJoin('fc_registration_master as frm', 'frm.pk', '=', "s1.{$s1Col}")
                 ->leftJoin('state_masters as st_frm', DB::raw('CAST(frm.state_master_pk AS UNSIGNED)'), '=', 'st_frm.id');
        }

        $stateNameExpr = $hasFrm
            ? "COALESCE(NULLIF(TRIM(st.state_name),''), NULLIF(TRIM(st_frm.state_name),''))"
            : "NULLIF(TRIM(st.state_name),'')";

        $base->when($request->filled('form_id'), fn ($q) => $q->where('sm.form_id', (int) $request->form_id))
            ->when($request->filled('session_id'), fn ($q) => $q->where('sm.session_id', $request->session_id))
            ->when(!empty((array) $request->input('state_ids', [])), function ($q) use ($request, $hasFrm) {
                $stateIds = array_values(array_filter((array) $request->input('state_ids', []), fn ($v) => $v !== null && $v !== ''));
                if (!empty($stateIds)) {
                    if ($hasFrm) {
                        $q->where(function ($sub) use ($stateIds) {
                            $sub->whereIn('s1.allotted_state_id', $stateIds)
                                ->orWhereIn(DB::raw('CAST(frm.state_master_pk AS UNSIGNED)'), $stateIds);
                        });
                    } else {
                        $q->whereIn('s1.allotted_state_id', $stateIds);
                    }
                }
            });

        $base->select(
                DB::raw("{$stateNameExpr} as state_name"),
                DB::raw("COUNT(s1.{$s1Col}) as total"),
                DB::raw('SUM(CASE WHEN s1.gender="Male" THEN 1 ELSE 0 END) as male'),
                DB::raw('SUM(CASE WHEN s1.gender="Female" THEN 1 ELSE 0 END) as female'),
            )
            ->groupBy(DB::raw($stateNameExpr))
            ->havingRaw("state_name IS NOT NULL AND TRIM(state_name) != ''")
            ->orderBy(DB::raw($stateNameExpr));

        if ($request->ajax()) {
            $draw   = (int) $request->input('draw', 1);
            $start  = max((int) $request->input('start', 0), 0);
            $length = (int) $request->input('length', 10);
            $length = $length > 0 ? $length : 10;
            $search = trim((string) data_get($request->input('search', []), 'value', ''));

            $wrapped = DB::query()->fromSub($base, 'x')
                ->whereNotNull('state_name')
                ->where('state_name', '!=', '');
            $recordsTotal = (clone $wrapped)->count();

            if ($search !== '') {
                $like = '%' . $search . '%';
                $wrapped->where('state_name', 'like', $like);
            }

            $recordsFiltered = (clone $wrapped)->count();

            $orderColumnIndex = (int) data_get($request->input('order', []), '0.column', 1);
            $orderDir = strtolower((string) data_get($request->input('order', []), '0.dir', 'asc')) === 'desc' ? 'desc' : 'asc';
            $orderable = [
                1 => 'state_name',
                2 => 'total',
                3 => 'male',
                4 => 'female',
            ];
            $orderBy = $orderable[$orderColumnIndex] ?? 'state_name';

            $rows = $wrapped
                ->orderBy($orderBy, $orderDir)
                ->offset($start)
                ->limit($length)
                ->get()
                ->values();

            return response()->json([
                'draw'            => $draw,
                'recordsTotal'    => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data'            => $rows,
            ]);
        }

        $scopedForm = $request->filled('form_id') ? FcForm::find($request->form_id) : null;
        $forms = FcForm::orderByDesc('id')->get();
        return view('fc.report.by-state', compact('states', 'forms', 'scopedForm'));
    }

    // ── 5. Document Checklist Report ──────────────────────────────────
    public function documents(Request $request)
    {
        $forms      = FcForm::orderByDesc('id')->get();
        $scopedForm = $request->filled('form_id') ? FcForm::with('activeSteps.activeFields')->find($request->form_id) : null;

        // ── Dynamic path: form has a documents step with file fields ──
        if ($scopedForm) {
            $docsStep = $scopedForm->activeSteps->first(fn ($s) => $s->isDocumentsStep());
            if ($docsStep) {
                $docFields = $docsStep->activeFields->filter(fn ($f) => $f->field_type === 'file');

                $docMasters = $docFields->map(fn ($f) => (object) [
                    'id'            => $f->id,
                    'document_name' => $f->label,
                    'document_code' => strtoupper(substr($f->field_name, 0, 12)),
                    'is_mandatory'  => (bool) $f->is_required,
                    'target_column' => $f->target_column ?: $f->field_name,
                ])->values();

                // Resolve login username + service exactly like the main form report
                // (fc_registration_master fallback + service_master singular). Without this,
                // the ID column showed the raw numeric user_id and Service always showed '—'.
                $studentsQuery = DB::table('student_masters as sm');
                fc_report_apply_tracker_user_resolution($studentsQuery, 'student_masters', 'sm');
                fc_report_join_student_master_firsts($studentsQuery, 'student_masters', 'sm');

                $studentsQuery->leftJoin('service_master as svc', 's1.service_id', '=', 'svc.pk');

                $hasFrm = fc_schema_has_table('fc_registration_master');
                if ($hasFrm) {
                    $studentsQuery->leftJoin('service_master as svc_frm', DB::raw('CAST(frm.service_master_pk AS UNSIGNED)'), '=', 'svc_frm.pk');
                }

                $serviceExpr = $hasFrm
                    ? "COALESCE(NULLIF(TRIM(svc.service_short_name),''), NULLIF(TRIM(svc.service_name),''), NULLIF(TRIM(svc_frm.service_short_name),''), NULLIF(TRIM(svc_frm.service_name),''), NULLIF(TRIM(sm.service_code),''))"
                    : "COALESCE(NULLIF(TRIM(svc.service_short_name),''), NULLIF(TRIM(svc.service_name),''), NULLIF(TRIM(sm.service_code),''))";

                $students = $studentsQuery
                    ->where('sm.form_id', $scopedForm->id)
                    ->select(
                        'sm.user_id',
                        // Name from the trainee's own records only. The dynamic form leaves
                        // full_name empty and stores first/middle/last on s1, so those parts
                        // come before any fallback. user_credentials is NOT used: uc is joined
                        // on uc.pk = sm.user_id, and for a trainee still on a roster id that pk
                        // belongs to a different person, which printed a stranger's name here.
                        // The last resort is the login username, resolved roster-safe below.
                        DB::raw("COALESCE(
                            NULLIF(TRIM(sm.full_name),''),
                            NULLIF(TRIM(s1.full_name),''),
                            NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(s1.first_name),''), NULLIF(TRIM(s1.middle_name),''), NULLIF(TRIM(s1.last_name),''))),''),
                            NULLIF(TRIM(".fc_report_login_username_sql('student_masters', 'sm')."),''),
                            '—'
                        ) as full_name"),
                        DB::raw("{$serviceExpr} as service_code"),
                        DB::raw("COALESCE(NULLIF(TRIM(sm.cadre),''), NULLIF(TRIM(s1.cadre),'')) as cadre")
                    )
                    ->addSelect(DB::raw(fc_report_login_username_sql('student_masters', 'sm').' as login_username'))
                    ->addSelect(DB::raw(fc_report_ot_code_sql(fc_report_login_username_sql('student_masters', 'sm')).' as ot_code'))
                    ->addSelect(DB::raw(fc_report_route_user_id_sql('student_masters', 'sm').' as route_user_id'))
                    ->orderBy('full_name')
                    ->get();

                $userIds = $students->pluck('user_id')->filter()->unique()->values();

                // One combined row per trainee: the table can hold duplicate rows for a user,
                // and keyBy() showed whichever came last (see FcJoiningUploads).
                $uploadRows = \App\Support\FC\FcJoiningUploads::mergedByUser($userIds);

                // Build allUploaded keyed by user_id with items carrying document_master_id = field id
                $allUploaded = collect();
                foreach ($uploadRows as $row) {
                    $items = [];
                    foreach ($docFields as $f) {
                        $col = $f->target_column ?: $f->field_name;
                        if (! empty($row->$col)) {
                            $items[] = (object) ['document_master_id' => $f->id];
                        }
                    }
                    $allUploaded[(string) $row->user_id] = collect($items);
                }

                $students = $this->fcFilterByDocStatus($students, $allUploaded, $docMasters, (string) $request->input('doc_status', ''));

                return view('fc.report.documents', compact(
                    'students', 'docMasters', 'allUploaded', 'forms', 'scopedForm'
                ));
            }
        }

        // ── Legacy path: use fc_joining_related_documents_masters ────
        $docMasters     = FcJoiningRelatedDocumentsMaster::where('is_active', 1)->orderBy('display_order')->get();

        // Resolve login username + service like the main form report so the ID column
        // shows the login name (not the raw user_id) and Service resolves instead of '—'.
        $studentsQuery = DB::table('student_master_firsts as s1');
        fc_report_apply_tracker_user_resolution($studentsQuery, 'student_master_firsts', 's1');

        $studentsQuery->leftJoin('student_masters as sm', 'sm.user_id', '=', 's1.user_id')
            ->leftJoin('service_master as svc', 's1.service_id', '=', 'svc.pk');

        $hasFrm = fc_schema_has_table('fc_registration_master');
        if ($hasFrm) {
            $studentsQuery->leftJoin('service_master as svc_frm', DB::raw('CAST(frm.service_master_pk AS UNSIGNED)'), '=', 'svc_frm.pk');
        }

        $serviceExpr = $hasFrm
            ? "COALESCE(NULLIF(TRIM(svc.service_short_name),''), NULLIF(TRIM(svc.service_name),''), NULLIF(TRIM(svc_frm.service_short_name),''), NULLIF(TRIM(svc_frm.service_name),''), NULLIF(TRIM(sm.service_code),''))"
            : "COALESCE(NULLIF(TRIM(svc.service_short_name),''), NULLIF(TRIM(svc.service_name),''), NULLIF(TRIM(sm.service_code),''))";

        $students = $studentsQuery
            ->when($scopedForm, fn ($q) => $q->where('sm.form_id', $scopedForm->id))
            ->select('s1.user_id', 's1.full_name', DB::raw("{$serviceExpr} as service_code"), 's1.cadre')
            ->addSelect(DB::raw(fc_report_login_username_sql('student_master_firsts', 's1').' as login_username'))
            ->addSelect(DB::raw(fc_report_route_user_id_sql('student_master_firsts', 's1').' as route_user_id'))
            ->orderBy('s1.full_name')
            ->get();

        $userIds = $students->pluck('user_id')->filter()->unique()->values();
        $allUploaded = $userIds->isEmpty()
            ? collect()
            : FcJoiningRelatedDocumentsDetailsMaster::whereIn('user_id', $userIds)
                ->where(function ($q) {
                    $q->where('is_uploaded', 1)
                      ->orWhere(function ($q2) {
                          $q2->whereNotNull('file_path')->where('file_path', '!=', '');
                      });
                })
                ->get()
                ->groupBy(fn ($row) => (string) $row->user_id);

        $students = $this->fcFilterByDocStatus($students, $allUploaded, $docMasters, (string) $request->input('doc_status', ''));

        return view('fc.report.documents', compact(
            'students', 'docMasters', 'allUploaded', 'forms', 'scopedForm'
        ));
    }

    /**
     * The Document Checklist "Doc Status" filter. One rule for both the dynamic and the legacy
     * path, applied to what the page already loaded (each trainee's uploaded document ids), so
     * the filter and the ticks in the table can never disagree.
     *
     *   complete           every listed document uploaded (mandatory AND optional)
     *   optional_pending   every mandatory uploaded, at least one optional missing
     *   mandatory_pending  at least one mandatory missing   (old value "incomplete")
     *   nothing            no document uploaded at all
     *   partial            something uploaded, but at least one mandatory still missing
     *   mandatory_done     every mandatory uploaded, optional ignored (= complete + optional_pending)
     *
     * Anything else (including empty) leaves the list unfiltered. Export Docs does not read this.
     */
    private function fcFilterByDocStatus($students, $allUploaded, $docMasters, string $status)
    {
        if ($status === 'incomplete') {
            $status = 'mandatory_pending';   // the old "Pending Documents" link
        }
        $known = ['complete', 'optional_pending', 'mandatory_pending', 'nothing', 'partial', 'mandatory_done'];
        if (! in_array($status, $known, true)) {
            return $students;
        }

        $allIds       = $docMasters->pluck('id')->map(fn ($id) => (string) $id)->all();
        $mandatoryIds = $docMasters->filter(fn ($d) => (bool) $d->is_mandatory)->pluck('id')->map(fn ($id) => (string) $id)->all();

        return $students->filter(function ($s) use ($allUploaded, $allIds, $mandatoryIds, $status) {
            $uploaded = array_intersect(
                $allIds,
                ($allUploaded[(string) $s->user_id] ?? collect())->pluck('document_master_id')->map(fn ($id) => (string) $id)->all()
            );
            $mandatoryMissing = array_diff($mandatoryIds, $uploaded) !== [];
            $anyMissing       = array_diff($allIds, $uploaded) !== [];

            return match ($status) {
                'complete'          => ! $anyMissing,
                'optional_pending'  => ! $mandatoryMissing && $anyMissing,
                'mandatory_pending' => $mandatoryMissing,
                'nothing'           => $uploaded === [],
                'partial'           => $uploaded !== [] && $mandatoryMissing,
                'mandatory_done'    => ! $mandatoryMissing,
            };
        })->values();
    }

    // ── 6. Bank Details Report ────────────────────────────────────────
    public function bankDetails(Request $request)
    {
        $s1Col  = fc_user_col('student_master_firsts');
        $smCol  = fc_user_col('student_masters');
        $bCol   = fc_user_col('new_registration_bank_details_masters');
        $hasFrm = fc_schema_has_table('fc_registration_master');

        $query = DB::table('student_master_firsts as s1')
            ->leftJoin('student_masters as sm', "sm.{$smCol}", '=', "s1.{$s1Col}")
            ->leftJoin('new_registration_bank_details_masters as b', "b.{$bCol}", '=', "s1.{$s1Col}")
            ->leftJoin('service_masters as svc', 's1.service_id', '=', 'svc.id');

        if ($hasFrm) {
            $query->leftJoin('fc_registration_master as frm', 'frm.pk', '=', "s1.{$s1Col}")
                  ->leftJoin('service_master as svc_frm', DB::raw('CAST(frm.service_master_pk AS UNSIGNED)'), '=', 'svc_frm.pk');
        }

        $serviceExpr = $hasFrm
            ? "COALESCE(NULLIF(TRIM(svc.service_code),''), NULLIF(TRIM(svc_frm.service_short_name),''), NULLIF(TRIM(svc_frm.service_name),''))"
            : "NULLIF(TRIM(svc.service_code),'')";

        $query->when($request->filled('form_id'), fn ($q) => $q->where('sm.form_id', (int) $request->form_id))
            ->when($request->filled('session_id'), fn ($q) => $q->where('sm.session_id', $request->session_id))
            ->when($request->filled('bank_status'), function ($q) use ($request) {
                if ($request->bank_status === 'filled') {
                    $q->whereNotNull('b.account_no');
                } else {
                    $q->whereNull('b.account_no');
                }
            });

        $otCodeSql = $this->bankOtCodeSql($query, $s1Col, $hasFrm);

        $query->when($request->filled('search'), function ($q) use ($request, $s1Col, $otCodeSql) {
                $s = '%' . $request->search . '%';
                $q->where(function ($qq) use ($s, $s1Col, $otCodeSql) {
                    $qq->where('s1.full_name', 'like', $s)
                       ->orWhere('s1.first_name', 'like', $s)
                       ->orWhere('s1.last_name', 'like', $s)
                       ->orWhere("s1.{$s1Col}", 'like', $s)
                       ->orWhereRaw($otCodeSql.' LIKE ?', [$s]);
                });
            })
            ->select([
                DB::raw("s1.{$s1Col} as user_id"),
                DB::raw("{$otCodeSql} as ot_code"),
                DB::raw("NULLIF(TRIM(COALESCE(NULLIF(TRIM(s1.full_name),''), CONCAT(COALESCE(s1.first_name,''),' ',COALESCE(s1.last_name,'')))), '') as full_name"),
                DB::raw("{$serviceExpr} as service_code"),
                's1.cadre',
                'b.bank_name', 'b.branch_name', 'b.ifsc_code',
                'b.account_no', 'b.account_holder_name', 'b.account_type', 'b.is_verified',
            ])
            ->orderBy('s1.full_name');

        $students   = $query->paginate(50)->withQueryString();
        $scopedForm = $request->filled('form_id') ? FcForm::find($request->form_id) : null;
        $forms      = FcForm::orderByDesc('id')->get();

        return view('fc.report.bank-details', compact('students', 'forms', 'scopedForm'));
    }

    // ── Export to CSV ─────────────────────────────────────────────────
    public function exportCsv(Request $request, string $type)
    {
        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename=fc_{$type}_".now()->format('Ymd_His').'.csv',
            'Pragma'              => 'no-cache',
        ];

        $callback = match($type) {
            'overview' => fn() => $this->exportOverviewCsv(),
            'service'  => fn() => $this->exportServiceCsv(),
            'state'    => fn() => $this->exportStateCsv(),
            'bank'     => fn() => $this->exportBankCsv($request),
            default    => abort(404),
        };

        return response()->stream($callback, 200, $headers);
    }

    private function exportOverviewCsv(): void
    {
        $out = fopen('php://output','w');
        fputcsv($out, ['S.No','Username','Full Name','Gender','Service','Service Code','Cadre',
                       'Allotted State','Mobile','Email','Step1','Step2','Step3','Bank','Travel','Docs','Status','Confirmed']);

        DB::table('student_master_firsts as s1')
          ->leftJoin('student_masters as sm','s1.username','=','sm.username')
          ->leftJoin('service_masters as svc','s1.service_id','=','svc.id')
          ->leftJoin('state_masters as st','s1.allotted_state_id','=','st.id')
          ->leftJoin('student_confirm_masters as sc','s1.username','=','sc.username')
          ->select('s1.*','svc.service_name','svc.service_code','st.state_name',
                   'sm.status','sm.step1_done','sm.step2_done','sm.step3_done',
                   'sm.bank_done','sm.travel_done','sm.docs_done','sc.declaration_accepted')
          ->orderBy('s1.full_name')
          ->chunk(200, function($rows) use ($out) {
              static $i = 0;
              foreach ($rows as $r) {
                  fputcsv($out, [
                      ++$i, $r->username, $r->full_name, $r->gender ?? '',
                      $r->service_name ?? '', $r->service_code ?? '', $r->cadre ?? '',
                      $r->state_name ?? '', $r->mobile_no ?? '', $r->email ?? '',
                      $r->step1_done ? 'Yes':'No', $r->step2_done ? 'Yes':'No',
                      $r->step3_done ? 'Yes':'No', $r->bank_done ? 'Yes':'No',
                      $r->travel_done ? 'Yes':'No', $r->docs_done ? 'Yes':'No', $r->status ?? 'INCOMPLETE',
                      $r->declaration_accepted ? 'Yes':'No',
                  ]);
              }
          });
        fclose($out);
    }

    private function exportServiceCsv(): void
    {
        $out = fopen('php://output','w');
        fputcsv($out, ['Service','Code','Total','Male','Female','Submitted','Docs Done']);
        DB::table('student_master_firsts as s1')
          ->join('service_masters as svc','s1.service_id','=','svc.id')
          ->leftJoin('student_masters as sm','s1.username','=','sm.username')
          ->select('svc.service_name','svc.service_code',
                   DB::raw('COUNT(*) as total'),
                   DB::raw('SUM(s1.gender="Male") as male'),
                   DB::raw('SUM(s1.gender="Female") as female'),
                   DB::raw('SUM(sm.status="SUBMITTED") as submitted'),
                   DB::raw('SUM(sm.docs_done=1) as docs_done'))
          ->groupBy('svc.id','svc.service_name','svc.service_code')
          ->orderBy('svc.service_name')
          ->each(fn($r) => fputcsv($out, [$r->service_name,$r->service_code,$r->total,$r->male,$r->female,$r->submitted,$r->docs_done]));
        fclose($out);
    }

    private function exportStateCsv(): void
    {
        $out = fopen('php://output','w');
        fputcsv($out, ['State','Code','Total','Male','Female','Submitted']);
        DB::table('student_master_firsts as s1')
          ->join('state_masters as st','s1.allotted_state_id','=','st.id')
          ->leftJoin('student_masters as sm','s1.username','=','sm.username')
          ->select('st.state_name','st.state_code',
                   DB::raw('COUNT(*) as total'),
                   DB::raw('SUM(s1.gender="Male") as male'),
                   DB::raw('SUM(s1.gender="Female") as female'),
                   DB::raw('SUM(sm.status="SUBMITTED") as submitted'))
          ->groupBy('st.id','st.state_name','st.state_code')
          ->orderBy('st.state_name')
          ->each(fn($r) => fputcsv($out, [$r->state_name,$r->state_code,$r->total,$r->male,$r->female,$r->submitted]));
        fclose($out);
    }

    /**
     * Joins the login on its pk (1:1) and returns the row's OT code SQL. The s1 id is a
     * credentials pk or a roster pk, so the username is resolved roster-first, the same
     * rule as fc_report_login_username_sql(); `frm` is already joined by the caller.
     */
    private function bankOtCodeSql(\Illuminate\Database\Query\Builder $query, string $s1Col, bool $hasFrm): string
    {
        $query->leftJoin('user_credentials as uc', 'uc.pk', '=', "s1.{$s1Col}");

        $username = $hasFrm
            ? 'COALESCE('.fc_report_roster_username_case('frm').", NULLIF(TRIM(uc.user_name),''), NULLIF(TRIM(frm.user_id),''))"
            : "NULLIF(TRIM(uc.user_name),'')";

        return fc_report_ot_code_sql($username);
    }

    private function exportBankCsv(Request $request): void
    {
        // Mirror the bank report query (bankDetails): these tables key on user_id,
        // not "username", and the identifier column is resolved via fc_user_col().
        $s1Col  = fc_user_col('student_master_firsts');
        $smCol  = fc_user_col('student_masters');
        $bCol   = fc_user_col('new_registration_bank_details_masters');
        $hasFrm = fc_schema_has_table('fc_registration_master');

        $out = fopen('php://output','w');
        fputcsv($out, ['User ID','OT Code','Full Name','Service','Bank Name','IFSC','Account No','Holder Name']);

        $query = DB::table('student_master_firsts as s1')
            ->leftJoin('student_masters as sm', "sm.{$smCol}", '=', "s1.{$s1Col}")
            ->leftJoin('new_registration_bank_details_masters as b', "b.{$bCol}", '=', "s1.{$s1Col}")
            ->leftJoin('service_masters as svc', 's1.service_id', '=', 'svc.id');

        if ($hasFrm) {
            $query->leftJoin('fc_registration_master as frm', 'frm.pk', '=', "s1.{$s1Col}")
                  ->leftJoin('service_master as svc_frm', DB::raw('CAST(frm.service_master_pk AS UNSIGNED)'), '=', 'svc_frm.pk');
        }

        $serviceExpr = $hasFrm
            ? "COALESCE(NULLIF(TRIM(svc.service_code),''), NULLIF(TRIM(svc_frm.service_short_name),''), NULLIF(TRIM(svc_frm.service_name),''))"
            : "NULLIF(TRIM(svc.service_code),'')";

        $otCodeSql = $this->bankOtCodeSql($query, $s1Col, $hasFrm);

        $query->whereNotNull('b.account_no')
            ->when($request->filled('form_id'), fn ($q) => $q->where('sm.form_id', (int) $request->form_id))
            ->select([
                DB::raw("s1.{$s1Col} as user_id"),
                DB::raw("{$otCodeSql} as ot_code"),
                DB::raw("NULLIF(TRIM(COALESCE(NULLIF(TRIM(s1.full_name),''), CONCAT(COALESCE(s1.first_name,''),' ',COALESCE(s1.last_name,'')))), '') as full_name"),
                DB::raw("{$serviceExpr} as service_code"),
                'b.bank_name', 'b.ifsc_code',
                'b.account_no', 'b.account_holder_name',
            ])
            ->orderBy('s1.full_name')
            ->each(fn ($r) => fputcsv($out, [
                $r->user_id, $r->ot_code ?? '', $r->full_name ?? '', $r->service_code ?? '',
                $r->bank_name ?? '', $r->ifsc_code ?? '',
                $r->account_no ?? '', $r->account_holder_name ?? '',
            ]));
        fclose($out);
    }

    public function formExportCsv(Request $request, FcForm $form)
    {
        $dataTable  = new FcFormOverviewDataTable($form);
        $steps      = $dataTable->steps;
        $trackerTable = $form->trackerStorageTable();
        $userKey    = $form->user_identifier ?: 'user_id';

        $query = $dataTable->query();
        $this->fcApplyFormOverviewFilters($query, $request, $form, $steps);

        $stepHeaders = $steps->pluck('step_name')->toArray();
        $headers = array_merge(
            ['S.No.', 'Username', 'OT Code', 'Full Name', 'Service', 'Cadre', 'State', 'Mobile'],
            $stepHeaders,
            ['Progress', 'Status']
        );

        $filename = 'fc_form_overview_' . $form->form_slug . '_' . now()->format('Ymd_His') . '.csv';

        return response()->stream(function () use ($query, $steps, $headers) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);

            $totalSteps = $steps->count();
            $i = 0;
            $query->orderBy('s1.full_name')->chunk(200, function ($rows) use ($out, $steps, $totalSteps, &$i) {
                foreach ($rows as $r) {
                    // A step that does not apply to this trainee exports as "N/A", never
                    // "No", and drops out of the progress denominator — same rule as the
                    // on-screen table, so the CSV and the report can't disagree.
                    $stepCols = $steps->map(function ($s) use ($r) {
                        if ($r->{$s->tracker_column} ?? 0) {
                            return 'Yes';
                        }

                        return ((int) ($r->{'waived_'.$s->tracker_column} ?? 0) === 1) ? 'N/A' : 'No';
                    })->toArray();

                    $totalDone  = $steps->filter(fn ($s) => ($r->{$s->tracker_column} ?? 0))->count();
                    $applicable = max(0, (int) ($r->steps_applicable ?? $totalSteps));

                    // Mirror the blade's status logic: derive from steps_done, not raw DB status
                    if (($r->status ?? '') === 'SUBMITTED') {
                        $statusLabel = 'SUBMITTED';
                    } elseif ($totalSteps > 0 && $applicable > 0 && $totalDone >= $applicable) {
                        $statusLabel = 'COMPLETE';
                    } else {
                        $statusLabel = 'INCOMPLETE';
                    }

                    fputcsv($out, array_merge(
                        [
                            ++$i,
                            $r->login_username ?? '',
                            $r->ot_code ?? '',
                            $r->full_name ?? '',
                            $r->service_code ?? '',
                            $r->cadre ?? '',
                            $r->allotted_state ?? '',
                            $r->mobile_no ?? '',
                        ],
                        $stepCols,
                        ["{$totalDone}/{$applicable}", $statusLabel]
                    ));
                }
            });

            fclose($out);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename={$filename}",
            'Pragma'              => 'no-cache',
        ]);
    }

    private function fcApplyFormOverviewFilters($query, Request $request, FcForm $form, $steps): void
    {
        $trackerTable = $form->trackerStorageTable();
        $userKey      = $form->user_identifier ?: 'user_id';
        $hasFrm       = fc_schema_has_table('fc_registration_master');

        if ($request->filled('status')) {
            // Same applicability rule as the DataTable badge and the summary cards: a step
            // that does not apply to a trainee must not keep them out of COMPLETE.
            $applicability = app(FcStepApplicabilityService::class);

            if ($request->status === 'COMPLETE') {
                $applicability->whereComplete($query, $steps, $trackerTable);
            } elseif ($request->status === 'INCOMPLETE') {
                $applicability->whereIncomplete($query, $steps, $trackerTable);
            } else {
                $query->where("{$trackerTable}.status", $request->status);
            }
        }

        if ($request->filled('service_id')) {
            $sid = $request->service_id;
            $query->where(function ($q) use ($sid, $hasFrm) {
                $q->where('s1.service_id', $sid);
                if ($hasFrm) {
                    $q->orWhere('frm.service_master_pk', $sid);
                }
            });
        }

        if ($request->filled('search')) {
            $term = '%' . $request->search . '%';
            $query->where(function ($q) use ($term, $trackerTable, $userKey, $hasFrm) {
                $q->where('s1.full_name', 'like', $term)
                  ->orWhere('s1.first_name', 'like', $term)
                  ->orWhere('s1.last_name', 'like', $term)
                  ->orWhereRaw("CONCAT(COALESCE(s1.first_name,''), ' ', COALESCE(s1.last_name,'')) LIKE ?", [$term])
                  ->orWhere('s1.mobile_no', 'like', $term)
                  ->orWhere('uc.user_name', 'like', $term)
                  ->orWhere("{$trackerTable}.{$userKey}", 'like', $term)
                  ->orWhereRaw(fc_report_ot_code_sql(fc_report_login_username_sql($trackerTable, $trackerTable)).' LIKE ?', [$term]);
                if ($hasFrm) {
                    $q->orWhere('frm.user_id', 'like', $term);
                }
            });
        }
    }

    public function formExportPdfZip(Request $request, FcForm $form)
    {
        @set_time_limit(0);

        $dataTable    = new FcFormOverviewDataTable($form);
        $steps        = $dataTable->steps;
        $userKey      = $form->user_identifier ?: 'user_id';

        $query = $dataTable->query();
        $this->fcApplyFormOverviewFilters($query, $request, $form, $steps);

        // rank / exam year for the shared archive naming rule; they live on the roster, which
        // the overview query only joins when the tracker keys on user_id.
        if ($userKey === 'user_id' && fc_schema_has_table('fc_registration_master')) {
            $query->addSelect([
                DB::raw("NULLIF(TRIM(`frm`.`rank`), '') as reg_rank"),
                DB::raw("NULLIF(TRIM(`frm`.`exam_year`), '') as exam_year"),
            ]);
        }

        $rows = $query->orderBy('s1.full_name')->get();

        if ($rows->isEmpty()) {
            return back()->with('error', 'No students match the current filters. Nothing to export.');
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'fc_pdf_zip_');
        $zip     = new \ZipArchive();
        if ($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return back()->with('error', 'Could not create ZIP archive.');
        }

        $folder    = $this->safeZipName($form->form_name) ?: ('form_' . $form->id);
        $added     = 0;
        $seen      = [];
        $usedNames = [];

        foreach ($rows as $r) {
            $uid = $r->{$userKey} ?? null;
            if ($uid === null || $uid === '' || isset($seen[(string) $uid])) {
                continue;
            }
            $seen[(string) $uid] = true;

            $bytes = $this->fcStudentRegistrationPdfBytes((string) $uid);
            if ($bytes === null) {
                continue;
            }

            // <username>_<rank>_<exam year> — the one archive naming rule, shared with every
            // other FC download so the same trainee is named identically in all of them.
            $name = fc_archive_entry_stem(
                $r->login_username ?? (string) $uid,
                $r->reg_rank ?? null,
                $r->exam_year ?? null,
                (string) ($r->full_name ?? ''),
                $usedNames
            ) . '.pdf';

            $zip->addFromString($folder . '/' . $name, $bytes);
            $added++;
        }

        $zip->close();

        if ($added === 0) {
            @unlink($tmpPath);
            return back()->with('error', 'Could not generate any PDFs. Nothing to export.');
        }

        $filename = $folder . '_profiles_' . now()->format('Ymd_His') . '.zip';

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    public function firstTwoStepsIndex(Request $request)
    {
        $selectedFormId = (int) $request->input('form_id', 0);
        $form = $selectedFormId > 0 ? FcForm::find($selectedFormId) : null;

        $dataTable = new FcDescriptiveRollReportDataTable($form);

        // DataTables server-side AJAX → return JSON scoped to the selected course.
        if ($request->ajax()) {
            return $dataTable->ajax();
        }

        return $dataTable->render('fc.report.first-two-index', array_merge(
            ['form' => $form],
            ['forms' => $this->fcReportCourseOptions()]
        ));
    }

    /**
     * Course-wise Document Verification report (student list + course filter),
     * mirroring the Descriptive Roll / Health Risk reports. Each row links to the
     * standalone per-student document verification page.
     */
    public function documentVerificationIndex(Request $request)
    {
        $selectedFormId = (int) $request->input('form_id', 0);
        $form = $selectedFormId > 0 ? FcForm::find($selectedFormId) : null;

        $dataTable = new FcDocumentVerificationReportDataTable($form);

        // DataTables server-side AJAX → return JSON scoped to the selected course.
        if ($request->ajax()) {
            return $dataTable->ajax();
        }

        return $dataTable->render('fc.report.document-verification-index', array_merge(
            ['form' => $form],
            ['forms' => $this->fcReportCourseOptions()]
        ));
    }

    public function healthRiskReport(Request $request)
    {
        $selectedFormId = (int) $request->input('form_id', 0);
        $form = $selectedFormId > 0 ? FcForm::find($selectedFormId) : null;

        $dataTable = new FcHealthRiskReportDataTable($form);

        if ($request->ajax()) {
            return $dataTable->ajax();
        }

        return $dataTable->render('fc.report.health-risk-index', array_merge(
            ['form' => $form],
            ['forms' => $this->fcReportCourseOptions()]
        ));
    }

    public function healthRiskPrint(Request $request)
    {
        try {
            $ctx = $this->buildHealthRiskExportContext($request);
            return view('fc.report.health-risk-export', array_merge($ctx, ['mode' => 'print']));
        } catch (\Throwable $e) {
            return redirect()->route('admin.reports.health-risk')->with('error', 'Select a course first, then Print.');
        }
    }

    public function healthRiskExportPdf(Request $request)
    {
        try {
            $ctx = $this->buildHealthRiskExportContext($request);
            $pdf = Pdf::loadView('fc.report.health-risk-export', array_merge($ctx, ['mode' => 'pdf']))
                ->setPaper('A4', 'landscape')
                ->setOptions([
                    'defaultFont' => 'sans-serif',
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled' => false,
                    'dpi' => 96,
                ]);
            return $pdf->download('health_risk_' . date('Y-m-d_His') . '.pdf');
        } catch (\Throwable $e) {
            return redirect()->route('admin.reports.health-risk')->with('error', 'PDF export failed. Select a course and try again.');
        }
    }

    public function healthRiskExportExcel(Request $request)
    {
        try {
            $ctx = $this->buildHealthRiskExportContext($request);
            return Excel::download(
                new FcHealthRiskExport(
                    $ctx['rows'],
                    $ctx['filters'],
                    $ctx['export_date'],
                    $ctx['record_count'],
                    $ctx['visible_keys'],
                    $ctx['column_headers']
                ),
                'health_risk_' . now()->format('Y-m-d_H-i') . '.xlsx'
            );
        } catch (\Throwable $e) {
            return redirect()->route('admin.reports.health-risk')->with('error', 'Excel export failed. Select a course and try again.');
        }
    }

    private function buildHealthRiskExportContext(Request $request): array
    {
        $form = FcForm::find((int) $request->input('form_id', 0));
        if (! $form) {
            throw new \RuntimeException('No course selected.');
        }
        $courseName = DB::table('fc_forms')
            ->leftJoin('course_master as cm', 'fc_forms.course_master_pk', '=', 'cm.pk')
            ->where('fc_forms.id', $form->id)
            ->value(DB::raw('COALESCE(cm.course_name, fc_forms.form_name)'));

        // Export columns in the same order as the on-screen DataTable.
        $columnHeaders = array_merge(
            ['s_no' => 'S.No.', 'username' => 'Username', 'ot_code' => 'OT Code', 'full_name' => 'Full Name', 'service' => 'Service'],
            FcHealthRiskReportDataTable::HEALTH_COLUMNS
        );
        $allKeys = array_keys($columnHeaders);

        $visibleKeys = $allKeys;
        if ($request->filled('visible_columns')) {
            $indices = array_map('intval', array_filter(explode(',', (string) $request->visible_columns), 'strlen'));
            $picked = [];
            foreach ($indices as $i) {
                if (isset($allKeys[$i])) {
                    $picked[] = $allKeys[$i];
                }
            }
            if ($picked !== []) {
                $visibleKeys = $picked;
            }
        }

        $term    = trim((string) ($request->input('search') ?: $request->input('search_term') ?: ''));
        $records = collect();

        // The course may not have an FC form (no health data) — then the report is empty.
        if ($form) {
            $query = (new FcHealthRiskReportDataTable($form))->query();

            if ($term !== '') {
                $like    = '%' . $term . '%';
                $t       = $form->trackerStorageTable();
                $userKey = $form->user_identifier ?: 'user_id';
                $hasFrm  = fc_schema_has_table('fc_registration_master');
                $query->where(function ($sub) use ($like, $t, $userKey, $hasFrm) {
                    $sub->where('s1.full_name', 'like', $like)
                        ->orWhere('s1.first_name', 'like', $like)
                        ->orWhere('s1.last_name', 'like', $like)
                        ->orWhere('s1.mobile_no', 'like', $like)
                        ->orWhere('uc.user_name', 'like', $like)
                        ->orWhere("{$t}.{$userKey}", 'like', $like)
                        ->orWhereRaw(fc_report_ot_code_sql(fc_report_login_username_sql($t, $t)).' LIKE ?', [$like]);
                    if ($hasFrm) {
                        $sub->orWhere('frm.user_id', 'like', $like);
                    }
                });
            }

            $records = $query->orderBy('s1.full_name')->get();
        }

        $healthCols = array_keys(FcHealthRiskReportDataTable::HEALTH_COLUMNS);

        $rows = [];
        foreach ($records as $i => $r) {
            $full = [
                's_no'      => $i + 1,
                'username'  => $r->login_username ?? '—',
                'ot_code'   => $r->ot_code ?? '—',
                'full_name' => $r->full_name ?? '—',
                'service'   => $r->service_code ?? '—',
            ];
            foreach ($healthCols as $c) {
                $val = trim((string) ($r->{$c} ?? ''));
                $full[$c] = $val === '' ? '—' : $val;
            }
            $rows[] = array_intersect_key($full, array_flip($visibleKeys));
        }

        return [
            'rows'           => $rows,
            'visible_keys'   => $visibleKeys,
            'column_headers' => $columnHeaders,
            'filters'        => ['course' => $courseName ?: ($form?->form_name ?? '—'), 'search' => $term !== '' ? $term : '—'],
            'record_count'   => $records->count(),
            'export_date'    => now()->format('d-m-Y H:i'),
        ];
    }

    /**
     * Number of leading form steps included in the "Descriptive Roll" report
     * (Descriptive Roll + Descriptive Roll Continue…).
     */
    private const FIRST_TWO_STEP_LIMIT = 2;

    private function fcReportCourseOptions()
    {
        $today = now()->format('Y-m-d');

        return DB::table('fc_forms')
            ->leftJoin('course_master as cm', 'fc_forms.course_master_pk', '=', 'cm.pk')
            ->where('fc_forms.is_active', 1)
            ->orderBy('fc_forms.form_name')
            ->get(['fc_forms.id', 'fc_forms.form_name', 'cm.course_name', 'cm.end_date'])
            ->map(function ($f) use ($today) {
                $f->course_type = ($f->end_date !== null && $f->end_date < $today) ? 'archived' : 'active';
                return $f;
            });
    }

    public function firstTwoStepsStudentPdf(string $username)
    {
        $bytes = $this->fcStudentRegistrationPdfBytes($username, self::FIRST_TWO_STEP_LIMIT);
        abort_unless($bytes !== null, 404, "Student '{$username}' not found.");

        $filename = 'Descriptive_Roll_'.$this->fcPdfFileNameStem($username).'_'.now()->format('Ymd_His').'.pdf';

        return response($bytes, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Trainee-facing download of their OWN descriptive roll, offered on the form dashboard
     * once every applicable step is complete.
     *
     * Deliberately takes NO username: the identity comes from Auth::id() alone, so this
     * cannot be pointed at another trainee's profile. (The admin equivalent,
     * admin.reports.descriptive-roll.student.pdf, does accept a username — it sits behind
     * the admin report routes.)
     *
     * The gate is intentionally STRICTER than the document. The PDF renders only the first
     * two steps (FIRST_TWO_STEP_LIMIT — the descriptive roll proper, matching the admin PDF
     * and both ZIP exports), but the download is withheld until every APPLICABLE step is
     * done. That is an academy policy — a trainee should have finished their registration
     * before self-printing from it — not a constraint of the document's contents. Do not
     * "fix" the two to agree by relaxing the gate: the stricter check is the requirement.
     */
    public function myDescriptiveRollPdf(FcForm $form)
    {
        $userId = (int) Auth::id();
        abort_unless($userId !== 0, 403);

        $flow  = app(FcRegistrationFlowService::class);
        // Explicit column list (G1) — only what the completion and applicability checks read.
        $steps = $form->activeSteps()->get(FcStepApplicabilityService::stepColumns());
        $status = $flow->buildStepCompletionByStepId($form, $steps, $userId);

        [$done, $total] = app(FcStepApplicabilityService::class)->progress($steps, $userId, $status);

        if ($total < 1 || $done < $total) {
            return redirect()
                ->route('fc-reg.forms.dashboard', $form)
                ->with('error', 'Please complete all the steps before downloading your descriptive roll.');
        }

        $identifier = (string) fc_user_val('student_master_firsts', $userId);
        $bytes = $this->fcStudentRegistrationPdfBytes($identifier, self::FIRST_TWO_STEP_LIMIT);

        if ($bytes === null) {
            return redirect()
                ->route('fc-reg.forms.dashboard', $form)
                ->with('error', 'Your registration details could not be found. Please contact the academy.');
        }

        $filename = 'Descriptive_Roll_'.$this->fcPdfFileNameStem($identifier).'_'.now()->format('Ymd_His').'.pdf';

        return response($bytes, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function firstTwoStepsZip(Request $request)
    {
        @set_time_limit(0);

        $plan = $this->fcDescriptiveRollZipPlan($request);
        if (isset($plan['error'])) {
            return back()->with('error', $plan['error']);
        }

        @ini_set('memory_limit', '1024M');

        $tmpPath = tempnam(sys_get_temp_dir(), 'fc_dr_zip_');
        $zip     = new \ZipArchive();
        if ($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return back()->with('error', 'Could not create ZIP archive.');
        }

        // Rendered in chunks with the ZIP closed (flushed to disk) after each, so a
        // 1000+ file export does not accumulate every PDF in memory at once.
        $added = 0;
        foreach (array_chunk($plan['students'], 100) as $chunk) {
            $added += $this->fcDescriptiveRollAddToZip($zip, $chunk, $plan['form']);
            $zip->close();
            $zip->open($tmpPath);
        }
        $zip->close();

        if ($added === 0) {
            @unlink($tmpPath);
            return back()->with('error', 'Could not generate any PDFs. Nothing to export.');
        }

        return response()->download($tmpPath, $plan['filename'], [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Step-wise ZIP export, so a large course never runs as one long request.
     *
     * Rendering is ~1s per PDF (mPDF), so 500 trainees in one request ran ~9 minutes and
     * was cut off by the server / proxy timeouts before anything was sent. The page now
     * calls start, then step repeatedly (each request renders one small batch into the
     * same ZIP on disk and reports progress), then download.
     */
    private const DR_ZIP_BATCH = 20;

    private const DR_ZIP_TTL_SECONDS = 3 * 3600;

    public function firstTwoStepsZipStart(Request $request)
    {
        $plan = $this->fcDescriptiveRollZipPlan($request);
        if (isset($plan['error'])) {
            return response()->json(['message' => $plan['error']], 422);
        }

        $dir = $this->fcDescriptiveRollZipDir();
        // Remove archives abandoned by earlier runs (closed tab, never downloaded).
        foreach (glob($dir . '/*.zip') ?: [] as $old) {
            if (@filemtime($old) < time() - self::DR_ZIP_TTL_SECONDS) {
                @unlink($old);
            }
        }

        $token = \Illuminate\Support\Str::random(40);
        Cache::put($this->fcDescriptiveRollZipKey($token), [
            'user'     => Auth::id(),
            'form_id'  => $plan['form']->id,
            'filename' => $plan['filename'],
            'students' => $plan['students'],
            'pos'      => 0,
            'added'    => 0,
        ], self::DR_ZIP_TTL_SECONDS);

        return response()->json(['export_id' => $token, 'total' => count($plan['students'])]);
    }

    public function firstTwoStepsZipStep(Request $request)
    {
        @set_time_limit(0);

        $token = (string) $request->input('export_id', '');
        $key   = $this->fcDescriptiveRollZipKey($token);

        // One batch at a time per export: a double-fired request must not write the same
        // ZIP concurrently.
        $lock = Cache::lock($key . ':lock', 300);
        if (! $lock->get()) {
            return response()->json(['message' => 'Busy, retrying.'], 409);
        }

        try {
            $state = $this->fcDescriptiveRollZipState($token);
            if ($state === null) {
                return response()->json(['message' => 'This export has expired. Please start the download again.'], 410);
            }

            $form  = FcForm::find($state['form_id']);
            $total = count($state['students']);
            $batch = array_slice($state['students'], $state['pos'], self::DR_ZIP_BATCH);

            if ($form && $batch !== []) {
                $path = $this->fcDescriptiveRollZipDir() . '/' . $token . '.zip';
                $zip  = new \ZipArchive();
                if ($zip->open($path, \ZipArchive::CREATE) !== true) {
                    return response()->json(['message' => 'Could not create ZIP archive.'], 500);
                }
                $state['added'] += $this->fcDescriptiveRollAddToZip($zip, $batch, $form);
                $zip->close();
            }

            $state['pos'] = min($total, $state['pos'] + count($batch));
            Cache::put($key, $state, self::DR_ZIP_TTL_SECONDS);

            return response()->json([
                'processed' => $state['pos'],
                'total'     => $total,
                'added'     => $state['added'],
                'done'      => $state['pos'] >= $total,
            ]);
        } finally {
            $lock->release();
        }
    }

    public function firstTwoStepsZipDownload(Request $request)
    {
        $token = (string) $request->query('export_id', '');
        $state = $this->fcDescriptiveRollZipState($token);
        $path  = $this->fcDescriptiveRollZipDir() . '/' . $token . '.zip';

        if ($state === null || $state['pos'] < count($state['students'])) {
            return back()->with('error', 'This export is not ready or has expired. Please start the download again.');
        }

        if ($state['added'] === 0 || ! is_file($path)) {
            return back()->with('error', 'Could not generate any PDFs. Nothing to export.');
        }

        // Repeatable until the export expires: the state and the file are NOT dropped here.
        // When they were, any second request for this URL — Chrome resuming or retrying an
        // interrupted download, or a double trigger — was redirected back to the report and
        // Chrome saved that page as "descriptive-roll.htm" instead of the ZIP. Archives older
        // than DR_ZIP_TTL_SECONDS are removed by the next start().
        return response()->download($path, $state['filename'], [
            'Content-Type' => 'application/zip',
        ]);
    }

    /** The export's state, or null when unknown, expired, or started by another user. */
    private function fcDescriptiveRollZipState(string $token): ?array
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        $state = Cache::get($this->fcDescriptiveRollZipKey($token));

        return is_array($state) && ($state['user'] ?? null) === Auth::id() ? $state : null;
    }

    private function fcDescriptiveRollZipKey(string $token): string
    {
        return 'fc_dr_zip:' . $token;
    }

    private function fcDescriptiveRollZipDir(): string
    {
        $dir = storage_path('app/temp/fc-dr-zip');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * The students to export (de-duplicated, each with its ZIP entry name) for the
     * selected course and filters, or ['error' => message].
     *
     * @return array{form: FcForm, filename: string, students: list<array{uid: string, entry: string}>}|array{error: string}
     */
    private function fcDescriptiveRollZipPlan(Request $request): array
    {
        $selectedFormId = (int) $request->input('form_id', 0);
        $form = $selectedFormId > 0 ? FcForm::find($selectedFormId) : null;
        if (! $form) {
            return ['error' => 'Please select a course first.'];
        }

        $dataTable = new FcFormOverviewDataTable($form);
        $steps     = $dataTable->steps;
        $userKey   = $form->user_identifier ?: 'user_id';

        $query = $dataTable->query();
        $this->fcApplyFormOverviewFilters($query, $request, $form, $steps);
        // rank / exam year for the shared archive naming rule; they live on the roster, which
        // the overview query only joins when the tracker keys on user_id.
        if ($userKey === 'user_id' && fc_schema_has_table('fc_registration_master')) {
            $query->addSelect([
                DB::raw("NULLIF(TRIM(`frm`.`rank`), '') as reg_rank"),
                DB::raw("NULLIF(TRIM(`frm`.`exam_year`), '') as exam_year"),
            ]);
        }

        $rows = $query->orderBy('s1.full_name')->get();

        if ($rows->isEmpty()) {
            return ['error' => 'No students match the current filters. Nothing to export.'];
        }

        $folder = $this->safeZipName($form->form_name) ?: ('course_' . $form->id);

        // De-duplicate students and pre-compute each unique PDF file name.
        $students  = [];
        $seen      = [];
        $usedNames = [];
        foreach ($rows as $r) {
            $uid = $r->{$userKey} ?? null;
            if ($uid === null || $uid === '' || isset($seen[(string) $uid])) {
                continue;
            }
            $seen[(string) $uid] = true;

            // <username>_<rank>_<exam year> — same rule as every other FC archive.
            $name = fc_archive_entry_stem(
                $r->login_username ?? (string) $uid,
                $r->reg_rank ?? null,
                $r->exam_year ?? null,
                (string) ($r->full_name ?? ''),
                $usedNames
            ) . '.pdf';

            $students[] = ['uid' => (string) $uid, 'entry' => $folder . '/' . $name];
        }

        // "Download Selected": keep only the ticked students (ids as the table sends them).
        $selected = $request->input('uids');
        if (is_array($selected) && $selected !== []) {
            $wanted   = array_flip(array_map('strval', $selected));
            $students = array_values(array_filter($students, fn ($s) => isset($wanted[$s['uid']])));
        }

        if ($students === []) {
            return ['error' => 'No students to export.'];
        }

        return [
            'form'     => $form,
            'filename' => $folder . '_descriptive_roll_' . now()->format('Ymd_His') . '.zip',
            'students' => $students,
        ];
    }

    /**
     * Render each student's Descriptive Roll PDF into the open ZIP. Returns how many were added.
     *
     * Only the 'chrome' engine uses the parallel pool. Under the mPDF default every trainee
     * goes through fcStudentRegistrationPdfBytes(), so the ZIP holds the same document the
     * trainee downloads.
     *
     * @param  list<array{uid: string, entry: string}>  $students
     */
    private function fcDescriptiveRollAddToZip(\ZipArchive $zip, array $students, FcForm $form): int
    {
        $added  = 0;
        $failed = $students;

        if ($this->fcRegistrationWillUseChrome()) {
            // Reference the font by file:// (once) rather than embedding ~200KB of base64 in
            // every page, so many renders can run concurrently.
            $fontFaceCss   = $this->fcRegistrationChromeFontFaceCss();
            $fontFamilyCss = $fontFaceCss !== ''
                ? "'FcRegPdf', 'DejaVu Sans', sans-serif"
                : "'DejaVu Sans', sans-serif";

            // Each Chrome uses ~200-300MB; tune with FC_PDF_ZIP_CONCURRENCY. Failures are
            // retried sequentially below, so an over-high value degrades gracefully.
            $concurrency = max(1, min(16, (int) env('FC_PDF_ZIP_CONCURRENCY', 4)));
            $work = storage_path('app/temp/fc-pdf');
            if (! is_dir($work)) {
                @mkdir($work, 0755, true);
            }

            $failed   = [];
            $pdfPaths = $this->fcRenderPdfFilesBatchChrome(
                array_keys($students),
                function ($i) use ($students, $form, $fontFaceCss, $fontFamilyCss) {
                    return $this->fcBuildFirstTwoHtml($students[$i]['uid'], $form, $fontFaceCss, $fontFamilyCss);
                },
                $concurrency,
                $work
            );

            foreach ($pdfPaths as $i => $pdfPath) {
                if ($pdfPath !== null && is_file($pdfPath) && @filesize($pdfPath) > 0) {
                    $zip->addFromString($students[$i]['entry'], (string) file_get_contents($pdfPath));
                    $added++;
                } else {
                    // Parallel render failed (e.g. Chrome killed under load) → retry below.
                    $failed[] = $students[$i];
                }
                if ($pdfPath !== null) {
                    @unlink($pdfPath);
                }
            }
        }

        // mPDF default, and the sequential retry for any parallel failures.
        foreach ($failed as $stu) {
            $bytes = $this->fcStudentRegistrationPdfBytes($stu['uid'], self::FIRST_TWO_STEP_LIMIT);
            if ($bytes === null) {
                continue;
            }
            $zip->addFromString($stu['entry'], $bytes);
            $added++;
        }

        return $added;
    }

    private function fcBuildFirstTwoHtml(string $username, ?FcForm $form, string $fontFaceCss, string $fontFamilyCss): ?string
    {
        $data = $this->fcStudentPdfViewData($username, self::FIRST_TWO_STEP_LIMIT, $form);
        if ($data === null) {
            return null;
        }

        return view('fc.report.student-detail-pdf', array_merge($data, [
            'pdfFontFaceCss'   => $fontFaceCss,
            'pdfFontFamilyCss' => $fontFamilyCss,
            // Only ever fed to the parallel Chrome pool; the no-Chrome branch of the ZIP
            // export goes through fcStudentRegistrationPdfBytes(), which picks for itself.
            'pagedShell'       => true,
        ]))->render();
    }

    private function fcRenderPdfFilesBatchChrome(array $keys, callable $htmlProducer, int $concurrency, string $work): array
    {
        $bin = $this->fcRegistrationChromeBinary();
        if ($bin === null) {
            return [];
        }

        $results = [];
        $running = [];   // key => ['proc'=>Process,'html'=>path,'pdf'=>path]  |  null (produced-but-not-started)
        $pending = array_values($keys);
        $idx = 0;
        $total = count($pending);

        $startOne = function ($key) use (&$running, $htmlProducer, $bin, $work) {
            $html = $htmlProducer($key);
            if (! is_string($html) || $html === '') {
                $running[$key] = null;
                return;
            }
            $id = uniqid('fcreg_', true);
            $htmlPath = $work . '/' . $id . '.html';
            $pdfPath  = $work . '/' . $id . '.pdf';
            $profDir  = $work . '/' . $id . '_prof';
            if (@file_put_contents($htmlPath, $html) === false) {
                $running[$key] = null;
                return;
            }
            $cmd = [
                $bin,
                '--headless=new',
                '--disable-gpu',
                '--no-sandbox',
                '--disable-dev-shm-usage',
                // A UNIQUE profile dir per process — parallel Chrome instances sharing the
                // default profile deadlock on its SingletonLock.
                '--user-data-dir=' . $profDir,
                '--no-first-run',
                '--no-default-browser-check',
                '--disable-extensions',
                '--disable-background-networking',
                '--disable-sync',
                '--disable-crash-reporter',
                '--no-pdf-header-footer',
                '--virtual-time-budget=15000',
                '--print-to-pdf=' . $pdfPath,
                'file://' . str_replace('\\', '/', $htmlPath),
            ];
            try {
                $proc = new Process($cmd);
                $proc->setTimeout(90);
                // Chrome writes the PDF to a file (--print-to-pdf), so we never read its
                // stdout/stderr. Disabling output avoids creating pipes — without this,
                // concurrent processes inherit each other's pipe FDs and deadlock on EOF.
                $proc->disableOutput();
                $proc->start();
            } catch (\Throwable $e) {
                @unlink($htmlPath);
                $running[$key] = null;
                return;
            }
            $running[$key] = ['proc' => $proc, 'html' => $htmlPath, 'pdf' => $pdfPath, 'prof' => $profDir];
        };

        while ($idx < $total && count($running) < $concurrency) {
            $startOne($pending[$idx++]);
        }

        while ($running !== []) {
            foreach (array_keys($running) as $key) {
                $info = $running[$key];

                // Produced-but-not-started (empty HTML / write failure) → resolve immediately.
                if ($info === null) {
                    $results[$key] = null;
                    unset($running[$key]);
                    if ($idx < $total) {
                        $startOne($pending[$idx++]);
                    }
                    continue;
                }

                // start() does not auto-enforce setTimeout — poll it so a stuck Chrome
                // is killed instead of blocking the whole export forever.
                try {
                    $info['proc']->checkTimeout();
                } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $e) {
                    $results[$key] = null;
                    @unlink($info['html']);
                    if (is_file($info['pdf'])) {
                        @unlink($info['pdf']);
                    }
                    $this->fcRmDirRecursive($info['prof']);
                    unset($running[$key]);
                    if ($idx < $total) {
                        $startOne($pending[$idx++]);
                    }
                    continue;
                }

                if (! $info['proc']->isRunning()) {
                    $ok = $info['proc']->isSuccessful() && is_file($info['pdf']) && @filesize($info['pdf']) > 0;
                    $results[$key] = $ok ? $info['pdf'] : null;
                    @unlink($info['html']);
                    if (! $ok && is_file($info['pdf'])) {
                        @unlink($info['pdf']);
                    }
                    $this->fcRmDirRecursive($info['prof']);
                    unset($running[$key]);
                    if ($idx < $total) {
                        $startOne($pending[$idx++]);
                    }
                }
            }

            if ($running !== []) {
                usleep(40000); // 40ms
            }
        }

        return $results;
    }

    private function fcRmDirRecursive(string $dir): void
    {
        if ($dir === '' || ! is_dir($dir)) {
            return;
        }
        $items = @scandir($dir);
        if ($items === false) {
            @rmdir($dir);
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && ! is_link($path)) {
                $this->fcRmDirRecursive($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function fcStudentRegistrationPdfBytes(string $username, ?int $stepLimit = null): ?string
    {
        $viewData = $this->fcStudentRegistrationPdfViewData($username, $stepLimit);
        if ($viewData === null) {
            return null;
        }

        // The template is rendered per engine — each needs different markup: only Chrome
        // gets the repeating page shell (Dompdf cannot paginate inside a table cell), and
        // only mPDF drops @page and the fixed page frame.
        return $this->fcRenderPdfFromHtml(
            fn (string $engine) => view(
                'fc.report.student-detail-pdf',
                $this->fcRegistrationPdfViewDataForEngine($viewData, $engine)
            )->render(),
            'FC Registration - '.$username
        );
    }

    /**
     * Everything the registration-profile template needs.
     *
     * Extracted so the browser Print view renders from the SAME data and the SAME template
     * as the downloaded PDF — printing the on-screen report instead produced a different
     * document (screen card layout, two-column field grid).
     *
     * @return array<string,mixed>|null
     */
    private function fcStudentRegistrationPdfViewData(string $username, ?int $stepLimit = null): ?array
    {
        // No with([...]): the session / service / allottedState relations were eager-loaded and
        // never read — this template renders from $sections. Three queries per PDF, and per
        // trainee in the bulk ZIP export. Only the name parts and the two file paths are used.
        $step1 = StudentMasterFirst::where(fc_user_col('student_master_firsts'), $username)->first();
        if (! $step1) {
            return null;
        }

        // step2 / master / bank / qualifications / employments / languages used to be loaded
        // here as well — six queries per PDF whose results this template never reads (it
        // renders from $sections). The bulk ZIP export ran them once per trainee.

        // A step limit means this is the Descriptive Roll, not the full admin profile.
        $sections = $this->fcStudentPdfSanitizeSections(
            app(RegistrationService::class)->buildPdfSectionsFromFormDefinition((int) $username, null, $stepLimit),
            $stepLimit !== null
        );

        $pdfFontFaceCss = $this->fcRegistrationEmbeddedFontFaceCss();
        $pdfFontFamilyCss = $pdfFontFaceCss !== ''
            ? "'FcRegPdf', 'DejaVu Sans', sans-serif"
            : "'DejaVu Sans', sans-serif";

        return [
            'sections'       => $sections,
            'username'       => $this->fcPdfSanitizeText($username),
            'userId'         => $this->fcPdfSanitizeText($username),
            'pdfFullName'    => $this->fcPdfSanitizeText($this->fcPdfDisplayName($step1)),
            'printedAt'      => $this->fcPdfSanitizeText(now()->format('d/m/Y H:i')),
            'photoDataUri'   => $this->fcRegistrationPhotoDataUri($step1->photo_path),
            'signatureDataUri' => $this->fcRegistrationPhotoDataUri(
                $this->fcRegistrationSignaturePath($step1, $username),
                220,
                110
            ),
            'courseHeader'   => $this->fcPdfCourseHeader(),
            'lbsnaaLogoDataUri' => $this->fcReportLbsnaaLogoDataUri(),
            // Drives the Descriptive-Roll-only omissions in the template (User ID row).
            'isDescriptiveRoll' => $stepLimit !== null,
            'pdfFontFaceCss' => $pdfFontFaceCss,
            'pdfFontFamilyCss' => $pdfFontFamilyCss,
        ];
    }

    /**
     * Per-engine additions to the registration-profile view data.
     *
     * @param  array<string,mixed>  $viewData
     * @return array<string,mixed>
     */
    private function fcRegistrationPdfViewDataForEngine(array $viewData, string $engine): array
    {
        if ($engine !== 'mpdf') {
            return $viewData + ['pagedShell' => $engine === 'chrome'];
        }

        // mPDF resolves a Devanagari font per text run itself (autoLangToFont). Handing it
        // the base64 @font-face the other two engines need would embed 580 KB for nothing.
        return array_merge($viewData, [
            'mpdfMode' => true,
            'pagedShell' => false,
            'pdfFontFaceCss' => '',
            'pdfFontFamilyCss' => 'sans-serif',
        ]);
    }

    /**
     * Which engine renders the registration PDF.
     *
     * mPDF by default, and that is the point: it ships with the application (composer.lock
     * pins the version), so a server with no headless Chrome produces the SAME document as
     * a developer's laptop instead of silently dropping to a looser, differently-paginated
     * Dompdf render. It also shapes Devanagari properly — Dompdf drops the anusvara, so
     * "लिंग" printed as "लिग" on any Chrome-less box.
     *
     * FC_REGISTRATION_PDF_ENGINE=chrome|dompdf forces the old paths; 'chrome' still falls
     * back to Dompdf when no binary is found, which is what 'auto' used to mean.
     */
    private function fcRegistrationPdfEngine(): string
    {
        // config(), not env(): env() outside a config file returns its default once
        // `php artisan config:cache` has run, so an .env override was silently ignored on a
        // config-cached deployment — the documented one-line rollback did not actually roll
        // back. config/fc.php still reads the same env var, so existing .env files keep
        // working in both states.
        $engine = strtolower(trim((string) config('fc.pdf_engine', 'mpdf')));

        return in_array($engine, ['mpdf', 'chrome', 'dompdf'], true) ? $engine : 'mpdf';
    }

    /**
     * Will this render go through headless Chrome? Callers need to know BEFORE building the
     * HTML, because the repeating page shell in the template is Chrome-only: Dompdf cannot
     * paginate content inside a table cell and drops everything after page one.
     */
    private function fcRegistrationWillUseChrome(): bool
    {
        return $this->fcRegistrationPdfEngine() === 'chrome'
            && $this->fcRegistrationChromeBinary() !== null;
    }

    /**
     * @param  string|\Closure(string):string  $html  A closure is called with the name of the
     *                                                engine actually used ('mpdf'|'chrome'|
     *                                                'dompdf'), so the template can be built
     *                                                for it — each one needs different markup.
     */
    private function fcRenderPdfFromHtml(string|\Closure $html, string $titleInfo): string
    {
        $engine = $this->fcRegistrationPdfEngine();
        $build = $html instanceof \Closure ? $html : fn (string $for) => $html;

        if ($engine === 'mpdf') {
            return $this->fcRegistrationPdfRenderMpdf($build('mpdf'), $titleInfo);
        }

        if ($this->fcRegistrationWillUseChrome()) {
            $chromePdf = $this->fcRegistrationPdfRenderChrome($build('chrome'));
            if ($chromePdf !== null) {
                return $chromePdf;
            }
            Log::info('FC registration PDF: using Dompdf fallback (Chrome unavailable or failed)', [
                'engine' => $engine,
                'chrome_bin' => $this->fcRegistrationChromeBinary(),
            ]);
        }

        $this->fcEnsureDompdfFontCacheDir();

        return Pdf::loadHTML($build('dompdf'))
            ->setOption('isRemoteEnabled', false)
            ->setOption('isFontSubsettingEnabled', false)
            ->setPaper('a4', 'portrait')
            ->addInfo(['Title' => $titleInfo])
            ->output();
    }

    /**
     * mPDF render — the default, and the only engine that needs no system binary.
     *
     * Two things are done here rather than in the template because mPDF cannot do them in
     * CSS: the page margins (it mis-parses @page) and the double page rule (it loops on a
     * position:fixed block). Stroking the rule per page also puts it in the margin band,
     * OUTSIDE the text area — which is what finally gives an even gap between rule and
     * content on every page, including continuation pages. Chrome cannot do that at all:
     * it clips a fixed box to the page content area.
     */
    private function fcRegistrationPdfRenderMpdf(string $html, string $titleInfo): string
    {
        $tempDir = storage_path('app/mpdf-temp');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        // RULE_MM is where the rule is stroked; the margins are 4mm inside it, and that
        // difference IS the visible gap. Move them together or the gap changes.
        $ruleMm = 13.0;
        $marginMm = 17.0;

        $config = [
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tempDir,
            // Picks a font per script for anything the default font cannot cover. mPDF does
            // the Devanagari shaping itself, which is why the Hindi labels come out right
            // without the 580 KB of base64 @font-face the other engines need.
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'margin_top' => $marginMm,
            'margin_bottom' => $marginMm,
            'margin_left' => $marginMm,
            'margin_right' => $marginMm,
        ];

        // Not registering resources/fonts/mpdf/NotoSansDevanagari-*.ttf here, though the
        // Chrome and Dompdf paths embed exactly that family: mPDF cannot parse its GPOS
        // table ("Lookup Type 5, Format 3 not supported") and throws mid-render. mPDF's own
        // bundled Devanagari font shapes the conjuncts and reph correctly, which is what
        // matters; the cost is that Hindi sets in a serif face beside sans-serif Latin.
        $mpdf = new \Mpdf\Mpdf($config);
        $mpdf->SetTitle($titleInfo);
        $mpdf->WriteHTML($html);

        $pageCount = (int) $mpdf->page;
        $w = $mpdf->w;
        $h = $mpdf->h;
        for ($i = 1; $i <= $pageCount; $i++) {
            // Draw colour is per page state in mPDF, so it has to be set inside the loop.
            $mpdf->page = $i;
            $mpdf->SetDrawColor(10, 61, 107);
            $mpdf->SetLineWidth(0.55);
            $mpdf->Rect($ruleMm, $ruleMm, $w - 2 * $ruleMm, $h - 2 * $ruleMm, 'D');
            $mpdf->SetLineWidth(0.2);
            $inner = $ruleMm + 0.9;
            $mpdf->Rect($inner, $inner, $w - 2 * $inner, $h - 2 * $inner, 'D');
        }

        return (string) $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    private function fcStudentPdfViewData(string $username, ?int $stepLimit = null, ?FcForm $form = null): ?array
    {
        $s1Col = fc_user_col('student_master_firsts');
        $step1 = StudentMasterFirst::where($s1Col, $username)->first();
        if (! $step1) {
            return null;
        }

        // Passing the already-resolved form avoids re-resolving it per student
        // (2 extra queries each) — significant when exporting 1000+ profiles.
        $sections = $this->fcStudentPdfSanitizeSections(
            app(RegistrationService::class)->buildPdfSectionsFromFormDefinition((int) $username, $form, $stepLimit),
            $stepLimit !== null
        );

        return [
            'sections'     => $sections,
            'userId'       => $this->fcPdfSanitizeText($username),
            'pdfFullName'  => $this->fcPdfSanitizeText($this->fcPdfDisplayName($step1)),
            'printedAt'    => $this->fcPdfSanitizeText(now()->format('d/m/Y H:i')),
            'photoDataUri' => $this->fcRegistrationPhotoDataUri($step1->photo_path),
            'signatureDataUri' => $this->fcRegistrationPhotoDataUri(
                $this->fcRegistrationSignaturePath($step1, $username),
                220,
                110
            ),
            'courseHeader' => $this->fcPdfCourseHeader(),
            'lbsnaaLogoDataUri' => $this->fcReportLbsnaaLogoDataUri(),
            'isDescriptiveRoll' => $stepLimit !== null,
        ];
    }

    /**
     * fcReportCourseHeader() run through the same PDF text sanitisation every other
     * string in the document gets (smart quotes / dashes are common in a course title).
     *
     * @return array<string,string>
     */
    private function fcPdfCourseHeader(): array
    {
        $header = array_map(
            fn ($v) => $this->fcPdfSanitizeText((string) $v),
            $this->fcReportCourseHeader()
        );

        if ($header['course_title'] !== '') {
            $header['course_title'] = $this->fcReportSupHtml($header['course_title']);
        }

        return $header;
    }

    private function fcRegistrationChromeFontFaceCss(): string
    {
        $dir = resource_path('fonts/mpdf');
        $regular = $dir . '/NotoSansDevanagari-Regular.ttf';
        if (! is_file($regular) || ! is_readable($regular)) {
            return '';
        }
        $css = "@font-face{font-family:'FcRegPdf';font-style:normal;font-weight:400;src:url(file://"
            . str_replace('\\', '/', $regular) . ") format('truetype');}";
        $bold = $dir . '/NotoSansDevanagari-Bold.ttf';
        if (is_file($bold) && is_readable($bold)) {
            $css .= "@font-face{font-family:'FcRegPdf';font-style:normal;font-weight:700;src:url(file://"
                . str_replace('\\', '/', $bold) . ") format('truetype');}";
        }

        return $css;
    }

    /** Target size of one part of the documents archive (see documentsExportParts()). */
    private const DOCS_PART_BYTES = 200 * 1048576;

    /**
     * The plan for "Export Docs": the course's trainees split into parts of about
     * DOCS_PART_BYTES of documents each, as JSON for the page's progress panel.
     *
     * The whole course as ONE archive timed out on production (504 from Azure Front Door):
     * the old export compressed every file into a temp ZIP before sending a single byte, which
     * took longer than the gateway waits for a response. Each part is now streamed as it is
     * produced (documentsExportZip() with after/upto), so bytes start at once and no single
     * download is long. Ranges are on sm.user_id, open-ended at both outer edges.
     */
    public function documentsExportParts(Request $request)
    {
        $plan = $this->fcDocsExportPlan($request);
        if (isset($plan['error'])) {
            return response()->json(['message' => $plan['error']], 422);
        }

        $parts = [];
        $cur = ['students' => 0, 'files' => 0, 'bytes' => 0];
        $lastKey = null;
        $totalFiles = 0;
        $usedFolders = [];
        $this->fcDocsWalk($plan, null, null, $usedFolders, $totalFiles,
            function (object $student, array $files) use (&$parts, &$cur, &$lastKey) {
                if ($files === []) {
                    return;
                }
                $cur['students']++;
                $cur['files'] += count($files);
                $cur['bytes'] += array_sum(array_column($files, 'size'));
                $lastKey = (string) $student->user_id;
                if ($cur['bytes'] >= self::DOCS_PART_BYTES) {
                    $parts[] = $cur + ['upto' => $lastKey];
                    $cur = ['students' => 0, 'files' => 0, 'bytes' => 0];
                }
            });
        if ($cur['files'] > 0) {
            $parts[] = $cur + ['upto' => $lastKey];
        }

        if ($parts === []) {
            return response()->json(['message' => 'No uploaded documents found. Nothing to export.'], 422);
        }

        $total = count($parts);
        $out = [];
        foreach ($parts as $i => $part) {
            $out[] = [
                'part' => $i + 1,
                'students' => $part['students'],
                'files' => $part['files'],
                'bytes' => $part['bytes'],
                'after' => $i === 0 ? null : $parts[$i - 1]['upto'],
                'upto' => $i === $total - 1 ? null : $part['upto'],
            ];
        }

        return response()->json([
            'students' => array_sum(array_column($out, 'students')),
            'files' => array_sum(array_column($out, 'files')),
            'bytes' => array_sum(array_column($out, 'bytes')),
            'parts' => $out,
        ]);
    }

    /**
     * Every uploaded joining document of the course, one folder per trainee — the whole course,
     * or one part of it when `after` / `upto` are given (see documentsExportParts()).
     *
     * Same trainees, same folder names (<username>_<rank>_<exam year>, with the collision
     * ledger replayed over the earlier parts), same file names, same skip of files missing on
     * disk and same messages as before. What changed is HOW it is sent: streamed with an exact
     * Content-Length instead of built in a temp file first, and STORED instead of deflated —
     * PDFs and images are already compressed, and a known size per entry is what lets the
     * length be computed before streaming. Read-only.
     */
    public function documentsExportZip(Request $request)
    {
        @set_time_limit(0);

        $plan = $this->fcDocsExportPlan($request);
        if (isset($plan['error'])) {
            return $this->fcDocsRefusal($request, $plan['error']);
        }

        $after = $request->filled('after') ? (string) $request->query('after') : null;
        $upto  = $request->filled('upto') ? (string) $request->query('upto') : null;

        // Replay the folder-name ledger over every trainee BEFORE this part, so the names come
        // out exactly as in a single whole-course archive. Stats files only; reads none.
        $usedFolders = [];
        $totalFiles  = 0;
        if ($after !== null) {
            $this->fcDocsWalk($plan, null, $after, $usedFolders, $totalFiles, fn () => null);
        }

        $entries = [];
        $this->fcDocsWalk($plan, $after, $upto, $usedFolders, $totalFiles,
            function (object $student, array $files) use (&$entries) {
                foreach ($files as $file) {
                    $entries[] = $file;
                }
            });

        if ($entries === []) {
            return $this->fcDocsRefusal($request, 'No uploaded documents found. Nothing to export.');
        }

        $partNo = max(0, (int) $request->query('part', 0));
        $partOf = max(0, (int) $request->query('parts', 0));
        $filename = $this->safeZipName($plan['form']->form_name)
            . '_docs' . (($partNo > 0 && $partOf > 1) ? '_Part' . $partNo . 'of' . $partOf : '')
            . '_' . now()->format('Ymd_His') . '.zip';

        // Pass 1 — exact archive size, without opening a file.
        $zip = $this->fcDocsZip(\ZipStream\OperationMode::SIMULATE_STRICT);
        foreach ($entries as $entry) {
            $this->fcDocsZipAdd($zip, $entry);
        }
        $length = $zip->finish();

        // Pass 2 — the archive itself, written to the client one file at a time.
        return response()->streamDownload(function () use ($entries) {
            $zip = $this->fcDocsZip(\ZipStream\OperationMode::NORMAL);
            foreach ($entries as $entry) {
                $this->fcDocsZipAdd($zip, $entry);
            }
            $zip->finish();
        }, $filename, [
            'Content-Type'      => 'application/zip',
            'Content-Length'    => (string) $length,
            'X-Accel-Buffering' => 'no',
            'X-Docs-Count'      => (string) count($entries),
        ]);
    }

    /** @return array{form: FcForm, docFields: \Illuminate\Support\Collection, query: \Illuminate\Database\Query\Builder}|array{error: string} */
    private function fcDocsExportPlan(Request $request): array
    {
        $scopedForm = $request->filled('form_id')
            ? FcForm::with('activeSteps.activeFields')->find($request->form_id)
            : null;

        if (! $scopedForm) {
            return ['error' => 'Please select a form to export.'];
        }

        $docsStep = $scopedForm->activeSteps->first(fn ($s) => $s->isDocumentsStep());
        if (! $docsStep) {
            return ['error' => 'No document step configured for this form.'];
        }

        $docFields = $docsStep->activeFields
            ->filter(fn ($f) => $f->field_type === 'file')
            ->values();

        if ($docFields->isEmpty()) {
            return ['error' => 'No document fields found.'];
        }

        // Resolve login username + registration rank/exam year the same way the report does,
        // so the per-student folder is named username_rank_year (not the raw numeric user_id).
        $hasFrm = fc_schema_has_table('fc_registration_master');

        $studentsQuery = DB::table('student_masters as sm');
        fc_report_apply_tracker_user_resolution($studentsQuery, 'student_masters', 'sm');
        // fc_report_login_username_sql() checks s1.mobile_no / s1.email against the roster,
        // so s1 must be joined — without it this query failed with "Unknown column s1.mobile_no".
        fc_report_join_student_master_firsts($studentsQuery, 'student_masters', 'sm');

        $studentsQuery->where('sm.form_id', $scopedForm->id)
            ->select('sm.user_id')
            ->addSelect(DB::raw(fc_report_login_username_sql('student_masters', 'sm') . ' as login_username'));

        if ($hasFrm) {
            $studentsQuery->addSelect([
                DB::raw("NULLIF(TRIM(frm.`rank`),'') as reg_rank"),
                DB::raw("NULLIF(TRIM(frm.exam_year),'') as exam_year"),
            ]);
        }

        return ['form' => $scopedForm, 'docFields' => $docFields, 'query' => $studentsQuery];
    }

    /**
     * Walk the course's trainees in sm.user_id order (optionally only those in (after, upto]),
     * naming folders and resolving files exactly as the original single-archive export did,
     * and hand each trainee's usable files to $onStudent.
     *
     * $usedFolders / $totalFiles are passed by reference so a part can continue the ledger of
     * the parts before it.
     *
     * @param  callable(object, list<array{name:string,path:string,size:int,mtime:int}>): void  $onStudent
     */
    private function fcDocsWalk(array $plan, ?string $after, ?string $upto, array &$usedFolders, int &$totalFiles, callable $onStudent): void
    {
        $query = clone $plan['query'];
        if ($after !== null) {
            $query->where('sm.user_id', '>', $after);
        }
        if ($upto !== null) {
            $query->where('sm.user_id', '<=', $upto);
        }
        $docFields = $plan['docFields'];

        // Stream the roster in batches so a large course doesn't load every student and
        // every upload row into memory at once. The collision ledger outlives the chunk
        // closure: two trainees whose folder name collides can land in different chunks.
        $query->orderBy('sm.user_id')->chunk(500, function ($students) use ($docFields, &$totalFiles, &$usedFolders, $onStudent) {
            // One combined row per trainee — a user can have duplicate rows, and the last one
            // lacked the fill-in-form PDFs (see FcJoiningUploads).
            $uploadRows = \App\Support\FC\FcJoiningUploads::mergedByUser($students->pluck('user_id')->all());

            foreach ($students as $student) {
                $upload = $uploadRows->get($student->user_id);
                if (! $upload) {
                    continue;
                }

                // <username>_<rank>_<exam year>, shared with every other FC archive.
                $folder = fc_archive_entry_stem(
                    $student->login_username ?? null,
                    $student->reg_rank ?? null,
                    $student->exam_year ?? null,
                    'student_' . ($student->user_id ?? $totalFiles),
                    $usedFolders
                );

                $files = [];
                foreach ($docFields as $field) {
                    $col      = $field->target_column ?: $field->field_name;
                    $filePath = $upload->{$col} ?? null;

                    if (empty($filePath)) {
                        continue;
                    }

                    $fullPath = storage_path('app/public/' . $filePath);
                    if (! is_file($fullPath)) {
                        continue;
                    }
                    // Unreadable counts as missing: it must be skipped before streaming starts,
                    // not discovered half-way through the download.
                    $size = is_readable($fullPath) ? @filesize($fullPath) : false;
                    if ($size === false) {
                        continue;
                    }

                    $ext     = pathinfo($filePath, PATHINFO_EXTENSION);
                    $docName = $this->safeZipName($field->label) . ($ext ? '.' . strtolower($ext) : '');
                    $files[] = [
                        'name'  => $folder . '/' . $docName,
                        'path'  => $fullPath,
                        'size'  => (int) $size,
                        'mtime' => (int) (@filemtime($fullPath) ?: time()),
                    ];
                    $totalFiles++;
                }

                $onStudent($student, $files);
            }
        });
    }

    /** JSON for the page's fetch() download; the original redirect-with-flash for a plain link. */
    private function fcDocsRefusal(Request $request, string $message)
    {
        return $request->ajax()
            ? response()->json(['message' => $message], 422)
            : back()->with('error', $message);
    }

    /** STORED, no Zip64, no data descriptors — the same archive settings as the photo export. */
    private function fcDocsZip(\ZipStream\OperationMode $mode): \ZipStream\ZipStream
    {
        return new \ZipStream\ZipStream(
            operationMode: $mode,
            defaultCompressionMethod: \ZipStream\CompressionMethod::STORE,
            enableZip64: false,
            defaultEnableZeroHeader: false,
            sendHttpHeaders: false,
            flushOutput: true,
        );
    }

    /** @param array{name:string,path:string,size:int,mtime:int} $entry */
    private function fcDocsZipAdd(\ZipStream\ZipStream $zip, array $entry): void
    {
        $zip->addFileFromPath(
            fileName: $entry['name'],
            path: $entry['path'],
            compressionMethod: \ZipStream\CompressionMethod::STORE,
            lastModificationDateTime: (new \DateTimeImmutable())->setTimestamp($entry['mtime']),
            exactSize: $entry['size'],
        );
    }

    private function safeZipName(string $name): string
    {
        return trim(preg_replace('/[^A-Za-z0-9_\-\.]+/', '_', $name), '_');
    }

    /**
     * Filename stem for a single-trainee PDF: the trainee's name rather than the numeric id,
     * because the id means nothing to whoever receives the file. Falls back to the id when
     * the name is empty or reduces to nothing once non-filename characters are stripped
     * (a name written only in Devanagari, for instance).
     *
     * Reads only the four name columns (G1) — student_master_firsts is the widest table in the
     * FC schema — and memoises per request, because the PDF build a few lines earlier has
     * already loaded the same row and every caller here asks right after it (G4).
     */
    private function fcPdfFileNameStem(string $username): string
    {
        static $stems = [];

        if (! array_key_exists($username, $stems)) {
            $step1 = StudentMasterFirst::where(fc_user_col('student_master_firsts'), $username)
                ->select(['full_name', 'first_name', 'middle_name', 'last_name'])
                ->first();

            $stem = $this->safeZipName($this->fcPdfDisplayName($step1));
            $stems[$username] = $stem !== '' ? $stem : $this->safeZipName($username);
        }

        return $stems[$username];
    }
}
