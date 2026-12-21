<?php

namespace App\Support\COE;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Validation\ValidationException;

/**
 * Question paper sets (A, B, C …) on Add Question Paper (Figma "Add Question Paper",
 * 2026-12-16). `question_papers.paper_sets` holds the settings; NULL = a single paper.
 *
 * - shuffled ("Same questions, different order"): the stored paper is Set A, the master.
 *   Every other set is the master with the questions of each question table (a template
 *   section, `table.coe-paper-questions`) in another order, renumbered; `orders` keeps
 *   that order per set. Rajbhasha translates the master only: the sets are built from
 *   whichever paper is shown (expand()), so the translation follows into every set.
 * - independent ("Different questions in each set"): every set has its own questions; the
 *   stored paper holds them all, one `div.coe-paper-set` per set (combine() / split()).
 *
 * A question is a table row whose first cell is its number ("3."). With keep_linked, a row
 * without a number (a subpart) stays with the question above it; without, it moves alone.
 * public/js/coe-paper-sets.js does the same in the browser: keep the two in step.
 */
class PaperSets
{
    public const SHUFFLED = 'shuffled';

    public const INDEPENDENT = 'independent';

    public const MIN = 2;

    public const MAX = 8;

    public const LETTERS = 'ABCDEFGH';

    /** The band at the top of each set, in the stored paper (independent) and the viewer. */
    private const LABEL_CLASS = 'coe-paper-set__label';

    private const SET_CLASS = 'coe-paper-set';

    public static function letter(int $index): string
    {
        return self::LETTERS[$index] ?? (string) ($index + 1);
    }

    /** "4 sets, same questions" — for the question paper logs. Empty for a single paper. */
    public static function summary(?array $sets): string
    {
        if (! $sets) {
            return '';
        }

        return $sets['count'].' sets, '.($sets['mode'] === self::SHUFFLED ? 'same questions' : 'different questions');
    }

    /**
     * What a translation editor (Rajbhasha's Translate Question Paper, the faculty's Edit
     * Translated Paper) says about the sets of the paper it holds; null for a single paper.
     */
    public static function translationNote(?array $sets): ?string
    {
        if (! $sets) {
            return null;
        }
        $last = self::letter((int) $sets['count'] - 1);
        $others = (int) $sets['count'] === 2 ? 'Set B is' : 'Sets B–'.$last.' are';

        return $sets['mode'] === self::SHUFFLED
            ? 'This paper has '.$sets['count'].' sets (A–'.$last.') with the same questions in a different order. Translate Set A, the master paper: '.$others.' made from it, so the translation goes into every set. Click a set to see it.'
            : 'This paper has '.$sets['count'].' sets (A–'.$last.'), each with its own questions. Click each set to translate it.';
    }

    /**
     * The sets the faculty asked for, checked against their paper: null for a single paper.
     * $input = the posted `sets` (mode, count, shuffle, keep_linked, orders); $master = Set A,
     * cleaned. Shuffled orders must be a permutation of the master's questions, per table.
     *
     * @return array{mode:string, count:int, shuffle:bool, keep_linked:bool, orders:array<string, list<list<int>>>}|null
     *
     * @throws ValidationException
     */
    public function normalize(?array $input, string $master): ?array
    {
        if (! $input) {
            return null;
        }

        $mode = $input['mode'] ?? null;
        $count = filter_var($input['count'] ?? null, FILTER_VALIDATE_INT);
        if (! in_array($mode, [self::SHUFFLED, self::INDEPENDENT], true)) {
            throw ValidationException::withMessages(['sets' => 'Choose how the sets vary: same questions, or different questions in each set.']);
        }
        if ($count === false || $count < self::MIN || $count > self::MAX) {
            throw ValidationException::withMessages(['sets' => 'A paper has '.self::MIN.' to '.self::MAX.' sets.']);
        }

        $shuffle = filter_var($input['shuffle'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $keepLinked = filter_var($input['keep_linked'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $sets = ['mode' => $mode, 'count' => $count, 'shuffle' => $shuffle, 'keep_linked' => $keepLinked, 'orders' => []];
        if ($mode === self::INDEPENDENT || ! $shuffle) {
            return $sets;
        }

        $groups = $this->groupCounts($master, $keepLinked);
        $orders = is_array($input['orders'] ?? null) ? $input['orders'] : [];
        for ($k = 1; $k < $count; $k++) {
            $letter = self::letter($k);
            $order = $orders[$letter] ?? null;
            if (! is_array($order) || count($order) !== count($groups)) {
                throw ValidationException::withMessages(['sets' => 'The question order of Set '.$letter.' does not fit the paper. Reload the page and upload again.']);
            }
            foreach ($groups as $t => $n) {
                $perm = array_map('intval', array_values((array) ($order[$t] ?? [])));
                $sorted = $perm;
                sort($sorted);
                if ($sorted !== range(0, $n - 1) && ! ($n === 0 && $perm === [])) {
                    throw ValidationException::withMessages(['sets' => 'The question order of Set '.$letter.' does not fit the paper. Reload the page and upload again.']);
                }
                $sets['orders'][$letter][$t] = $perm;
            }
        }

        return $sets;
    }

    /** How many questions (with their linked rows) each question table of the paper holds. */
    public function groupCounts(string $html, bool $keepLinked = true): array
    {
        [$doc, $root] = $this->load($html);

        return array_map(fn (array $groups) => count($groups), $this->tables($doc, $root, $keepLinked));
    }

    /**
     * The paper as the viewer shows it: every set one after another, each under its "Set A"
     * band. A shuffled paper is built from $html (the master, or its translation); an
     * independent one already holds its sets. A single paper comes back as it is.
     */
    public function expand(string $html, ?array $sets): string
    {
        if (! $sets || ($sets['mode'] ?? null) !== self::SHUFFLED) {
            return $html;
        }

        $out = '';
        for ($k = 0; $k < (int) $sets['count']; $k++) {
            $order = $k === 0 ? null : ($sets['orders'][self::letter($k)] ?? null);
            $out .= $this->wrap($k, $order ? $this->reorder($html, $order, (bool) ($sets['keep_linked'] ?? true)) : $html);
        }

        return $out;
    }

    /**
     * Each set of the paper on its own, for the answer key (AnswerKey): its letter, its paper
     * and, for a shuffled set, where each of its numbered questions sits in the master (the
     * index among the master's numbered questions, top to bottom). A single paper is Set A.
     * An independent paper whose set bands were lost is read as Set A only.
     *
     * @return list<array{letter: string, html: string, master: list<int>|null}>
     */
    public function setPapers(string $html, ?array $sets): array
    {
        $mode = $sets['mode'] ?? null;
        if ($mode === self::INDEPENDENT) {
            $all = $this->split($html) ?? [$html];

            return array_map(fn (string $set, int $k) => ['letter' => self::letter($k), 'html' => $set, 'master' => null], $all, array_keys($all));
        }
        if ($mode !== self::SHUFFLED) {
            return [['letter' => 'A', 'html' => $html, 'master' => null]];
        }

        $keepLinked = (bool) ($sets['keep_linked'] ?? true);
        $out = [];
        for ($k = 0; $k < (int) $sets['count']; $k++) {
            $order = $k === 0 ? null : ($sets['orders'][self::letter($k)] ?? null);
            $out[] = [
                'letter' => self::letter($k),
                'html' => $order ? $this->reorder($html, $order, $keepLinked) : $html,
                'master' => $this->masterIndexes($html, $order, $keepLinked),
            ];
        }

        return $out;
    }

    /**
     * A shuffled set's numbered questions, top to bottom, as indexes among the master's
     * numbered questions (reorder()'s order; a table whose order does not fit keeps the master's).
     *
     * @return list<int>
     */
    private function masterIndexes(string $html, ?array $order, bool $keepLinked): array
    {
        [$doc, $root] = $this->load($html);
        $out = [];
        $counter = 0;
        foreach ($this->tables($doc, $root, $keepLinked) as $t => $groups) {
            $index = [];
            foreach ($groups as $g => $group) {
                if ($this->numberOf($group[0]) !== null) {
                    $index[$g] = $counter++;
                }
            }
            $perm = $order[$t] ?? null;
            if (! is_array($perm) || count($perm) !== count($groups) || count($groups) < 2) {
                $perm = array_keys($groups);
            }
            foreach ($perm as $g) {
                if (isset($index[(int) $g])) {
                    $out[] = $index[(int) $g];
                }
            }
        }

        return $out;
    }

    /**
     * The numbered questions of one set's paper, top to bottom: the question table they sit
     * in (0 …), their number and their text (the second cell, without the options line).
     *
     * @return list<array{table: int, no: int, text: string}>
     */
    public function questions(string $html): array
    {
        [$doc, $root] = $this->load($html);
        $out = [];
        foreach ($this->tables($doc, $root, false) as $t => $groups) {
            foreach ($groups as $group) {
                $row = $group[0];
                $no = $this->numberOf($row);
                if ($no === null) {
                    continue;
                }
                $cells = [];
                foreach ($row->childNodes as $child) {
                    if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['td', 'th'], true)) {
                        $cells[] = $child;
                    }
                }
                $text = isset($cells[1]) ? $this->firstLine($cells[1]) : '';
                $out[] = ['table' => $t, 'no' => $no, 'text' => $text];
            }
        }

        return $out;
    }

    /**
     * A set card's "10 questions • 100 marks": the numbered questions, and the sum of the "(N)"
     * in each question row's last cell. Same as coe-paper-sets.js stats(): keep in step.
     *
     * @return array{questions: int, marks: float}
     */
    public function stats(string $html): array
    {
        [$doc, $root] = $this->load($html);
        $questions = 0;
        $marks = 0.0;
        foreach ($this->tables($doc, $root, true) as $groups) {
            foreach ($groups as $group) {
                $row = $group[0];
                if ($this->numberOf($row) === null) {
                    continue;
                }
                $questions++;
                $last = null;
                foreach ($row->childNodes as $child) {
                    if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['td', 'th'], true)) {
                        $last = $child;
                    }
                }
                if ($last && preg_match('/\((\d+(?:\.\d+)?)\)/', $last->textContent, $m)) {
                    $marks += (float) $m[1];
                }
            }
        }

        return ['questions' => $questions, 'marks' => round($marks, 2)];
    }

    /** A cell's first line of text (up to its first <br> or block), spaces collapsed. */
    private function firstLine(DOMElement $cell): string
    {
        $text = '';
        $walk = function (\DOMNode $node) use (&$walk, &$text): bool {
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $tag = strtolower($child->tagName);
                    if ($tag === 'br' || (in_array($tag, ['p', 'div', 'li'], true) && trim($text) !== '')) {
                        if (trim($text) !== '') {
                            return true;
                        }
                        continue;
                    }
                    if ($walk($child)) {
                        return true;
                    }
                } else {
                    $text .= $child->textContent;
                }
            }

            return false;
        };
        $walk($cell);

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /** Independent sets → one paper, a div.coe-paper-set per set. @param list<string> $sets cleaned */
    public function combine(array $sets): string
    {
        $out = '';
        foreach (array_values($sets) as $k => $html) {
            $out .= $this->wrap($k, $html);
        }

        return $out;
    }

    /** Back from combine(): each set's own paper, or null when the paper holds no sets. @return list<string>|null */
    public function split(string $html): ?array
    {
        [$doc, $root] = $this->load($html);
        $sets = [];
        foreach ($root->childNodes as $node) {
            if (! $node instanceof DOMElement || ! $this->hasClass($node, self::SET_CLASS)) {
                continue;
            }
            $inner = '';
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && $this->hasClass($child, self::LABEL_CLASS)) {
                    continue;
                }
                $inner .= $doc->saveHTML($child);
            }
            $sets[] = $inner;
        }

        return $sets === [] ? null : $sets;
    }

    private function wrap(int $index, string $html): string
    {
        $letter = self::letter($index);

        return '<div class="'.self::SET_CLASS.'"><p class="'.self::LABEL_CLASS.'">Set '.$letter.' / सेट '.$letter.'</p>'.$html.'</div>';
    }

    /** The master with each question table's questions in $order, numbered again from the table's first number. */
    private function reorder(string $html, array $order, bool $keepLinked): string
    {
        [$doc, $root] = $this->load($html);
        foreach ($this->tables($doc, $root, $keepLinked) as $t => $groups) {
            $perm = $order[$t] ?? null;
            if (! is_array($perm) || count($perm) !== count($groups) || count($groups) < 2) {
                continue;               // does not fit (the paper changed): this table keeps the master order
            }
            // The numbers as the master has them, handed out again top to bottom.
            $numbers = [];
            foreach ($groups as $group) {
                if ($this->numberOf($group[0]) !== null) {
                    $numbers[] = $this->numberOf($group[0]);
                }
            }
            $parent = $groups[0][0]->parentNode;
            foreach ($groups as $group) {
                foreach ($group as $row) {
                    $row->parentNode->removeChild($row);
                }
            }
            $n = 0;
            foreach ($perm as $index) {
                $group = $groups[(int) $index] ?? [];
                if ($group !== [] && $this->numberOf($group[0]) !== null && isset($numbers[$n])) {
                    $this->renumber($group[0], $numbers[$n++]);
                }
                foreach ($group as $row) {
                    $parent->appendChild($row);
                }
            }
        }

        return $this->html($doc, $root);
    }

    /**
     * Each question table's questions: a list per table of groups, a group being the rows
     * that move together.
     *
     * @return list<list<list<DOMElement>>>
     */
    private function tables(DOMDocument $doc, DOMElement $root, bool $keepLinked): array
    {
        $xpath = new DOMXPath($doc);
        $tables = [];
        foreach ($xpath->query('.//table[contains(concat(" ", normalize-space(@class), " "), " coe-paper-questions ")]', $root) as $table) {
            $groups = [];
            // The table's own rows, not those of a table inside a cell.
            foreach ($xpath->query('./tr | ./tbody/tr | ./thead/tr | ./tfoot/tr', $table) as $row) {
                if ($this->numberOf($row) !== null || $groups === [] || ! $keepLinked) {
                    $groups[] = [$row];
                } else {
                    $groups[count($groups) - 1][] = $row;
                }
            }
            $tables[] = $groups;
        }

        return $tables;
    }

    /** The question number in the row's first cell ("3." → 3), or null for a row without one. */
    private function numberOf(DOMElement $row): ?int
    {
        $cell = $this->firstCell($row);
        $text = $cell ? trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $cell->textContent)) : '';

        return preg_match('/^(\d+)\s*[.)]?$/', $text, $m) ? (int) $m[1] : null;
    }

    private function renumber(DOMElement $row, int $number): void
    {
        $cell = $this->firstCell($row);
        $xpath = new DOMXPath($row->ownerDocument);
        foreach ($xpath->query('.//text()', $cell) as $text) {
            if (preg_match('/\d+/', $text->nodeValue)) {
                $text->nodeValue = preg_replace('/\d+/', (string) $number, $text->nodeValue, 1);

                return;
            }
        }
    }

    private function firstCell(DOMElement $row): ?DOMElement
    {
        foreach ($row->childNodes as $child) {
            if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['td', 'th'], true)) {
                return $child;
            }
        }

        return null;
    }

    private function hasClass(DOMElement $node, string $class): bool
    {
        return in_array($class, preg_split('/\s+/', trim($node->getAttribute('class'))), true);
    }

    /** @return array{0: DOMDocument, 1: DOMElement} */
    private function load(string $html): array
    {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // As PaperHtmlSanitizer: the prolog makes libxml read it as UTF-8 (Hindi included).
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="qp-sets-root">'.$html.'</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return [$doc, $doc->getElementById('qp-sets-root') ?? $doc->createElement('div')];
    }

    private function html(DOMDocument $doc, DOMElement $root): string
    {
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }
}
