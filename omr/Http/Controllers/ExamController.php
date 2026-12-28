<?php

namespace Omr\Http\Controllers;

use Illuminate\Routing\Controller;

use Omr\Models\Exam;
use Omr\Models\Master\ComponentMaster;
use Omr\Models\Master\CourseMaster;
use Omr\Models\Master\DriveComponentMap;
use Omr\Models\Master\MasterModel;
use Omr\Models\Master\SubjectMaster;
use Omr\Services\KeyParser;
use Omr\Services\SheetDesign;
use Omr\Services\Scorer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExamController extends Controller
{
    /** Answer key types on the exam form: scanned key sheet, typed, CSV, clicked on the OMR sheet. */
    private const KEY_SOURCES = ['scan', 'input', 'csv', 'system'];

    /** Set by saveKey() when the uploaded key sheet could not be read (its note is then an error). */
    private bool $keyFailed = false;

    /** Set by saveKey() when the key sheet was printed from another sheet design: ['from' => exam id | 'standard', 'name' => ?string]. */
    private ?array $keyOtherLayout = null;

    public const SERIES = ['default', 'A', 'B', 'C', 'D'];

    /** Exam list with search, course filter and key filter (all optional: no filter = every exam, as before). */
    public function index(Request $request)
    {
        $master = MasterModel::available();
        $query = Exam::withCount('sheets')->with('driveComponent');

        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
            $like = '%'.addcslashes($q, '%_\\').'%';
            $courseHits = $master
                ? CourseMaster::where('course_name', 'like', $like)->orWhere('couse_short_name', 'like', $like)->pluck('pk')
                : collect();
            $query->where(function ($w) use ($like, $courseHits) {
                $w->where('name', 'like', $like)
                    ->orWhere('course', 'like', $like)
                    ->orWhere('subject_name', 'like', $like)
                    ->orWhere('component_name', 'like', $like)
                    ->orWhere('examination_drive_id', 'like', $like);
                if ($courseHits->isNotEmpty()) {
                    $w->orWhereIn('course_master_pk', $courseHits);
                }
            });
        }
        if ($request->filled('course_master_pk')) {
            $query->where('course_master_pk', (int) $request->input('course_master_pk'));
        }
        // same test as the Key column: an exam with no key has answer_key null
        if ($request->input('key') === 'yes') {
            $query->whereNotNull('answer_key');
        } elseif ($request->input('key') === 'no') {
            $query->whereNull('answer_key');
        }

        $exams = $query->latest()->paginate(20)->withQueryString();

        // course filter: the courses that exams are linked to (ended courses included, so old exams can be found)
        $courses = $master
            ? CourseMaster::whereIn('pk', Exam::whereNotNull('course_master_pk')->distinct()->pluck('course_master_pk'))
                ->orderByDesc('start_year')->orderBy('course_name')->get()
            : collect();

        return view('omr::exams.index', compact('exams', 'courses'));
    }

    public function create()
    {
        return view('omr::exams.form', ['exam' => new Exam(['total_questions' => 150, 'marks_correct' => 1, 'marks_wrong' => 0])] + $this->masterData());
    }

    public function store(Request $request)
    {
        $exam = Exam::create($this->applyMaster(\Illuminate\Support\Arr::except($this->validated($request), ['key_file', 'key_scan', 'key_source'])));
        $note = $this->saveKey($request, $exam);

        if ($request->boolean('open_designer') && ! $note) {
            return redirect()->route('admin.coe.omr.exams.designer', $exam)
                ->with('ok', 'Exam created. Click the correct bubble for each question, then save the key.');
        }

        if ($this->keyFailed) {
            return redirect()->route('admin.coe.omr.exams.edit', $exam)->with('ok', 'Exam created.')->with('err', $note)->with('key_other_layout', $this->keyOtherLayout);
        }

        return redirect()->route($note ? 'admin.coe.omr.exams.edit' : 'admin.coe.omr.exams.show', $exam)
            ->with('ok', 'Exam created. '.($note ?: 'Next: upload the candidates’ scanned sheets.'));
    }

    public function edit(Exam $exam)
    {
        return view('omr::exams.form', compact('exam') + $this->masterData($exam->course_master_pk, $exam->drive_component_map_id));
    }

    /**
     * Lists from the LBSNAA master tables for the exam form (empty when the master database is unreachable).
     * Course list = active courses only (Course Master's Active tab: enabled, end date today or later), plus
     * the edited exam's own course. `extraCourses` = drives' courses that are not active: offered only once
     * their drive is picked, so the drive still fills its course in.
     */
    private function masterData(?int $keepCourse = null, ?int $keepMap = null): array
    {
        if (! MasterModel::available()) {
            return ['master' => false, 'courses' => collect(), 'subjects' => collect(), 'components' => collect(), 'maps' => collect(), 'drives' => [], 'extraCourses' => collect()];
        }

        $drives = \Omr\Models\Master\DriveCourseLink::all();
        $courses = CourseMaster::where(fn ($q) => $q->activeRunning()->when($keepCourse, fn ($q) => $q->orWhere('pk', $keepCourse)))
            ->orderByDesc('start_year')->orderBy('course_name')->get();
        $missing = collect($drives)->pluck('course')->filter()->unique()->diff($courses->pluck('pk'))->values()->all();

        return [
            'master' => true,
            'drives' => $drives,
            'courses' => $courses,
            'extraCourses' => $missing ? CourseMaster::whereIn('pk', $missing)->get() : collect(),
            'subjects' => SubjectMaster::active()->orderBy('subject_name')->get(),
            'components' => ComponentMaster::active()->orderBy('component_name')->get(),
            // only CC-approved drives are offered (the edited exam keeps its own link)
            'maps' => DriveComponentMap::with(['subject', 'component'])->orderByDesc('examination_drive_id')->orderBy('id')->get()
                ->filter(fn ($m) => ($drives[$m->examination_drive_id]['approved'] ?? false) || ($keepMap && (int) $m->id === $keepMap))
                ->values(),
        ];
    }

    /** Fills the master-data fields: names are stored with the exam so lists still read well if a master record changes. */
    private function applyMaster(array $data): array
    {
        if (! MasterModel::available()) {
            return $data;
        }
        if (! empty($data['drive_component_map_id']) && ($map = DriveComponentMap::find($data['drive_component_map_id']))) {
            $data['examination_drive_id'] = $map->examination_drive_id;
            // a linked exam always belongs to its drive's course (from examination_drives)
            $driveCourse = \Omr\Models\Master\DriveCourseLink::all()[$map->examination_drive_id]['course'] ?? null;
            if ($driveCourse) {
                $data['course_master_pk'] = $driveCourse;
            }
            $data['subject_master_pk'] = $data['subject_master_pk'] ?? $map->subject_master_pk;
            $data['component_master_pk'] = $data['component_master_pk'] ?? $map->component_master_pk;
            $data['exam_mode'] = $map->exam_mode;
            $data['exam_type'] = $map->exam_type;
            $data['max_marks'] = $data['max_marks'] ?? $map->max_marks;
            $data['passing_marks'] = $data['passing_marks'] ?? $map->passing_marks;
            $data['exam_date'] = $data['exam_date'] ?? $map->exam_date?->format('Y-m-d');
        } else {
            $data['examination_drive_id'] = null;
            $data['exam_mode'] = null;
            $data['exam_type'] = null;
        }
        $data['subject_name'] = ! empty($data['subject_master_pk']) ? SubjectMaster::find($data['subject_master_pk'])?->name() : null;
        $data['component_name'] = ! empty($data['component_master_pk']) ? ComponentMaster::find($data['component_master_pk'])?->name() : null;
        // the course text always follows the chosen course (it is printed on the sheet and shown in lists)
        if (! empty($data['course_master_pk']) && ($c = CourseMaster::find($data['course_master_pk']))) {
            $data['course'] = $c->shortName();
        }

        return $data;
    }

    public function update(Request $request, Exam $exam, Scorer $scorer)
    {
        $data = $this->applyMaster(\Illuminate\Support\Arr::except($this->validated($request), ['key_file', 'key_scan', 'key_source']));
        if ($exam->hasCustomSheet() && (int) ($exam->sheet_design['questions'] ?? 0) !== (int) $data['total_questions']) {
            $design = array_merge($exam->sheet_design, ['questions' => (int) $data['total_questions']]);
            $built = (new SheetDesign())->build($design);
            if ($built['questions'] < (int) $data['total_questions']) {
                return back()->withInput()->withErrors(['total_questions' => "Only {$built['capacity']} questions fit on this custom sheet. Turn some boxes off in the OMR sheet designer first."]);
            }
            $exam->rememberLayout($design);
            $exam->forceFill(['sheet_design' => $design, 'sheet_template' => $built['template']]);
        }
        $exam->update($data);
        $note = $this->saveKey($request, $exam);
        $n = $scorer->rescoreExam($exam->fresh());

        if ($this->keyFailed) {
            return redirect()->route('admin.coe.omr.exams.edit', $exam)->with('ok', "Exam saved. {$n} sheets rescored.")->with('err', $note)->with('key_other_layout', $this->keyOtherLayout);
        }

        return redirect()->route($note ? 'admin.coe.omr.exams.edit' : 'admin.coe.omr.exams.show', $exam)
            ->with('ok', "Exam saved. {$n} sheets rescored. ".($note ?? ''));
    }

    public function show(Request $request, Exam $exam)
    {
        $q = $exam->sheets();
        if ($status = $request->get('status')) {
            $q->where('status', $status);
        }
        if (in_array($series = $request->get('series'), $exam->seriesList(), true)) {
            $q->where('series', $series);
        }
        if ($search = trim((string) $request->get('q'))) {
            $q->where(fn ($w) => $w->where('candidate_name', 'like', "%{$search}%")
                ->orWhere('roll_number', 'like', "%{$search}%")
                ->orWhere('name_read', 'like', "%{$search}%")
                ->orWhere('ot_code', 'like', "%{$search}%")
                ->orWhere('upload_name', 'like', "%{$search}%"));
        }
        $sheets = Scorer::ranked($q->get());
        $sort = $request->get('sort', 'rank');
        $sheets = match ($sort) {
            'name' => $sheets->sortBy('candidate_name'),
            'roll' => $sheets->sortBy('roll_number'),
            'uploaded' => $sheets->sortBy('id'),
            default => $sheets->sortBy(fn ($s) => $s->rank ?? PHP_INT_MAX),
        };

        $dupRolls = $exam->sheets()->whereNotNull('roll_number')->where('roll_number', '!=', '')
            ->where('roll_number', 'not like', '%?%')->where('roll_number', 'not like', '%#%')
            ->selectRaw('roll_number, count(*) c')->groupBy('roll_number')->having('c', '>', 1)
            ->pluck('roll_number')->all();

        $counts = $exam->sheets()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $roster = $exam->candidates()->pluck('name', 'roll_number');
        $seriesCounts = $exam->sheets()->whereNotNull('series')->selectRaw('series, count(*) c')->groupBy('series')->pluck('c', 'series');
        $hasOt = $exam->sheets()->whereNotNull('ot_code')->exists();
        $dupFiles = $exam->sheets()->whereNotNull('file_hash')->selectRaw('file_hash, count(*) c')
            ->groupBy('file_hash')->having('c', '>', 1)->count();

        return view('omr::exams.show', compact('exam', 'sheets', 'counts', 'dupRolls', 'sort', 'roster', 'dupFiles', 'seriesCounts', 'hasOt'));
    }

    public function grid(Exam $exam)
    {
        $sheets = Scorer::ranked($exam->sheets()->get())->sortBy(fn ($s) => $s->rank ?? PHP_INT_MAX);

        return view('omr::exams.grid', compact('exam', 'sheets'));
    }

    /** Removes repeated uploads of the same scan, keeping the most finished copy. */
    public function dedupe(Exam $exam)
    {
        $disk = Storage::disk(config('omr.disk'));
        $rank = ['verified' => 0, 'processed' => 1, 'review' => 2, 'processing' => 3, 'pending' => 4, 'failed' => 5];
        $groups = [];
        foreach ($exam->sheets()->orderBy('id')->get() as $s) {
            if (! $s->file_hash && $disk->exists($s->path)) {
                $s->forceFill(['file_hash' => sha1_file($disk->path($s->path))])->save();
            }
            if ($s->file_hash) {
                $groups[$s->file_hash][] = $s;
            }
        }
        $removed = 0;
        foreach ($groups as $list) {
            if (count($list) < 2) {
                continue;
            }
            usort($list, fn ($a, $b) => [$rank[$a->status] ?? 9, $a->id] <=> [$rank[$b->status] ?? 9, $b->id]);
            foreach (array_slice($list, 1) as $extra) {
                $disk->delete($extra->path);
                $extra->delete();
                $removed++;
            }
        }

        return back()->with('ok', $removed ? "{$removed} repeated uploads removed." : 'No repeated uploads found.');
    }

    /**
     * Use another exam's OMR sheet design (or the standard sheet) for this exam, then read its failed
     * sheets again: for scans printed from that exam's sheet (named on the failed sheet's page).
     * The design replaced is kept as an earlier layout, so sheets printed from it still read
     * (not when switching to the standard sheet, which reads only the standard layout).
     */
    /**
     * Why a key sheet does not fit this exam: printed from another exam's sheet design, the standard
     * sheet, or neither. Sets keyOtherLayout so the edit page can offer to switch the design.
     */
    private function keyLayoutProblem(Exam $exam, string $path, ?float $fit = null): ?string
    {
        $printed = $exam->otherExamLayout($path);
        if ($printed && $printed['exam_id'] !== null) {
            $this->keyOtherLayout = ['from' => $printed['exam_id'], 'name' => $printed['name']];

            return 'it is not on this exam’s OMR sheet: it was printed from the sheet design of the exam “'.$printed['name'].'” (exam #'.$printed['exam_id'].'). '
                .'Upload a key sheet printed from this exam, or use that sheet design for this exam (button below) and upload the key sheet again';
        }
        if ($printed) {
            $this->keyOtherLayout = ['from' => 'standard', 'name' => null];

            return 'it is the standard LBSNAA sheet, but this exam uses its own sheet design. '
                .'Upload a key sheet printed from this exam, or switch this exam to the standard sheet (button below) and upload the key sheet again';
        }

        return 'its bubbles do not line up with this exam’s OMR sheet'.($fit !== null ? ' (score '.round($fit, 3).')' : '').'. '
            .'Upload a key sheet printed from this exam ('.($exam->hasCustomSheet() ? 'its own sheet design' : 'the standard LBSNAA sheet').', '.$exam->total_questions.' questions), scanned straight';
    }

    public function adoptDesign(Request $request, Exam $exam)
    {
        $data = $request->validate(['from' => ['required', 'string', 'max:20']]);
        $fit = fn (int $n) => fn ($list) => array_pad(array_slice(array_values((array) $list), 0, $n), $n, '');

        if ($data['from'] === 'standard') {
            $n = min(150, (int) $exam->total_questions);
            if ($exam->hasCustomSheet()) {
                $exam->sheet_design_history = array_slice(array_merge((array) $exam->sheet_design_history, [$exam->sheet_design]), -10);
            }
            $exam->forceFill(['sheet_design' => null, 'sheet_template' => null, 'total_questions' => $n,
                'answer_key' => $exam->answer_key ? array_map($fit($n), $exam->answer_key) : null])->save();
            $label = 'the standard LBSNAA sheet';
        } else {
            $source = Exam::find((int) $data['from']);
            if (! $source || $source->is($exam) || ! $source->hasCustomSheet()) {
                return back()->with('err', 'That exam has no sheet design of its own to use.');
            }
            $built = (new SheetDesign())->build($source->sheet_design);
            $n = (int) $built['questions'];
            $exam->rememberLayout($source->sheet_design);
            $exam->forceFill(['sheet_design' => $source->sheet_design, 'sheet_template' => $built['template'], 'total_questions' => $n,
                'answer_key' => $exam->answer_key ? array_map($fit($n), $exam->answer_key) : null])->save();
            $label = 'the sheet design of “'.$source->name.'”';
        }

        $ids = $exam->sheets()->where('status', 'failed')->pluck('id');
        foreach ($ids as $id) {
            \Omr\Models\Sheet::whereKey($id)->update(['status' => 'pending', 'error' => null]);
            \Omr\Jobs\ProcessOmrSheet::dispatch($id);
        }
        \Illuminate\Support\Facades\Log::info('OMR exam took another sheet design', [
            'exam_id' => $exam->getKey(), 'from' => $data['from'], 'failed_sheets_read_again' => count($ids), 'user_id' => $request->user()?->getKey(),
        ]);

        if ($request->input('back') === 'edit') {
            return redirect()->route('admin.coe.omr.exams.edit', $exam)
                ->with('ok', "This exam now uses {$label} ({$n} questions). Upload the answer key sheet again.");
        }

        return redirect()->route('admin.coe.omr.exams.show', $exam)
            ->with('ok', "This exam now uses {$label} ({$n} questions). ".count($ids).' failed sheets read again. Check the answer key matches the printed questions.');
    }

    public function rescore(Exam $exam, Scorer $scorer)
    {
        $n = $scorer->rescoreExam($exam);

        return back()->with('ok', "{$n} sheets rescored.");
    }

    public function destroy(Exam $exam)
    {
        $disk = Storage::disk(config('omr.disk'));
        foreach ($exam->sheets as $s) {
            $disk->delete($s->path);
        }
        if ($exam->key_scan_path) {
            $disk->delete($exam->key_scan_path);
        }
        $exam->delete();

        return redirect()->route('admin.coe.omr.exams.index')->with('ok', 'Exam and its sheets deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'course' => ['nullable', 'string', 'max:150'],
            'course_master_pk' => ['nullable', 'integer', $this->inMaster(CourseMaster::class)],
            'drive_component_map_id' => ['nullable', 'integer', $this->inMaster(DriveComponentMap::class), $this->approvedDrive($request->route('exam'))],
            'subject_master_pk' => ['nullable', 'integer', $this->inMaster(SubjectMaster::class)],
            'component_master_pk' => ['nullable', 'integer', $this->inMaster(ComponentMaster::class)],
            'max_marks' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'passing_marks' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'exam_date' => ['nullable', 'date'],
            'total_questions' => ['required', 'integer', 'min:1', 'max:'.($request->route('exam')?->hasCustomSheet() ? 200 : 150)],
            'marks_correct' => ['required', 'numeric', 'min:0', 'max:100'],
            'marks_wrong' => ['required', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'key_file' => ['nullable', 'file', 'mimes:csv,txt', 'max:512'],
            'key_scan' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:30720'],
            'key_source' => ['nullable', 'in:'.implode(',', self::KEY_SOURCES)],
        ]);
    }

    /** Validation rule: the component's examination drive is approved by the Course Coordinator (an exam's own link is kept). */
    private function approvedDrive(?Exam $exam): \Closure
    {
        return function ($attribute, $value, $fail) use ($exam) {
            if ($value === null || $value === '' || ! MasterModel::available() || ($exam && (int) $exam->drive_component_map_id === (int) $value)) {
                return;
            }
            $map = DriveComponentMap::find($value);
            if ($map && ! (\Omr\Models\Master\DriveCourseLink::all()[$map->examination_drive_id]['approved'] ?? false)) {
                $fail('This examination drive is not approved by the Course Coordinator yet. Only approved drives can be linked.');
            }
        };
    }

    /** Validation rule: the id must exist in the given master table. */
    private function inMaster(string $model): \Closure
    {
        return function ($attribute, $value, $fail) use ($model) {
            if ($value !== null && $value !== '' && MasterModel::available() && ! $model::find($value)) {
                $fail('The selected record was not found in the LBSNAA master data.');
            }
        };
    }

    private function saveKey(Request $request, Exam $exam): ?string
    {
        // Answer key type picked on the form (scan / input / csv / system): only that one changes
        // the key. Without it (an older form) every way is read, as before.
        $source = in_array($request->input('key_source'), self::KEY_SOURCES, true) ? $request->input('key_source') : null;
        $fit = fn ($list) => array_pad(array_slice(array_values((array) $list), 0, $exam->total_questions), $exam->total_questions, '');

        $keys = [];
        if ($source === null || $source === 'input') {
            foreach (array_merge(['default'], $exam->seriesList()) as $s) {
                $text = (string) $request->input("key.{$s}", '');
                if (trim($text) !== '') {
                    $keys[$s] = KeyParser::parse($text, $exam->total_questions);
                }
            }
            // An older form without the main key box keeps the main key.
            if ($source === null && ! $request->exists('key.default') && ! empty($exam->answer_key['default'])) {
                $keys = ['default' => $fit($exam->answer_key['default'])] + $keys;
            }
        } else {
            // Scan, CSV or System: the key stays as it is, apart from what this save reads in.
            foreach ((array) ($exam->answer_key ?? []) as $s => $list) {
                $keys[$s] = $fit($list);
            }
        }
        if (($source === null || $source === 'csv') && $request->hasFile('key_file')) {
            $target = $this->series($request->input('key_file_series'), $exam);
            $keys[$target] = KeyParser::parse((string) file_get_contents($request->file('key_file')->getRealPath()), $exam->total_questions);
        }

        $note = null;
        $this->keyFailed = false;
        $this->keyOtherLayout = null;
        if (($source === null || $source === 'scan') && $request->hasFile('key_scan')) {
            $target = $this->series($request->input('key_scan_series'), $exam);
            $disk = Storage::disk(config('omr.disk'));
            $ext = strtolower($request->file('key_scan')->getClientOriginalExtension()) === 'png' ? 'png' : 'jpg';
            $path = $request->file('key_scan')->storeAs('omr-keys', 'exam-'.$exam->id.'-'.$target.'-'.time().'.'.$ext, config('omr.disk'));
            $label = $target === 'default' ? 'main key' : 'series '.$target.' key';
            // A sheet that could not be read leaves the key (and the key sheet kept before) as they were.
            $fail = function (string $why) use ($disk, $path, $exam, $keys) {
                $disk->delete($path);
                $this->keyFailed = true;
                $exam->forceFill(['answer_key' => ($keys ?: $exam->answer_key)])->save();

                return 'The answer key sheet could not be read: '.$why.' The key was not changed.';
            };

            try {
                $read = $exam->readScan($disk->path($path));
            } catch (\Throwable $e) {
                return $fail(($this->keyLayoutProblem($exam, $disk->path($path)) ?? rtrim($e->getMessage(), '.')).'.');
            }
            // Bubbles that do not line up with any layout of this exam: say which sheet it was printed from.
            if ((float) ($read['fit'] ?? 1) < Exam::MIN_FIT && ($why = $this->keyLayoutProblem($exam, $disk->path($path), (float) $read['fit']))) {
                return $fail($why.'.');
            }

            $list = [];
            $missing = [];
            for ($q = 1; $q <= $exam->total_questions; $q++) {
                $a = $read['answers'][$q] ?? '';
                $list[] = strlen($a) === 1 ? $a : '';
                if (strlen($a) !== 1) {
                    $missing[] = 'Q'.$q.(strlen($a) > 1 ? ' (marked '.$a.')' : ' (blank)');
                }
            }
            $got = $exam->total_questions - count($missing);
            if ($got === 0) {
                return $fail("no answer was found on it. Check that it is this exam's OMR sheet (the same sheet design, {$exam->total_questions} questions), with the answers filled in dark and scanned straight, then upload it again.");
            }

            $flagged = array_map(fn ($q) => 'Q'.$q, array_keys(array_filter($read['review'], fn ($v) => $v !== 'multiple')));
            $keys[$target] = $list;
            if ($exam->key_scan_path && $exam->key_scan_path !== $path) {
                $disk->delete($exam->key_scan_path);
            }
            $exam->forceFill(['key_scan_path' => $path]);

            // At most 10 questions named; the rest counted.
            $some = fn (array $qs) => implode(', ', array_slice($qs, 0, 10)).(count($qs) > 10 ? ' and '.(count($qs) - 10).' more' : '');
            $note = "Answer key uploaded: {$got} of {$exam->total_questions} answers read into the {$label}.";
            if ($missing) {
                $note .= ' '.count($missing).' '.(count($missing) === 1 ? 'question has' : 'questions have').' no single answer: '.$some($missing)
                    .'. Set them with Input or Mark key on OMR sheet, or leave them empty to drop them.';
            }
            if ($flagged) {
                $note .= ' Please also check '.$some($flagged).' against the key sheet.';
            }
        }

        $exam->forceFill(['answer_key' => $keys ?: null])->save();

        return $note;
    }

    private function series(?string $s, ?Exam $exam = null): string
    {
        return in_array($s, array_merge(['default'], $exam ? $exam->seriesList() : ['A', 'B', 'C', 'D']), true) ? $s : 'default';
    }

    public function keyScan(Exam $exam)
    {
        $disk = Storage::disk(config('omr.disk'));
        abort_unless($exam->key_scan_path && $disk->exists($exam->key_scan_path), 404);

        return response()->file($disk->path($exam->key_scan_path));
    }
}
