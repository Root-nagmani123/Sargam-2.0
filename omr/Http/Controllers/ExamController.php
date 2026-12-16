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
    public const SERIES = ['default', 'A', 'B', 'C', 'D'];

    /** Exam list with search, course filter and key filter (all optional: no filter = every exam, as before). */
    public function index(Request $request)
    {
        $master = MasterModel::available();
        $query = Exam::withCount('sheets');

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
        $exam = Exam::create($this->applyMaster(\Illuminate\Support\Arr::except($this->validated($request), ['key_file', 'key_scan'])));
        $note = $this->saveKey($request, $exam);

        if ($request->boolean('open_designer') && ! $note) {
            return redirect()->route('admin.coe.omr.exams.designer', $exam)
                ->with('ok', 'Exam created. Click the correct bubble for each question, then save the key.');
        }

        return redirect()->route($note ? 'admin.coe.omr.exams.edit' : 'admin.coe.omr.exams.show', $exam)
            ->with('ok', 'Exam created. '.($note ?: 'Next: upload the candidates’ scanned sheets.'));
    }

    public function edit(Exam $exam)
    {
        return view('omr::exams.form', compact('exam') + $this->masterData($exam->course_master_pk));
    }

    /**
     * Lists from the LBSNAA master tables for the exam form (empty when the master database is unreachable).
     * Course list = active courses only (Course Master's Active tab: enabled, end date today or later), plus
     * the edited exam's own course. `extraCourses` = drives' courses that are not active: offered only once
     * their drive is picked, so the drive still fills its course in.
     */
    private function masterData(?int $keepCourse = null): array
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
            'maps' => DriveComponentMap::with(['subject', 'component'])->orderByDesc('examination_drive_id')->orderBy('id')->get(),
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
        $data = $this->applyMaster(\Illuminate\Support\Arr::except($this->validated($request), ['key_file', 'key_scan']));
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
            'drive_component_map_id' => ['nullable', 'integer', $this->inMaster(DriveComponentMap::class)],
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
        ]);
    }

    /** Saves typed / CSV / scanned keys. Returns a note for the admin when the scan needs checking. */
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
        $keys = [];
        foreach (array_merge(['default'], $exam->seriesList()) as $s) {
            $text = (string) $request->input("key.{$s}", '');
            if (trim($text) !== '') {
                $keys[$s] = KeyParser::parse($text, $exam->total_questions);
            }
        }
        if ($request->hasFile('key_file')) {
            $target = $this->series($request->input('key_file_series'), $exam);
            $keys[$target] = KeyParser::parse((string) file_get_contents($request->file('key_file')->getRealPath()), $exam->total_questions);
        }

        $note = null;
        if ($request->hasFile('key_scan')) {
            $target = $this->series($request->input('key_scan_series'), $exam);
            $disk = Storage::disk(config('omr.disk'));
            if ($exam->key_scan_path) {
                $disk->delete($exam->key_scan_path);
            }
            $ext = strtolower($request->file('key_scan')->getClientOriginalExtension()) === 'png' ? 'png' : 'jpg';
            $path = $request->file('key_scan')->storeAs('omr-keys', 'exam-'.$exam->id.'-'.$target.'.'.$ext, config('omr.disk'));

            try {
                $read = $exam->readScan($disk->path($path));
            } catch (\Throwable $e) {
                $disk->delete($path);
                $exam->forceFill(['answer_key' => ($keys ?: $exam->answer_key)])->save();

                return 'The key sheet could not be read: '.$e->getMessage();
            }

            $list = [];
            $missing = [];
            for ($q = 1; $q <= $exam->total_questions; $q++) {
                $a = $read['answers'][$q] ?? '';
                $list[] = strlen($a) === 1 ? $a : '';
                if (strlen($a) !== 1) {
                    $missing[] = $q.(strlen($a) > 1 ? ' (marked '.$a.')' : ' (blank)');
                }
            }
            $flagged = array_keys(array_filter($read['review'], fn ($v) => $v !== 'multiple'));
            $keys[$target] = $list;
            $exam->forceFill(['key_scan_path' => $path]);

            $label = $target === 'default' ? 'main key' : 'series '.$target.' key';
            $note = 'Key sheet read into the '.$label.': '.($exam->total_questions - count($missing)).' answers.';
            if ($missing) {
                $note .= ' No single answer for Q'.implode(', Q', $missing).' — type these in below (or leave “-” to drop them).';
            }
            if ($flagged) {
                $note .= ' Please also check Q'.implode(', Q', $flagged).' against the key sheet.';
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
