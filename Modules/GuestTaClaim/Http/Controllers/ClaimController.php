<?php

namespace Modules\GuestTaClaim\Http\Controllers;

use DomainException;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Models\FacultyMaster;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\GuestTaClaim\Contracts\TimetableProvider;
use Modules\GuestTaClaim\Enums\ClaimStatus;
use Modules\GuestTaClaim\Enums\Permission;
use Modules\GuestTaClaim\Http\Requests\PrepareClaimRequest;
use Modules\GuestTaClaim\Http\Requests\SearchTimetableRequest;
use Modules\GuestTaClaim\Http\Requests\SubmitClaimBillRequest;
use Modules\GuestTaClaim\Http\Requests\StoreClaimRequest;
use Modules\GuestTaClaim\Models\Claim;
use Modules\GuestTaClaim\Models\SessionConfirmation;
use Modules\GuestTaClaim\Services\ClaimWorkflowService;

class ClaimController extends Controller
{
    /** Most claims one TA Bill takes; also the claims-list page size when filtered to one course. */
    public const TA_BILL_MAX_CLAIMS = 100;

    public function __construct(
        protected TimetableProvider $timetable,
        protected ClaimWorkflowService $workflow,
    ) {}

    public function index(Request $request)
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) ? $tab : 'all';
        $course = $request->query('course');
        $course = is_string($course) && $course !== '' ? $course : null;
        $base = Claim::visibleTo(auth()->user());
        $courses = (clone $base)->select('course_id', 'course_name')->distinct()->orderBy('course_name')->get();
        $base->when($course, fn ($q) => $q->where('course_id', $course));

        $counts = (clone $base)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        // One course fits on one page (up to the TA Bill limit), so all its claims can be selected together.
        $claims = (clone $base)
            ->when($tab !== 'all' && ClaimStatus::tryFrom($tab), fn ($q) => $q->where('status', $tab))
            ->latest('id')->paginate($course ? self::TA_BILL_MAX_CLAIMS : 25)->withQueryString();

        return view('guesttaclaim::claims.index', compact('claims', 'counts', 'tab', 'courses', 'course'));
    }

    public function generateTaBill(Request $request)
    {
        $data = $request->validate([
            'claim_ids' => ['required', 'array', 'min:1', 'max:'.self::TA_BILL_MAX_CLAIMS],
            'claim_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        // visibleTo() in the same query: a claim the user may not view is simply missing.
        $claimsById = Claim::visibleTo(auth()->user())
            ->whereIn('id', $data['claim_ids'])
            ->with(['sessions' => fn ($query) => $query->where('status', 'taken')])
            ->get()
            ->keyBy('id');
        if ($claimsById->count() !== count($data['claim_ids'])) {
            throw ValidationException::withMessages([
                'claim_ids' => 'One or more selected claims could not be found.',
            ]);
        }

        $claims = collect($data['claim_ids'])->map(fn ($claimId) => $claimsById->get($claimId));

        if ($claims->contains(fn (Claim $claim) => ! $claim->status->canGoOnTaBill())) {
            throw ValidationException::withMessages([
                'claim_ids' => 'Draft and returned claims cannot go on a TA Bill.',
            ]);
        }

        if ($claims->pluck('course_id')->unique()->count() !== 1) {
            throw ValidationException::withMessages([
                'claim_ids' => 'Select claims from the same course to generate a TA Bill.',
            ]);
        }

        $courseName = $claims->first()->course_name;

        return Pdf::loadView('guesttaclaim::claims.bulk-ta-bill', compact('claims', 'courseName'))
            ->setPaper('a4', 'portrait')
            ->download('guest-ta-bill-'.now()->format('Ymd-His').'.pdf');
    }

    /** Step 1: course + dates, faculty-wise guest sessions. */
    public function create(SearchTimetableRequest $request)
    {
        $courses = $this->timetable->courses(true);
        $search = null;

        if ($request->filled('course_id')) {
            abort_unless($courses->contains(fn ($course) => (string) $course['id'] === (string) $request->course_id), 404, 'Course not found.');
            $course = $this->timetable->course($request->course_id);
            abort_unless($course, 404, 'Course not found.');
            $from = Carbon::parse($request->from);
            $to = Carbon::parse($request->to);
            $sessions = $this->timetable->guestSessions($course['id'], $from, $to);
            $faculty = $this->timetable->facultyMany($sessions->pluck('faculty_id')->unique()->values()->all());

            $existing = Claim::where('course_id', (string) $course['id'])
                ->whereDate('period_from', $from)->whereDate('period_to', $to)
                ->get(['id', 'claim_no', 'faculty_id'])->keyBy('faculty_id');

            $groupedSessions = $sessions->groupBy('faculty_id');
            $fingerprints = $groupedSessions->map(fn ($rows, $fid) => $this->sessionFingerprint(
                (string) $course['id'],
                (string) $fid,
                $from,
                $to,
                $rows
            ));
            $confirmations = SessionConfirmation::where('user_id', $request->user()->getKey())
                ->whereIn('session_fingerprint', $fingerprints->values())
                ->get()
                ->keyBy('session_fingerprint');

            $groups = $groupedSessions->map(function ($rows, $fid) use ($faculty, $existing, $fingerprints, $confirmations) {
                $fingerprint = $fingerprints->get($fid);
                $confirmation = $confirmations->get($fingerprint);
                $confirmedSessions = $confirmation
                    ? collect($confirmation->sessions)->map(fn ($session) => $session + ['confirmed' => true])
                    : $rows->values()->map(fn ($session) => [
                        'source_session_id' => $session['id'],
                        'session_date' => $session['date'],
                        'start_time' => $session['start'],
                        'end_time' => $session['end'],
                        'topic' => $session['topic'],
                        'venue' => $session['venue'],
                        'status' => '',
                        'confirmed' => false,
                    ]);

                return [
                    'faculty' => $faculty[$fid] ?? ['id' => $fid, 'name' => 'Faculty '.$fid, 'designation' => '', 'organisation' => '', 'category' => '', 'city' => ''],
                    'sessions' => $confirmedSessions,
                    'sessions_confirmed' => $confirmation !== null,
                    'existing' => $existing[(string) $fid] ?? null,
                ];
            })->values();

            $search = compact('course', 'from', 'to', 'groups') + ['count' => $sessions->count()];
        }
        return view('guesttaclaim::claims.create', compact('courses', 'search'));
    }

    public function manual()
    {
        abort_unless($this->can(Permission::CreateClaim), 403);

        $courses = $this->timetable->courses(true);
        $category = array_key_first(config('guest-ta-claim.honorarium_rates'));
        $course = ['id' => 'manual-new', 'name' => '', 'coordinator_user_id' => null];
        $faculty = [
            'id' => 'manual-new', 'name' => '', 'designation' => '', 'organisation' => '',
            'city' => '', 'official_address' => '',
        ];
        $prepare = ['period_from' => '', 'period_to' => ''];
        $values = [
            'faculty_category' => $category,
            'faculty_category_other' => '',
            'honorarium_rate' => config("guest-ta-claim.honorarium_rates.$category"),
            'faculty_official_address' => '',
            'basic_pay' => '',
            'bank_name' => '',
            'account_no' => '',
            'ifsc_code' => '',
            'pan_no' => '',
            'travelling_allowances' => [],
            'da_journey_days' => 0,
            'da_stay_days' => 0,
            'da_rate' => '',
            'da_percentage' => '',
            'da_rate_basis' => '',
            'admissible_journey_numbers' => '',
            'higher_class_journey_numbers' => '',
            'higher_class_reimbursement_basis' => '',
            'remarks' => '',
        ];

        return view('guesttaclaim::claims.form', [
            'claim' => null,
            'course' => $course,
            'faculty' => $faculty,
            'prepare' => $prepare,
            'values' => $values,
            'sessions' => [[
                'source_session_id' => '',
                'session_date' => '',
                'start_time' => '',
                'end_time' => '',
                'topic' => '',
                'venue' => '',
                'status' => 'taken',
            ]],
            'sessionsConfirmed' => false,
            'manual' => true,
            'courses' => $courses,
            'manualSpeakerKey' => (string) Str::uuid(),
        ]);
    }

    public function lookupManualSpeaker(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['required', 'regex:/^[6-9][0-9]{9}$/'],
        ]);
        $speaker = Claim::query()
            ->where('faculty_phone', $validated['phone'])
            ->where('faculty_id', 'like', 'manual-speaker-%')
            ->latest('id')
            ->first([
                'faculty_name', 'faculty_designation', 'faculty_organisation', 'faculty_city',
                'faculty_email', 'faculty_official_address', 'faculty_category', 'basic_pay',
                'faculty_category_other', 'honorarium_rate', 'bank_name', 'account_no', 'ifsc_code', 'pan_no',
            ]);

        if (! $speaker) {
            return response()->json(['found' => false]);
        }

        return response()->json([
            'found' => true,
            'speaker' => [
                'name' => $speaker->faculty_name,
                'designation' => $speaker->faculty_designation,
                'organisation' => $speaker->faculty_organisation,
                'city' => $speaker->faculty_city,
                'email' => $speaker->faculty_email,
                'official_address' => $speaker->faculty_official_address,
                'category' => $speaker->faculty_category,
                'category_other' => $speaker->faculty_category_other,
                'basic_pay' => $speaker->basic_pay,
                'honorarium_rate' => $speaker->honorarium_rate,
                'bank_name' => $speaker->bank_name,
                'account_no' => $speaker->account_no,
                'ifsc_code' => $speaker->ifsc_code,
                'pan_no' => $speaker->pan_no,
            ],
        ]);
    }

    /** Step 2: carry the chosen faculty's (possibly edited) sessions into the claim form. */
    public function prepare(PrepareClaimRequest $request)
    {
        $from = Carbon::parse($request->from);
        $to = Carbon::parse($request->to);
        $source = $this->timetable->guestSessions($request->course_id, $from, $to)
            ->where('faculty_id', $request->faculty_id)->keyBy('id');

        $sessions = $this->can(Permission::EditSessions)
            ? $this->normaliseSessions($request->input('sessions'), $source)
            : $this->sessionsFromSource($source);

        SessionConfirmation::updateOrCreate([
            'user_id' => $request->user()->getKey(),
            'session_fingerprint' => $this->sessionFingerprint(
                $request->course_id,
                $request->faculty_id,
                $from,
                $to,
                $source
            ),
        ], [
            'course_id' => $request->course_id,
            'faculty_id' => $request->faculty_id,
            'period_from' => $from->format('Y-m-d'),
            'period_to' => $to->format('Y-m-d'),
            'sessions' => $sessions,
            'confirmed_at' => now(),
        ]);

        session()->put('gtc.prepare', [
            'course_id' => $request->course_id,
            'faculty_id' => $request->faculty_id,
            'period_from' => $from->format('Y-m-d'),
            'period_to' => $to->format('Y-m-d'),
            'sessions' => $sessions,
            'sessions_confirmed' => true,
        ]);

        return redirect()->route('guest-ta-claim.claims.form');
    }

    public function form()
    {
        $p = session('gtc.prepare');
        if (! $p) {
            return redirect()->route('guest-ta-claim.claims.create')->with('gtc_error', 'Find the timetable and choose a faculty first.');
        }

        $course = $this->timetable->course($p['course_id']);
        $faculty = $this->timetable->faculty($p['faculty_id']);
        abort_unless($course && $faculty, 404);

        $category = array_key_exists($faculty['category'] ?? '', config('guest-ta-claim.honorarium_rates'))
            ? $faculty['category'] : array_key_first(config('guest-ta-claim.honorarium_rates'));

        $values = [
            'faculty_category' => $category,
            'faculty_category_other' => '',
            'honorarium_rate' => config("guest-ta-claim.honorarium_rates.$category"),
            'faculty_official_address' => $faculty['official_address'] ?? collect([$faculty['organisation'] ?? null, $faculty['city'] ?? null])->filter()->join(', '),
            'basic_pay' => '',
            'travelling_allowances' => [],
            'da_journey_days' => 0,
            'da_stay_days' => 0,
            'da_rate' => '',
            'da_percentage' => '',
            'da_rate_basis' => '',
            'admissible_journey_numbers' => '',
            'higher_class_journey_numbers' => '',
            'higher_class_reimbursement_basis' => '',
            'remarks' => '',
            'bank_name' => $faculty['bank_name'] ?? '',
            'account_no' => $faculty['account_no'] ?? '',
            'ifsc_code' => $faculty['ifsc_code'] ?? '',
            'pan_no' => $faculty['pan_no'] ?? '',
        ];

        return view('guesttaclaim::claims.form', [
            'claim' => null, 'course' => $course, 'faculty' => $faculty, 'prepare' => $p,
            'values' => $values, 'sessions' => $p['sessions'], 'sessionsConfirmed' => $p['sessions_confirmed'] ?? false,
            'manual' => false,
        ]);
    }

    public function store(StoreClaimRequest $request)
    {
        $manual = $request->boolean('manual_claim');
        if ($manual) {
            abort_unless($this->can(Permission::CreateClaim), 403);
            $course = $this->timetable->courses(true)->first(
                fn ($course) => (string) $course['id'] === (string) $request->manual_course_id
            );
            if (! $course) {
                throw ValidationException::withMessages(['manual_course_id' => 'Select an active course.']);
            }
            $hasMatchingSpeaker = Claim::query()
                ->where('faculty_phone', $request->manual_faculty_phone)
                ->where('faculty_id', 'like', 'manual-speaker-%')
                ->exists();
            if ($hasMatchingSpeaker && ! in_array($request->manual_speaker_mode, ['existing', 'new_entry'], true)) {
                throw ValidationException::withMessages(['manual_faculty_phone' => 'Choose whether to use the saved speaker details or add a new record.']);
            }
            if (! $hasMatchingSpeaker && $request->manual_speaker_mode === 'existing') {
                throw ValidationException::withMessages(['manual_faculty_phone' => 'No saved speaker details were found for this phone number.']);
            }
            $speakerKey = $request->manual_speaker_mode === 'new_entry'
                ? $request->manual_speaker_key
                : substr(hash('sha256', $request->manual_faculty_phone), 0, 48);
            $p = [
                'course_id' => (string) $course['id'],
                'faculty_id' => 'manual-speaker-'.$speakerKey,
                'period_from' => $request->period_from,
                'period_to' => $request->period_to,
                'sessions_confirmed' => true,
            ];
        } else {
            $p = session('gtc.prepare');
            abort_unless($p && $p['course_id'] === $request->course_id && $p['faculty_id'] === $request->faculty_id, 419, 'The claim form expired. Start again from New claim.');
        }

        $forward = $request->action === 'forward' && $this->can(Permission::Forward);
        $sessions = ($manual || $this->can(Permission::EditSessions))
            ? $this->normaliseSessions($request->input('sessions'), collect())
            : $p['sessions'];

        try {
            $claim = $this->workflow->save(null, array_merge($request->validated(), [
                'course_id' => $p['course_id'],
                'faculty_id' => $p['faculty_id'],
                'manual_course_id' => $manual ? $p['course_id'] : null,
                'period_from' => $p['period_from'], 'period_to' => $p['period_to'],
                'manual_claim' => $manual,
            ]), $sessions, $request->file('attachments', []), $request->user(), $forward);
        } catch (DomainException $e) {
            return back()->withInput()->with('gtc_error', $e->getMessage());
        }

        if (! $manual) {
            session()->forget('gtc.prepare');
        }

        return redirect()->route('guest-ta-claim.claims.show', $claim)
            ->with('gtc_success', $forward ? "{$claim->claim_no} forwarded to the course coordinator." : "{$claim->claim_no} saved as draft.");
    }

    public function show(Claim $claim)
    {
        $this->authorizeView($claim);
        $claim->load('sessions', 'histories', 'attachments', 'travellingAllowances');

        return view('guesttaclaim::claims.show', [
            'claim' => $claim,
            'bankDetails' => $this->bankDetailsFor($claim),
            'canApprove' => $claim->status === ClaimStatus::PendingCc && $this->workflow->canApprove($claim, auth()->user()),
        ]);
    }

    protected function bankDetailsFor(Claim $claim): array
    {
        return $claim->only(['bank_name', 'account_no', 'ifsc_code', 'pan_no']);
    }

    public function bill(Claim $claim)
    {
        $this->authorizeView($claim);
        $claim->load('travellingAllowances');

        return view('guesttaclaim::claims.bill', [
            'claim' => $claim,
            'bankDetails' => $this->bankDetailsFor($claim),
        ]);
    }

    public function submitBill(SubmitClaimBillRequest $request, Claim $claim)
    {
        $this->authorizeView($claim);
        abort_unless($this->can(Permission::Forward), 403, 'You do not have permission to submit claims directly to Accounts.');

        try {
            $this->workflow->submitBillToAccounts($claim, $request->file('bill_pdf'), $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('gtc_error', $e->getMessage());
        }

        return redirect()->route('guest-ta-claim.claims.show', $claim)
            ->with('gtc_success', "{$claim->claim_no} submitted directly to Accounts with the signed bill.");
    }

    public function edit(Request $request, Claim $claim)
    {
        $this->authorizeView($claim);
        abort_unless($claim->status->isEditable(), 403, 'This claim can no longer be edited.');
        $claim->load('sessions', 'attachments', 'travellingAllowances');
        $manual = str_starts_with($claim->faculty_id, 'manual-');
        $courses = $manual ? $this->timetable->courses(true) : collect();
        if ($manual && ! $courses->contains(fn ($course) => (string) $course['id'] === (string) $claim->course_id)) {
            $courses->prepend(['id' => $claim->course_id, 'name' => $claim->course_name]);
        }

        $values = $claim->only([
            'faculty_category', 'honorarium_rate', 'faculty_official_address', 'basic_pay',
            'faculty_category_other',
            'da_journey_days', 'da_stay_days', 'da_rate', 'da_percentage', 'da_rate_basis',
            'admissible_journey_numbers', 'higher_class_journey_numbers', 'higher_class_reimbursement_basis', 'remarks',
        ]);
        if ($manual) {
            $values = array_merge($values, [
                'manual_course_id' => $claim->course_id,
                'period_from' => $claim->period_from->format('Y-m-d'),
                'period_to' => $claim->period_to->format('Y-m-d'),
                'manual_faculty_name' => $claim->faculty_name,
                'manual_faculty_designation' => $claim->faculty_designation,
                'manual_faculty_organisation' => $claim->faculty_organisation,
                'manual_faculty_city' => $claim->faculty_city,
                'manual_faculty_email' => $claim->faculty_email,
                'manual_faculty_phone' => $claim->faculty_phone,
            ]);
        }
        $values = array_merge($values, $this->bankDetailsFor($claim));
        $returnFilters = $this->claimReturnFilters($request->query());

        return view('guesttaclaim::claims.form', [
            'claim' => $claim,
            'course' => ['id' => $claim->course_id, 'name' => $claim->course_name, 'coordinator_user_id' => $claim->coordinator_user_id],
            'faculty' => [
                'id' => $claim->faculty_id, 'name' => $claim->faculty_name, 'designation' => $claim->faculty_designation,
                'organisation' => $claim->faculty_organisation, 'city' => $claim->faculty_city ?? $claim->travel_from,
                'official_address' => $claim->faculty_official_address,
            ],
            'prepare' => ['period_from' => $claim->period_from->format('Y-m-d'), 'period_to' => $claim->period_to->format('Y-m-d')],
            'values' => $values,
            'sessions' => $claim->sessions->map->toFormArray()->all(),
            'travelAllowances' => $claim->travellingAllowances->map->toFormArray()->all(),
            'sessionsConfirmed' => true,
            'returnFilters' => $returnFilters ?? [],
            'returnTo' => $returnFilters
                ? route('guest-ta-claim.claims.create', $returnFilters)
                : route('guest-ta-claim.claims.show', $claim),
            'manual' => $manual,
            'courses' => $courses,
            'manualSpeakerKey' => str_starts_with($claim->faculty_id, 'manual-speaker-')
                ? substr($claim->faculty_id, strlen('manual-speaker-'))
                : '',
        ]);
    }

    public function update(StoreClaimRequest $request, Claim $claim)
    {
        $this->authorizeView($claim);
        $forward = $request->action === 'forward' && $this->can(Permission::Forward);
        $manual = $request->boolean('manual_claim');
        if ($manual !== str_starts_with($claim->faculty_id, 'manual-')) {
            throw ValidationException::withMessages(['manual_claim' => 'The claim type cannot be changed while editing.']);
        }
        $data = $request->validated();
        if ($manual) {
            $course = $this->timetable->courses(true)->first(
                fn ($course) => (string) $course['id'] === (string) $request->manual_course_id
            );
            if (! $course && (string) $request->manual_course_id === (string) $claim->course_id) {
                $course = [
                    'id' => $claim->course_id,
                    'name' => $claim->course_name,
                    'coordinator_user_id' => $claim->coordinator_user_id,
                ];
            }
            if (! $course) {
                throw ValidationException::withMessages(['manual_course_id' => 'Select an active course.']);
            }

            $data = array_merge($data, [
                'course_id' => (string) $course['id'],
                'course_name' => $course['name'],
                'coordinator_user_id' => $course['coordinator_user_id'] ?? null,
            ]);
        }
        $sessions = ($manual || $this->can(Permission::EditSessions))
            ? $this->normaliseSessions($request->input('sessions'), collect())
            : $claim->sessions->map->toFormArray()->all();

        try {
            $this->workflow->save($claim, $data, $sessions, $request->file('attachments', []), $request->user(), $forward);
        } catch (DomainException $e) {
            return back()->withInput()->with('gtc_error', $e->getMessage());
        }

        $success = $forward ? "{$claim->claim_no} forwarded to the course coordinator." : "{$claim->claim_no} saved.";
        $returnFilters = $this->claimReturnFilters($request->all());
        if ($returnFilters) {
            return redirect()->route('guest-ta-claim.claims.create', $returnFilters)->with('gtc_success', $success);
        }

        return redirect()->route('guest-ta-claim.claims.show', $claim)->with('gtc_success', $success);
    }

    protected function claimReturnFilters(array $input): ?array
    {
        $filters = [
            'course_id' => $input['return_course_id'] ?? null,
            'from' => $input['return_from'] ?? null,
            'to' => $input['return_to'] ?? null,
        ];
        $validator = Validator::make($filters, [
            'course_id' => ['required', 'string', 'max:64'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return $validator->fails() ? null : $validator->validated();
    }

    public function forward(Claim $claim)
    {
        $this->authorizeView($claim);
        try {
            $this->workflow->forward($claim, auth()->user());
        } catch (DomainException $e) {
            return back()->with('gtc_error', $e->getMessage());
        }

        return back()->with('gtc_success', "{$claim->claim_no} forwarded to the course coordinator.");
    }

    public function revert(Claim $claim)
    {
        $this->authorizeView($claim);
        try {
            $this->workflow->revert($claim, auth()->user());
        } catch (DomainException $e) {
            return back()->with('gtc_error', $e->getMessage());
        }

        return redirect()->route('guest-ta-claim.claims.show', $claim)
            ->with('gtc_success', "{$claim->claim_no} reverted to draft for editing.");
    }

    public function destroy(Claim $claim)
    {
        $this->authorizeView($claim);
        try {
            $this->workflow->delete($claim, auth()->user());
        } catch (DomainException $e) {
            return back()->with('gtc_error', $e->getMessage());
        }

        return redirect()->route('guest-ta-claim.claims.index')->with('gtc_success', "Draft {$claim->claim_no} deleted.");
    }

    protected function normaliseSessions(array $rows, $source): array
    {
        return collect($rows)->map(function ($s) use ($source) {
            $orig = isset($s['source_session_id']) ? $source->get($s['source_session_id']) : null;
            $row = [
                'source_session_id' => $s['source_session_id'] ?? null,
                'session_date' => Carbon::parse($s['session_date'])->format('Y-m-d'),
                'start_time' => $s['start_time'],
                'end_time' => $s['end_time'],
                'topic' => trim($s['topic']),
                'venue' => isset($s['venue']) ? trim($s['venue']) : null,
                'status' => $s['status'],
            ];
            $row['is_edited'] = $orig ? ($orig['date'] !== $row['session_date'] || $orig['start'] !== $row['start_time']
                || $orig['end'] !== $row['end_time'] || $orig['topic'] !== $row['topic'] || $row['status'] !== 'taken') : (bool) ($s['is_edited'] ?? false);

            return $row;
        })->values()->all();
    }

    protected function sessionFingerprint(string $courseId, string $facultyId, Carbon $from, Carbon $to, $sessions): string
    {
        $schedule = collect($sessions)->map(fn ($session) => [
            'id' => (string) ($session['id'] ?? $session['source_session_id'] ?? ''),
            'date' => Carbon::parse($session['date'] ?? $session['session_date'])->format('Y-m-d'),
            'start' => substr((string) ($session['start'] ?? $session['start_time']), 0, 5),
            'end' => substr((string) ($session['end'] ?? $session['end_time']), 0, 5),
            'topic' => (string) ($session['topic'] ?? ''),
            'venue' => (string) ($session['venue'] ?? ''),
        ])->sortBy(fn ($session) => $session['date'].' '.$session['start'].' '.$session['id'])->values()->all();

        return hash('sha256', json_encode([
            'course_id' => $courseId,
            'faculty_id' => $facultyId,
            'period_from' => $from->format('Y-m-d'),
            'period_to' => $to->format('Y-m-d'),
            'sessions' => $schedule,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    protected function sessionsFromSource($source): array
    {
        return $source->map(fn ($s) => [
            'source_session_id' => $s['id'], 'session_date' => $s['date'], 'start_time' => $s['start'], 'end_time' => $s['end'],
            'topic' => $s['topic'], 'venue' => $s['venue'], 'status' => 'taken', 'is_edited' => false,
        ])->values()->all();
    }
}