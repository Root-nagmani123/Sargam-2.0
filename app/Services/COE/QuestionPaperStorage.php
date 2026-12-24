<?php

namespace App\Services\COE;

use App\Models\QuestionPaper;
use App\Support\COE\AnswerKey;
use App\Support\COE\PaperHtmlSanitizer;
use App\Support\COE\PaperSets;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Question paper files (original and translation) on the private disk. They
 * are only ever handed out through forViewer() or download(), never by URL.
 */
class QuestionPaperStorage
{
    public function __construct(private PaperHtmlSanitizer $sanitizer, private PaperSets $sets, private AnswerKey $keys)
    {
    }

    /**
     * Writes under a name unique on disk, so a second submit racing this one can
     * never overwrite (and then, on its failure, delete) this file.
     *
     * @param  string  $baseName  e.g. "QP-3-025_v2" or "QP-3-025_hindi"
     * @return string the stored path
     */
    public function store(int $driveId, string $baseName, string $ext, ?UploadedFile $file, ?string $contents = null): string
    {
        $dir = 'coe/question-papers/'.$driveId;
        $name = $baseName.'_'.Str::random(8).'.'.$ext;
        $disk = Storage::disk(QuestionPaper::DISK);

        $stored = $file ? $disk->putFileAs($dir, $file, $name) : $disk->put($dir.'/'.$name, (string) $contents);
        if (! $stored) {
            throw new \RuntimeException("Could not write question paper file {$baseName} to the '".QuestionPaper::DISK."' disk.");
        }

        return $dir.'/'.$name;
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(QuestionPaper::DISK)->delete($path);
        }
    }

    /**
     * The stored file's contents, or null when it is missing. One read, no exists() first:
     * the disk has no 'throw' option, so get() already gives null for a missing file.
     */
    public function contents(?string $path): ?string
    {
        return $path ? Storage::disk(QuestionPaper::DISK)->get($path) : null;
    }

    /**
     * A stored paper for the read-only viewer, never as a file: an editor paper
     * as its cleaned HTML, a Word file (an older upload or translation) as base64
     * for the browser to lay out. A paper with sets ($sets, QuestionPaper::sets()) shows every
     * set one after another: a shuffled paper's Sets B, C … are built from the stored master.
     *
     * @return array{format:string, content:string}
     */
    public function forViewer(?string $path, string $name, ?array $sets = null, ?array $answerKey = null): array
    {
        $contents = $this->contents($path);
        abort_if($contents === null, 404);

        if (! str_ends_with(strtolower($name), '.html')) {
            return ['format' => 'docx', 'content' => base64_encode($contents)];
        }
        $html = $this->sanitizer->fromDocument($contents);

        return [
            'format' => 'html',
            // Every set one after another, then an objective paper's answer key (built here, every
            // text escaped): what COE's Print prints.
            'content' => $this->sets->expand($html, $sets).$this->keys->render($html, $sets, $answerKey),
        ] + $this->viewSets($html, $sets, $answerKey);
    }

    /**
     * View Question Paper (2026-12-21): the paper set by set, for the set cards and the Question
     * Paper | Answer Key buttons. `sets`: one entry per set (A first) with its card line (questions,
     * marks), its paper (null when $withPaper is false: the evaluator sees the key only) and its key
     * (null without one); `sets_mode`: shuffled / independent / null (a single paper).
     *
     * @return array{sets_mode: ?string, sets: list<array{letter:string, questions:int, marks:float, html:?string, key:?string}>}
     */
    public function viewSets(string $html, ?array $sets, ?array $answerKey, bool $withPaper = true): array
    {
        $label = $this->keys->hasSets($sets);
        $list = [];
        foreach ($this->sets->setPapers($html, $sets) as $set) {
            $list[] = ['letter' => $set['letter']] + $this->sets->stats($set['html']) + [
                'html' => $withPaper ? $set['html'] : null,
                'key' => $answerKey ? $this->keys->renderSet($set, $answerKey, $label) : null,
            ];
        }

        return ['sets_mode' => $label ? ($sets['mode'] ?? null) : null, 'sets' => $list];
    }

    /**
     * Always an attachment, never rendered inline: an editor paper is HTML and
     * must not run on this origin.
     */
    public function download(?string $path, string $name): StreamedResponse
    {
        $disk = Storage::disk(QuestionPaper::DISK);
        abort_unless($path && $disk->exists($path), 404);

        return $disk->download($path, $name, ['X-Content-Type-Options' => 'nosniff']);
    }
}
