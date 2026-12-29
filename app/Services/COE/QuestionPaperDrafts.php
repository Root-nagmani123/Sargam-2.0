<?php

namespace App\Services\COE;

use App\Models\QuestionPaper;
use App\Support\COE\AnswerKey;
use App\Support\COE\PaperHtmlSanitizer;
use App\Support\COE\PaperSets;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Save as Draft on the paper editor: the paper as it stands, half done or not, kept until Upload
 * Paper. The faculty's Add Question Paper / Edit Original Paper (ADD) and Edit & Self-Translate
 * (SELF): every set, the sets' settings and the answer key marked so far. Rajbhasha's Translate
 * Question Paper (TRANSLATE): the translation so far, set by set; the sets are the paper's.
 * Nothing is checked for completeness, no version is made, the status does not change and nobody
 * is told.
 *
 * One draft per owner (faculty pk, or "rajbhasha-<user id>") + paper + page, a JSON file on the
 * private `local` disk (coe/question-paper-drafts/{owner}/{paper}-{page}.json); no table. The
 * HTML is cleaned on write and on read, as the papers are. A draft belongs to the paper as it was
 * when it was started ($basis: its version, and for Rajbhasha its translation file): once the
 * paper has changed, the draft is out of date and is dropped when the page opens.
 */
class QuestionPaperDrafts
{
    /** Add Question Paper / Edit Original Paper (paper id = the component row id). */
    public const ADD = 'add';

    /** Edit & Self-Translate (paper id = the component row id). */
    public const SELF = 'self';

    /** Rajbhasha's Translate Question Paper (paper id = question_papers.id). */
    public const TRANSLATE = 'translate';

    private const KINDS = [self::ADD, self::SELF, self::TRANSLATE];

    /** What a set still untouched was loaded from: it reopens as not written (Pending). */
    private const UNTOUCHED = ['template', 'copy'];

    private const DIR = 'coe/question-paper-drafts';

    /** The most answers one set's key may hold in a draft. */
    private const KEY_MAX = 1000;

    public function __construct(private PaperHtmlSanitizer $sanitizer)
    {
    }

    /** The faculty's drafts are kept under their faculty pk. */
    public static function facultyOwner(int $facultyPk): string
    {
        return (string) $facultyPk;
    }

    /** A Rajbhasha translator's drafts are kept under their login (any of them may translate a paper). */
    public static function rajbhashaOwner(int $userId): string
    {
        return 'rajbhasha-'.$userId;
    }

    /** The paper as a draft is made on: its version, and (Rajbhasha) the translation it starts from. */
    public static function basis(?QuestionPaper $paper, bool $withTranslation = false): string
    {
        return 'v'.(int) ($paper?->version ?? 0).($withTranslation ? '|'.(string) $paper?->translated_file_path : '');
    }

    /**
     * Keeps the editor's state as the draft. $input: `paper_html` (Set A), `set_html` (Sets B …,
     * different questions only), `sets` (decoded: mode, count, shuffle, keep_linked, orders; on
     * Rajbhasha's page the paper's own), `answer_key` (decoded: set letter => options in question
     * order, null = not marked), `template` (the ticked template's key, already checked),
     * `pristine` (per set: 'template' / 'copy' while still as loaded from it, else null).
     *
     * @throws ValidationException when every set is blank
     */
    public function save(string $owner, int $paperId, string $kind, string $basis, array $input): Carbon
    {
        $sets = $this->sets($input['sets'] ?? null);
        $count = $sets['mode'] === PaperSets::INDEPENDENT ? $sets['count'] : 1;
        $setHtml = array_values((array) ($input['set_html'] ?? []));

        $html = [];
        for ($k = 0; $k < $count; $k++) {
            $html[] = $this->sanitizer->clean((string) ($k === 0 ? ($input['paper_html'] ?? '') : ($setHtml[$k - 1] ?? '')));
        }
        if (collect($html)->every(fn (string $h) => $this->sanitizer->isBlank($h))) {
            throw ValidationException::withMessages(['paper_html' => 'Write something in the paper before saving a draft.']);
        }

        $savedAt = now();
        $draft = [
            'basis' => $basis,
            'saved_at' => $savedAt->toIso8601String(),
            'sets' => $sets,
            'html' => $html,
            'answer_key' => $this->answerKey($input['answer_key'] ?? null, $count),
            'template' => $input['template'] ?? null,
            'pristine' => $this->pristine($input['pristine'] ?? null, count($html)),
            // "Who can see your answer Key" ticks (already AnswerKeyAccess::normalize()d), or null.
            'key_viewers' => isset($input['key_viewers']) ? \App\Support\COE\AnswerKeyAccess::normalize($input['key_viewers']) : null,
        ];

        Storage::disk(QuestionPaper::DISK)->put($this->path($owner, $paperId, $kind), json_encode($draft));

        return $savedAt;
    }

    /**
     * The draft to open the page on, cleaned again, or null (none, unreadable, or made on the
     * paper as it was before: then it is removed).
     *
     * @return array{saved_at: Carbon, sets: array, html: list<string>, answer_key: array, template: ?string, pristine: list<?string>, key_viewers: list<string>|null}|null
     */
    public function find(string $owner, int $paperId, string $kind, string $basis): ?array
    {
        $disk = Storage::disk(QuestionPaper::DISK);
        $path = $this->path($owner, $paperId, $kind);
        if (! $disk->exists($path)) {
            return null;
        }

        $draft = json_decode((string) $disk->get($path), true);
        if (! is_array($draft) || ! is_array($draft['html'] ?? null) || $draft['html'] === []
            || ($draft['basis'] ?? null) !== $basis) {
            $this->forget($owner, $paperId, $kind);

            return null;
        }

        $sets = $this->sets($draft['sets'] ?? null);
        $count = $sets['mode'] === PaperSets::INDEPENDENT ? $sets['count'] : 1;
        $html = [];
        for ($k = 0; $k < $count; $k++) {
            $html[] = $this->sanitizer->clean((string) ($draft['html'][$k] ?? ''));
        }

        return [
            'saved_at' => Carbon::parse($draft['saved_at'] ?? 'now'),
            'sets' => $sets,
            'html' => $html,
            'answer_key' => $this->answerKey($draft['answer_key'] ?? null, $count),
            'template' => is_string($draft['template'] ?? null) ? $draft['template'] : null,
            'pristine' => $this->pristine($draft['pristine'] ?? null, count($html)),
            'key_viewers' => is_array($draft['key_viewers'] ?? null) ? \App\Support\COE\AnswerKeyAccess::normalize($draft['key_viewers']) : null,
        ];
    }

    /** A Rajbhasha translator has a draft of this paper as it is now (one on an older version does not count). */
    public function hasTranslationDraft(QuestionPaper $paper): bool
    {
        $disk = Storage::disk(QuestionPaper::DISK);
        foreach ($disk->directories(self::DIR) as $dir) {
            $owner = basename($dir);
            if (! str_starts_with($owner, 'rajbhasha-')) {
                continue;
            }
            $path = $this->path($owner, (int) $paper->id, self::TRANSLATE);
            if ($disk->exists($path)
                && (json_decode((string) $disk->get($path), true)['basis'] ?? null) === self::basis($paper, true)) {
                return true;
            }
        }

        return false;
    }

    /** Removes the draft (after Upload Paper); a failure is logged, never in the way. */
    public function forget(string $owner, int $paperId, string $kind): void
    {
        try {
            Storage::disk(QuestionPaper::DISK)->delete($this->path($owner, $paperId, $kind));
        } catch (\Throwable $e) {
            Log::warning('COE question paper draft not removed', ['owner' => $owner, 'paper' => $paperId, 'kind' => $kind, 'error' => $e->getMessage()]);
        }
    }

    private function path(string $owner, int $paperId, string $kind): string
    {
        $owner = preg_replace('/[^A-Za-z0-9-]/', '', $owner) ?: 'unknown';

        return self::DIR.'/'.$owner.'/'.$paperId.'-'.(in_array($kind, self::KINDS, true) ? $kind : self::ADD).'.json';
    }

    /** @return list<?string> per set: 'template' / 'copy' (still as loaded), else null */
    private function pristine($input, int $count): array
    {
        $input = is_array($input) ? array_values($input) : [];

        return array_map(function (int $k) use ($input) {
            $v = $input[$k] ?? null;

            return in_array($v, self::UNTOUCHED, true) ? $v : null;
        }, range(0, $count - 1));
    }

    /**
     * The sets' settings as the editor reads them. Unlike an upload nothing is refused: a draft
     * may be half done, and the editor draws an order again when it no longer fits the paper.
     *
     * @return array{mode: string, count: int, shuffle: bool, keep_linked: bool, orders: array<string, list<list<int>>>}
     */
    private function sets($input): array
    {
        $input = is_array($input) ? $input : [];
        $mode = ($input['mode'] ?? null) === PaperSets::INDEPENDENT ? PaperSets::INDEPENDENT : PaperSets::SHUFFLED;
        $count = filter_var($input['count'] ?? null, FILTER_VALIDATE_INT);
        $count = $count === false ? 4 : max(PaperSets::MIN, min(PaperSets::MAX, $count));

        $orders = [];
        if ($mode === PaperSets::SHUFFLED && is_array($input['orders'] ?? null)) {
            for ($k = 1; $k < $count; $k++) {
                $order = $input['orders'][PaperSets::letter($k)] ?? null;
                if (is_array($order)) {
                    $orders[PaperSets::letter($k)] = array_map(
                        fn ($table) => array_map('intval', array_values(array_filter((array) $table, 'is_numeric'))),
                        array_values($order)
                    );
                }
            }
        }

        return [
            'mode' => $mode,
            'count' => $count,
            'shuffle' => filter_var($input['shuffle'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'keep_linked' => filter_var($input['keep_linked'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'orders' => $orders,
        ];
    }

    /**
     * The answers marked so far: set letter => options in question order (A–D, null = not yet).
     * Same questions: Set A only.
     *
     * @return array<string, list<?string>>
     */
    private function answerKey($input, int $count): array
    {
        $out = [];
        if (! is_array($input)) {
            return $out;
        }
        for ($k = 0; $k < $count; $k++) {
            $letter = PaperSets::letter($k);
            if (! is_array($input[$letter] ?? null)) {
                continue;
            }
            $out[$letter] = array_map(
                fn ($opt) => in_array($opt, AnswerKey::OPTIONS, true) ? $opt : null,
                array_slice(array_values($input[$letter]), 0, self::KEY_MAX)
            );
        }

        return $out;
    }
}
