<?php

namespace Omr\Http\Controllers;

use Illuminate\Routing\Controller;

use Omr\Models\Exam;
use Omr\Services\KeyParser;
use Omr\Services\SheetDesign;
use Omr\Services\Scorer;
use Illuminate\Http\Request;

/**
 * Optional add-on: mark the answer key directly on the LBSNAA OMR sheet,
 * and print blank or answer-key sheets with the course and exam printed on them.
 * Bubble positions come from resources/omr/template.json, so printed sheets
 * always match what the reader expects.
 */
class SheetDesignController extends Controller
{
    public function show(Request $request, Exam $exam)
    {
        if ($exam->hasCustomSheet() || $request->get('sheet') === 'custom') {
            return $this->custom($exam);
        }
        $series = $this->series($request->get('series'));

        return view('omr::exams.designer-standard', [
            'exam' => $exam,
            'series' => $series,
            'layout' => $this->layout(),
            'key' => $this->keyList($exam, $series),
            'title' => $this->defaultTitle($exam),
        ]);
    }

    public function saveKey(Request $request, Exam $exam, Scorer $scorer)
    {
        $data = $request->validate([
            'series' => ['nullable', 'string', 'max:7'],
            'key' => ['nullable', 'string', 'max:2000'],
        ]);
        $series = $this->series($data['series'] ?? null);
        $list = KeyParser::parse((string) ($data['key'] ?? ''), $exam->total_questions);

        $keys = $exam->answer_key ?? [];
        if (count(array_filter($list, fn ($a) => $a !== '')) === 0) {
            unset($keys[$series]);
        } else {
            $keys[$series] = $list;
        }
        $exam->forceFill(['answer_key' => $keys ?: null])->save();
        $n = $scorer->rescoreExam($exam->fresh());

        $marked = count(array_filter($list, fn ($a) => $a !== ''));

        return redirect()->route('admin.coe.omr.exams.designer', [$exam, 'series' => $series])
            ->with('ok', "Answer key saved ({$marked} of {$exam->total_questions} marked). {$n} sheets rescored.");
    }

    // ---------------- custom, fully designed sheet ----------------

    private function custom(Exam $exam)
    {
        $design = $exam->sheet_design ?: array_merge(SheetDesign::newDefaults(), [
            'questions' => (int) $exam->total_questions,
            'course_text' => (string) $exam->course,
            'subtitle' => $this->defaultTitle($exam),
        ]);
        $keys = [];
        foreach (array_merge(['default'], explode(',', $design['series_labels'] ?? 'A,B,C,D')) as $s) {
            $keys[$s] = array_values($exam->answer_key[$s] ?? []);
        }
        $built = (new SheetDesign())->build($design, ['interactive' => true] + $this->sheetOptions($exam));
        $hasLogo = $this->logoData() !== null;

        return view('omr::exams.designer-custom', compact('exam', 'design', 'keys', 'built', 'hasLogo'));
    }

    /** Live preview while designing (returns the SVG). */
    public function preview(Request $request, Exam $exam)
    {
        $design = SheetDesign::normalize((array) $request->input('design', []));
        $built = (new SheetDesign())->build($design, ['interactive' => true] + $this->sheetOptions($exam));

        return response()->json([
            'svg' => $built['svg'],
            'questions' => $built['questions'],
            'capacity' => $built['capacity'],
            'warnings' => $built['warnings'],
        ]);
    }

    public function saveDesign(Request $request, Exam $exam, Scorer $scorer)
    {
        $design = SheetDesign::normalize((array) $request->input('design', []));
        $built = (new SheetDesign())->build($design);
        if ($built['questions'] < $design['questions']) {
            return back()->withErrors(['design' => $built['warnings'][0] ?? 'Too many questions for this layout.']);
        }

        $n = $built['questions'];
        $keys = [];
        foreach ((array) $request->input('keys', []) as $series => $text) {
            if (! in_array((string) $series, array_merge(['default'], explode(',', $design['series_labels'])), true)) {
                continue;
            }
            $list = KeyParser::parse((string) $text, $n);
            if (count(array_filter($list, fn ($a) => $a !== '')) > 0) {
                $keys[$series] = $list;
            }
        }

        $hadScans = $exam->sheets()->exists();
        $designChanged = $exam->sheet_template !== $built['template'];
        $exam->rememberLayout($design);
        $exam->forceFill([
            'sheet_design' => $design,
            'sheet_template' => $built['template'],
            'total_questions' => $n,
            'answer_key' => $keys ?: null,
        ])->save();
        $rescored = $scorer->rescoreExam($exam->fresh());

        $msg = "Sheet design and answer key saved ({$n} questions). {$rescored} sheets rescored.";
        if ($hadScans && $designChanged) {
            $msg .= ' The layout changed: the old layout is kept too, so sheets already printed from it are still read correctly.';
        }

        return redirect()->route('admin.coe.omr.exams.designer', $exam)->with('ok', $msg);
    }

    public function useStandard(Exam $exam)
    {
        $exam->forceFill([
            'sheet_design' => null,
            'sheet_template' => null,
            'total_questions' => min(150, (int) $exam->total_questions),
        ])->save();

        return redirect()->route('admin.coe.omr.exams.designer', $exam)->with('ok', 'This exam now uses the standard LBSNAA sheet.');
    }

    public function print(Request $request, Exam $exam)
    {
        if ($exam->hasCustomSheet()) {
            return $this->printCustom($request, $exam);
        }
        $data = $request->validate([
            'mode' => ['nullable', 'in:blank,key'],
            'series' => ['nullable', 'string', 'max:7'],
            'title' => ['nullable', 'string', 'max:90'],
            'course' => ['nullable', 'string', 'max:30'],
            'copies' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $mode = $data['mode'] ?? 'blank';
        $series = $this->series($data['series'] ?? null);

        return view('omr::exams.print', [
            'exam' => $exam,
            'mode' => $mode,
            'layout' => $this->layout(),
            'key' => $mode === 'key' ? $this->keyList($exam, $series) : [],
            'series' => $series,
            'title' => trim((string) ($data['title'] ?? '')),
            'course' => trim((string) ($data['course'] ?? '')),
            'copies' => $mode === 'key' ? 1 : (int) ($data['copies'] ?? 1),
        ]);
    }

    private function printCustom(Request $request, Exam $exam)
    {
        $mode = $request->get('mode') === 'key' ? 'key' : 'blank';
        $series = $this->series($request->get('series'));
        $copies = $mode === 'key' ? 1 : max(1, min(200, (int) $request->get('copies', 1)));
        $design = $exam->sheet_design;
        $opt = $this->sheetOptions($exam);
        if ($mode === 'key') {
            $key = [];
            foreach ($this->keyList($exam, $series) as $q => $a) {
                if ($a !== '') {
                    $key[$q] = $a;
                }
            }
            $sub = $design['subtitle'] ?: $this->defaultTitle($exam);
            $opt += ['key' => $key, 'subtitle' => 'ANSWER KEY'.($series !== 'default' ? ' — SERIES '.$series : '').($sub ? ' · '.$sub : '')];
            if ($series !== 'default') {
                $opt['series_fill'] = $series;
            }
        } elseif (in_array($fill = $request->get('fill_series'), $exam->seriesList(), true)) {
            $opt['series_fill'] = $fill; // blank sheets for one booklet series, series bubble already filled
        }
        $svg = (new SheetDesign())->build($design, $opt)['svg'];

        return view('omr::exams.print-custom', compact('exam', 'mode', 'svg', 'copies'));
    }

    /** Things printed on every sheet of this exam: the logo and the date of the exam. */
    private function sheetOptions(Exam $exam): array
    {
        return array_filter([
            'logo' => $this->logoData(),
            'exam_date' => $exam->exam_date?->format('d/m/Y'),
        ]);
    }

    private const LOGO_PATH = 'omr-logo/logo';

    private function logoData(): ?string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk(config('omr.disk'));
        foreach (['png' => 'image/png', 'jpg' => 'image/jpeg'] as $ext => $mime) {
            if ($disk->exists(self::LOGO_PATH.'.'.$ext)) {
                return 'data:'.$mime.';base64,'.base64_encode($disk->get(self::LOGO_PATH.'.'.$ext));
            }
        }

        return null;
    }

    /** Logo printed in the top-left box of every custom sheet (the same logo for all exams). */
    public function logo(Request $request, Exam $exam)
    {
        $disk = \Illuminate\Support\Facades\Storage::disk(config('omr.disk'));
        if ($request->boolean('remove')) {
            $disk->delete([self::LOGO_PATH.'.png', self::LOGO_PATH.'.jpg']);

            return back()->with('ok', 'Logo removed. The logo box shows the text lines again.');
        }
        $request->validate(['logo' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:1024']]);
        $ext = strtolower($request->file('logo')->getClientOriginalExtension()) === 'png' ? 'png' : 'jpg';
        $disk->delete([self::LOGO_PATH.'.png', self::LOGO_PATH.'.jpg']);
        $disk->putFileAs(dirname(self::LOGO_PATH), $request->file('logo'), basename(self::LOGO_PATH).'.'.$ext);

        return back()->with('ok', 'Logo saved. It is printed in the top-left box of every custom sheet.');
    }

    /** Bubble centres in sheet units (794 × 1123) for every question, plus page geometry. */
    private function layout(): array
    {
        $t = json_decode((string) file_get_contents(config('omr.template')), true);
        $p = $t['page'];
        $w = $p['br'][0] - $p['tl'][0];
        $h = $p['br'][1] - $p['tl'][1];
        $questions = [];
        foreach ($t['questions'] as $q => $bubbles) {
            foreach ($bubbles as $i => [$u, $v]) {
                $questions[(int) $q][$t['options'][$i]] = [round($p['tl'][0] + $u * $w, 2), round($p['tl'][1] + $v * $h, 2)];
            }
        }

        return ['page' => $p, 'questions' => $questions];
    }

    private function keyList(Exam $exam, string $series): array
    {
        $list = $exam->answer_key[$series] ?? [];
        $out = [];
        for ($q = 1; $q <= $exam->total_questions; $q++) {
            $out[$q] = strtoupper((string) ($list[$q - 1] ?? ''));
        }

        return $out;
    }

    private function defaultTitle(Exam $exam): string
    {
        return collect([$exam->course, $exam->name, $exam->exam_date?->format('d M Y')])->filter()->implode(' · ');
    }

    private function series(?string $s): string
    {
        return ($s !== null && preg_match('/^(default|[A-Z0-9])$/', $s)) ? $s : 'default';
    }
}
