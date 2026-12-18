<?php

namespace App\Support\COE;

use Illuminate\Validation\ValidationException;

/**
 * The answer key of an objective paper (exam type Online / Offline Objective, 2026-12-16;
 * Figma "Add Question Paper" → Answer Key). `question_papers.answer_key` holds the correct
 * option (A–D) of each numbered question, per set letter, in the order the questions stand:
 * {"A": ["B", "D", …], "B": […]}. Same questions in a different order (and a single paper)
 * store Set A only: every other set's key follows its question order (PaperSets::setPapers()).
 * Different questions in each set store one list per set.
 *
 * A question is a numbered row of a question table (PaperSets::questions()). The key is shown
 * as a bubble sheet after the paper (render()); a translation shows the translated questions
 * with the faculty's answers, so it must keep every numbered question (checkTranslation()).
 * public/js/coe-paper-sets.js draws the same sheet in the editor: keep the two in step.
 */
class AnswerKey
{
    public const OPTIONS = ['A', 'B', 'C', 'D'];

    public const TITLE = 'Answer Key / उत्तर कुंजी';

    public function __construct(private PaperSets $sets)
    {
    }

    /** Whether a component's exam type takes an answer key: Online Objective, Offline Objective. */
    public static function isObjective(?string $examType): bool
    {
        return stripos((string) $examType, 'objective') !== false;
    }

    /** " · with answer key", for the question paper logs. */
    public static function summary(?array $key): string
    {
        return $key ? ' · with answer key' : '';
    }

    /**
     * The key the faculty gave, checked against the stored paper ($html, cleaned; every set in
     * it for different questions) and its sets: one option A–D for every numbered question of
     * every set it keeps.
     *
     * @return array<string, list<string>>
     *
     * @throws ValidationException
     */
    public function normalize(?array $input, string $html, ?array $sets): array
    {
        $input = is_array($input) ? $input : [];
        $key = [];
        foreach ($this->keptSets($html, $sets) as $set) {
            $questions = $this->sets->questions($set['html']);
            if ($questions === []) {
                throw ValidationException::withMessages(['answer_key' => 'Write the questions in the template\'s question tables to give the answer key'
                    .($this->hasSets($sets) ? ' (Set '.$set['letter'].' has none).' : '.')]);
            }
            $given = array_values((array) ($input[$set['letter']] ?? []));
            foreach ($questions as $i => $q) {
                $option = strtoupper(trim((string) ($given[$i] ?? '')));
                if (! in_array($option, self::OPTIONS, true)) {
                    throw ValidationException::withMessages(['answer_key' => 'Mark the answer of Question '.$q['no']
                        .($this->hasSets($sets) ? ' in Set '.$set['letter'] : '').' in the answer key.']);
                }
                $key[$set['letter']][] = $option;
            }
        }

        return $key;
    }

    /**
     * A translation keeps every numbered question of each set, so the faculty's answers still
     * fit it (the faculty and COE see the key on the translated paper too). Rajbhasha never sees the
     * key (2026-12-17), so the messages do not name it.
     *
     * @throws ValidationException
     */
    public function checkTranslation(string $html, ?array $sets, ?array $key, string $field = 'paper_html'): void
    {
        if (! $key) {
            return;
        }
        $kept = $this->keptSets($html, $sets);
        if (($sets['mode'] ?? null) === PaperSets::INDEPENDENT && count($kept) !== count($key)) {
            throw ValidationException::withMessages([$field => 'The translation must keep every set of the paper (Set A, Set B …).']);
        }
        foreach ($kept as $set) {
            $want = count($key[$set['letter']] ?? []);
            $have = count($this->sets->questions($set['html']));
            if ($want !== $have) {
                throw ValidationException::withMessages([$field => 'The translation must keep every numbered question of the paper'
                    .($this->hasSets($sets) ? ' (Set '.$set['letter'].' has '.$want.', the translation '.$have.')' : ' ('.$want.', the translation has '.$have.')').'.']);
            }
        }
    }

    /**
     * The key as the viewer shows it, after the paper: one bubble sheet per set, the right
     * option filled. $html = the stored paper (or its translation). Empty without a key.
     */
    public function render(string $html, ?array $sets, ?array $key): string
    {
        if (! $key) {
            return '';
        }
        $out = '<div class="coe-paper-key"><h2 class="coe-paper-key__title">'.self::TITLE.'</h2>';
        foreach ($this->sets->setPapers($html, $sets) as $set) {
            $out .= '<div class="coe-paper-key__set">';
            if ($this->hasSets($sets)) {
                $out .= '<p class="coe-paper-set__label">Set '.$set['letter'].' / सेट '.$set['letter'].'</p>';
            }
            $out .= $this->sheet($this->sets->questions($set['html']), $this->answersOf($set, $key));
            $out .= '</div>';
        }

        return $out.'</div>';
    }

    /**
     * The key one set at a time, for the viewer's Answer Key tab (View Question Paper, 2026-12-18):
     * set letter => that set's sheet under the title, as render() draws it. Empty without a key.
     *
     * @return array<string, string>
     */
    public function setSheets(string $html, ?array $sets, ?array $key): array
    {
        if (! $key) {
            return [];
        }
        $out = [];
        foreach ($this->sets->setPapers($html, $sets) as $set) {
            $out[$set['letter']] = '<div class="coe-paper-key"><h2 class="coe-paper-key__title">'.self::TITLE.'</h2>'
                .'<div class="coe-paper-key__set">'
                .($this->hasSets($sets) ? '<p class="coe-paper-set__label">Set '.$set['letter'].' / सेट '.$set['letter'].'</p>' : '')
                .$this->sheet($this->sets->questions($set['html']), $this->answersOf($set, $key))
                .'</div></div>';
        }

        return $out;
    }

    /** One set's correct options, question by question. @return list<string|null> */
    private function answersOf(array $set, array $key): array
    {
        if ($set['master'] !== null) {
            return array_map(fn (int $i) => $key['A'][$i] ?? null, $set['master']);
        }

        return array_values($key[$set['letter']] ?? []);
    }

    /** @param list<array{table:int, no:int, text:string}> $questions @param list<string|null> $answers */
    private function sheet(array $questions, array $answers): string
    {
        $byTable = [];
        foreach ($questions as $i => $q) {
            $byTable[$q['table']][] = [$q, $answers[$i] ?? null];
        }
        $out = '<div class="coe-paper-key__sections">';
        $n = 0;
        foreach ($byTable as $rows) {
            $out .= '<table class="coe-paper-key__section"><thead><tr><th colspan="3">Section '.PaperSets::letter($n++).'</th></tr></thead><tbody>';
            foreach ($rows as [$q, $answer]) {
                $bubbles = '';
                foreach (self::OPTIONS as $option) {
                    $bubbles .= '<span class="coe-key-opt'.($option === $answer ? ' is-on' : '').'">'.$option.'</span>';
                }
                $out .= '<tr><td class="coe-paper-key__no">'.$q['no'].'.</td>'
                    .'<td class="coe-paper-key__q">'.e($this->cut($q['text'])).'</td>'
                    .'<td class="coe-paper-key__opts">'.$bubbles.'</td></tr>';
            }
            $out .= '</tbody></table>';
        }

        return $out.'</div>';
    }

    /** The sets whose answers are stored: Set A for a single or shuffled paper, every set otherwise. */
    private function keptSets(string $html, ?array $sets): array
    {
        $all = $this->sets->setPapers($html, $sets);

        return ($sets['mode'] ?? null) === PaperSets::INDEPENDENT ? $all : [$all[0]];
    }

    private function hasSets(?array $sets): bool
    {
        return $sets !== null && (int) ($sets['count'] ?? 0) > 1;
    }

    private function cut(string $text): string
    {
        return mb_strlen($text) > 90 ? rtrim(mb_substr($text, 0, 89)).'…' : $text;
    }
}
