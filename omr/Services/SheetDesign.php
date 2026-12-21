<?php

namespace Omr\Services;

/**
 * Builds a fully configurable OMR sheet as SVG (A4, 794 × 1123 units) and,
 * from the same drawing, the bubble template the reader uses.
 * Because both come from one function, every printed design is readable.
 */
class SheetDesign
{
    public const W = 794;
    public const H = 1123;
    private const L = 36;
    private const R = 758;
    private const BOTTOM = 1090;
    // Corner markers sit ~7.5 mm inside the paper edge so every printer prints them,
    // and the whole layout is scaled slightly into the area between them.
    private const MARK = 14;
    // current layout: markers 7.5 mm in, content scaled 94 %
    private const CURRENT = ['tl' => [35, 35], 'br' => [759, 1088], 'scale' => 0.94];
    // first layout (sheets printed before 19 Nov 2026): markers 3 mm in, no scaling
    private const LEGACY = ['tl' => [19, 19], 'br' => [775, 1104], 'scale' => 1.0];

    private array $geo = self::CURRENT;

    // Sheet version mark: a strip of small squares on the top marker line, between the two top
    // corner markers (outside the scaled layout): a dark start cell, VERSION_BITS bits of
    // version(), a dark stop cell. Printed on every custom sheet; the reader checks it on upload, so
    // only sheets printed from the exam's current design (text and logo included) are accepted.
    public const VERSION_BITS = 14;
    private const VERSION_CELL = 9;
    private const VERSION_STEP = 13;
    private const OPTIONS = ['A', 'B', 'C', 'D'];

    private array $o = [];
    private array $d = [];
    private string $accent = '#1E3A6E';

    public static function defaults(): array
    {
        return [
            'questions' => 150,
            'accent' => '#1E3A6E',
            'logo' => true, 'logo_line1' => 'LBSNAA', 'logo_line2' => 'MUSSOORIE',
            'header_hindi' => 'लाल बहादुर शास्त्री राष्ट्रीय प्रशासन अकादमी',
            'header_line1' => 'LAL BAHADUR SHASTRI NATIONAL ACADEMY',
            'header_line2' => 'OF ADMINISTRATION',
            'title' => 'OMR ANSWER SHEET',
            'subtitle' => '',
            'sheet_no' => true, 'sheet_no_boxes' => 7, 'course_text' => '',
            'roll_digits' => 10,
            'roll_prefixes' => '',          // e.g. "FC,PH": course letters chosen by bubble before the digits
            'ot' => false, 'ot_letters' => 'A,B,C,D,E,F,G,H,I,J', 'ot_digits' => 2,
            'instructions' => true,
            'instructions_text' => "Use only a blue or black ballpoint pen.\nDarken the chosen circle completely and firmly.\nDo not fold, staple, crease or smudge this sheet.\nOnly one answer per question; changes are not allowed.\nIncorrect marking (tick, cross, dot, half-fill) will be rejected.",
            'marking' => true,
            'name' => true, 'name_boxes' => 22,
            'name_bubbles' => false, 'name_letters' => 20,
            'date' => true,
            'community' => true,
            'centre' => true, 'centre_boxes' => 5,
            'series' => true, 'series_labels' => 'A,B,C,D',
            'custom' => [
                ['label' => '', 'boxes' => 10], ['label' => '', 'boxes' => 10],
                ['label' => '', 'boxes' => 10], ['label' => '', 'boxes' => 10],
            ],
            'sig_candidate' => true, 'score_table' => true, 'sig_invigilator' => true,
            'footer' => 'Practice sheet for training use · Not an official examination document',
        ];
    }

    /**
     * Version of what a design prints: every design field (text, colour, boxes, layout) and the logo
     * picture when the logo box is on. Any saved change gives another number (VERSION_BITS bits).
     */
    public static function version(array $design, ?string $logo = null): int
    {
        // keys sorted at every level: a JSON column gives nested keys back in its own order
        $sort = function (array $a) use (&$sort): array {
            if (array_keys($a) !== range(0, count($a) - 1)) {
                ksort($a);
            }

            return array_map(fn ($v) => is_array($v) ? $sort($v) : $v, $a);
        };
        $d = $sort(array_merge(self::defaults(), $design));

        return crc32(json_encode([$d, ! empty($d['logo']) && $logo !== null ? md5($logo) : null], JSON_UNESCAPED_UNICODE))
            & ((1 << self::VERSION_BITS) - 1);
    }

    private const LOGO_PATH = 'omr-logo/logo';

    /** The logo printed in the top-left box of every custom sheet (one for all exams), as a data URI. */
    public static function logoData(): ?string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk(config('omr.disk'));
        foreach (['png' => 'image/png', 'jpg' => 'image/jpeg'] as $ext => $mime) {
            if ($disk->exists(self::LOGO_PATH.'.'.$ext)) {
                return 'data:'.$mime.';base64,'.base64_encode($disk->get(self::LOGO_PATH.'.'.$ext));
            }
        }

        return null;
    }

    /** Centres of the version mark's cells, in page units: start, bits (high first), stop. */
    private function versionCells(): array
    {
        $n = self::VERSION_BITS + 2;
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = [397 + ($i - ($n - 1) / 2) * self::VERSION_STEP, $this->geo['tl'][1]];
        }

        return $out;
    }

    /** Starting point for a brand-new design (LBSNAA roll pattern FC101001, OT code A01). */
    public static function newDefaults(): array
    {
        return array_merge(self::defaults(), [
            'roll_digits' => 6,
            'roll_prefixes' => 'FC,PH',
            'ot' => true,
            'ot_letters' => implode(',', range('A', 'Z')),
            'sheet_no' => false,
            'community' => false,
            'centre' => false,
            'footer' => '',
        ]);
    }

    /** Cleans form input. Checkboxes that are not sent count as off. */
    public static function normalize(array $in): array
    {
        $def = self::defaults();
        $bool = ['logo', 'sheet_no', 'instructions', 'marking', 'name', 'name_bubbles', 'date', 'community', 'centre', 'series', 'ot',
            'sig_candidate', 'score_table', 'sig_invigilator'];
        $text = ['logo_line1' => 12, 'logo_line2' => 20, 'header_hindi' => 80, 'header_line1' => 60, 'header_line2' => 60,
            'title' => 30, 'subtitle' => 90, 'course_text' => 22, 'footer' => 110, 'roll_prefixes' => 120, 'ot_letters' => 120, 'series_labels' => 60];
        $int = ['questions' => [1, 200], 'sheet_no_boxes' => [1, 9], 'roll_digits' => [0, 12], 'name_boxes' => [8, 26], 'centre_boxes' => [1, 8], 'name_letters' => [8, 26], 'ot_digits' => [1, 4]];

        $d = $def;
        foreach ($bool as $k) {
            $d[$k] = ! empty($in[$k]);
        }
        foreach ($text as $k => $max) {
            $d[$k] = mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        }
        foreach ($int as $k => [$lo, $hi]) {
            $d[$k] = max($lo, min($hi, (int) ($in[$k] ?? $def[$k])));
        }
        foreach (['roll_prefixes', 'ot_letters'] as $k) {
            $list = array_values(array_unique(array_filter(array_map(fn ($x) => substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($x)), 0, 3), explode(',', $d[$k])))));
            $d[$k] = implode(',', array_slice($list, 0, 26));
        }
        // booklet series: single letters or digits, up to 12 (A,B,C,D,E,F …)
        $ser = array_values(array_unique(array_filter(array_map(fn ($x) => substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($x)), 0, 1), explode(',', $d['series_labels'])))));
        $d['series_labels'] = implode(',', array_slice($ser ?: ['A', 'B', 'C', 'D'], 0, 12));
        $d['accent'] = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($in['accent'] ?? '')) ? $in['accent'] : $def['accent'];
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($in['instructions_text'] ?? '')))));
        $d['instructions_text'] = implode("\n", array_slice(array_map(fn ($l) => mb_substr($l, 0, 90), $lines), 0, 7));
        $d['custom'] = [];
        for ($i = 0; $i < 4; $i++) {
            $c = $in['custom'][$i] ?? [];
            $d['custom'][] = [
                'label' => mb_substr(trim((string) ($c['label'] ?? '')), 0, 24),
                'boxes' => max(1, min(14, (int) ($c['boxes'] ?? 10))),
            ];
        }

        return $d;
    }

    /**
     * @param  array  $opt  interactive (clickable answer bubbles), key ([q => 'A']), subtitle (override line)
     * @return array{svg:string, template:array, capacity:int, questions:int, warnings:array}
     */
    public function build(array $design, array $opt = []): array
    {
        $this->geo = ! empty($opt['legacy']) ? self::LEGACY : self::CURRENT;
        $this->d = $d = array_merge(self::defaults(), $design);
        $this->accent = $d['accent'];
        $this->o = [];
        $tpl = ['questions' => [], 'roll' => [], 'series' => [], 'name' => [], 'name_box' => null, 'codes' => []];
        $warnings = [];


        // ---------- header ----------
        $top = 32;
        $x0 = self::L;
        $x1 = self::R;
        if ($d['logo']) {
            $this->rect(36, $top, 118, 92, 2);
            if (! empty($opt['logo'])) {
                // uploaded logo picture; the second line (e.g. MUSSOORIE) is printed under it if given
                $ih = $d['logo_line2'] !== '' ? 66 : 82;
                $this->o[] = sprintf('<image href="%s" x="41" y="%d" width="108" height="%d" preserveAspectRatio="xMidYMid meet"/>',
                    $this->e($opt['logo']), $top + 5, $ih);
                $this->text(95, $top + 84, $d['logo_line2'], 8.5, 600, 'middle', $this->accent, 106, 1.2);
            } else {
                $this->text(95, $top + 48, $d['logo_line1'], 24, 700, 'middle', $this->accent, 106, 1);
                $this->text(95, $top + 63, $d['logo_line2'], 8.5, 600, 'middle', $this->accent, 106, 1.2);
            }
            $x0 = 36 + 118 + 12;
        }
        if ($d['sheet_no']) {
            $this->rect(622, $top, 136, 92, 1.5);
            $this->bar(622, $top, 136, 16, 'SHEET NO.');
            $n = $d['sheet_no_boxes'];
            $sx = 622 + (136 - ($n * 17 - 2)) / 2;
            for ($i = 0; $i < $n; $i++) {
                $this->rect($sx + $i * 17, $top + 30, 15, 20, 1);
            }
            $this->line(622, $top + 74, 758, $top + 74, 1);
            $course = $d['course_text'] !== '' ? $d['course_text'] : '______________';
            $this->text(627, $top + 86, 'Batch / Course: '.$course, 8.5, 600, 'start', $this->accent, 126);
            $x1 = 622 - 12;
        }
        $cx = ($x0 + $x1) / 2;
        $mw = $x1 - $x0;
        $this->text($cx, $top + 15, $d['header_hindi'], 12.5, 600, 'middle', $this->accent, $mw, 0, "'Noto Sans Devanagari', 'Montserrat', sans-serif");
        $this->text($cx, $top + 34, $d['header_line1'], 15, 700, 'middle', $this->accent, $mw);
        if ($d['header_line2'] !== '') {
            $this->text($cx, $top + 51, $d['header_line2'], 15, 700, 'middle', $this->accent, $mw);
        }
        if ($d['title'] !== '') {
            $tw = min($mw, $this->est($d['title'], 11.5, 2) + 30);
            $this->o[] = sprintf('<rect x="%.1f" y="%d" width="%.1f" height="20" fill="%s"/>', $cx - $tw / 2, $top + 58, $tw, $this->accent);
            $this->text($cx, $top + 72, $d['title'], 11.5, 700, 'middle', '#fff', $tw - 10, 2);
        }
        $sub = $opt['subtitle'] ?? ($d['subtitle'] !== '' ? $d['subtitle'] : null);
        $nQ = $d['questions'];
        $sub ??= $nQ.' QUESTIONS · FOUR OPTIONS (A–D)';
        $this->text($cx, $top + 90, mb_strtoupper($sub), 9, 600, 'middle', $this->accent, $mw, 0.5);

        // ---------- information area ----------
        $y0 = 133;
        $rollH = 0;
        $rx = self::L;
        $prefixes = $d['roll_prefixes'] !== '' ? explode(',', $d['roll_prefixes']) : [];
        $otLetters = $d['ot'] ? explode(',', $d['ot_letters'] ?: 'A,B,C,D,E,F,G,H,I,J') : [];
        if ($prefixes || $d['ot']) {
            // LBSNAA codes: course letters + digits (FC101001) and OT code (A01)
            $rows = max(10, $this->letterRows(count($prefixes)), $this->letterRows(count($otLetters)));
            $rollH = 17 + 6 + 17 + 8 + $rows * 17 + 6;
            $px = 36;
            if ($d['roll_digits'] > 0 || $prefixes) {
                [$w, $code] = $this->codePanel($px, $y0, $rollH, 'ROLL NUMBER', $prefixes, $d['roll_digits'], 150, $rows);
                $tpl['codes']['roll'] = $code;
                $px += $w + 9;
            }
            if ($d['ot']) {
                [$w, $code] = $this->codePanel($px, $y0, $rollH, 'OT CODE', $otLetters, $d['ot_digits'], 92, $rows);
                $tpl['codes']['ot'] = $code;
                $px += $w + 9;
            }
            $rx = $px;
        } elseif ($d['roll_digits'] > 0) {
            $n = $d['roll_digits'];
            $pw = max(150, $n * 17 + 16);
            $rollH = 226;
            $this->rect(36, $y0, $pw, $rollH, 1.5);
            $this->bar(36, $y0, $pw, 17, "ROLL NUMBER ({$n}-DIGIT)");
            $sx = 36 + ($pw - ($n * 17 - 2)) / 2;
            for ($i = 0; $i < $n; $i++) {
                $this->rect($sx + $i * 17, $y0 + 23, 15, 17, 1);
                $col = [];
                for ($k = 0; $k < 10; $k++) {
                    $bx = $sx + 7.5 + $i * 17;
                    $by = $y0 + 56 + $k * 17;
                    $this->bubble($bx, $by, 7.5, (string) $k, 8.5);
                    $col[] = $this->uv($bx, $by);
                }
                $tpl['roll'][] = $col;
            }
            $rx = 36 + $pw + 9;
        }
        $rw = self::R - $rx;
        $yr = $y0;

        // row A: instructions + marking method
        $lines = $d['instructions'] ? array_values(array_filter(explode("\n", $d['instructions_text']))) : [];
        $ih = $d['instructions'] ? 26 + count($lines) * 13.5 + 4 : 0;
        $hA = max($ih, $d['marking'] ? 96 : 0);
        if ($hA > 0) {
            if ($d['instructions']) {
                $iw = $rw - ($d['marking'] ? 166 : 0);
                $this->rect($rx, $yr, $iw, $hA, 1.5);
                $this->text($rx + 9, $yr + 17, 'INSTRUCTIONS TO CANDIDATES', 10, 700, 'start', $this->accent, $iw - 18, 0.4);
                foreach ($lines as $i => $l) {
                    $this->text($rx + 9, $yr + 32 + $i * 13.5, ($i + 1).'. '.$l, 9.3, 500, 'start', '#1A1A1A', $iw - 18);
                }
            }
            if ($d['marking']) {
                $mx = self::R - 158;
                $this->rect($mx, $yr, 158, $hA, 1.5);
                $this->text($mx + 8, $yr + 17, 'MARKING METHOD', 9.5, 700, 'start', $this->accent, 140, 0.4);
                $this->text($mx + 8, $yr + 32, 'Correct', 8.5, 600, 'start', '#1A1A1A');
                foreach (['a', 'b', 'c', 'd'] as $i => $l) {
                    $i === 1 ? $this->o[] = sprintf('<circle cx="%.1f" cy="%.1f" r="7.5" fill="#111"/>', $mx + 15 + $i * 20, $yr + 46)
                        : $this->bubble($mx + 15 + $i * 20, $yr + 46, 7.5, $l, 8.5);
                }
                $this->text($mx + 8, $yr + 66, 'Wrong', 8.5, 600, 'start', '#1A1A1A');
                $wy = $yr + 80;
                foreach (['✓', '✕', '•', ''] as $i => $sym) {
                    $bx = $mx + 15 + $i * 20;
                    $this->o[] = sprintf('<circle cx="%.1f" cy="%.1f" r="7.5" fill="#fff" stroke="%s" stroke-width="1"/>', $bx, $wy, $this->accent);
                    if ($sym === '') {
                        $this->o[] = sprintf('<path d="M %.1f %.1f A 7 7 0 0 0 %.1f %.1f Z" fill="#111"/>', $bx, $wy - 7, $bx, $wy + 7);
                    } else {
                        $this->text($bx, $wy + 3.5, $sym, 10, 700, 'middle', '#111');
                    }
                }
            }
            $yr += $hA + 8;
        }

        // row B: name + date
        $nameBoxes = $d['name'] && ! $d['name_bubbles'];
        if ($nameBoxes || $d['date']) {
            $h = 48;
            if ($nameBoxes) {
                $nw = $rw - ($d['date'] ? 166 : 0);
                $this->rect($rx, $yr, $nw, $h, 1.5);
                $this->bar($rx, $yr, $nw, 16, 'CANDIDATE NAME (IN CAPITAL LETTERS)', 'start');
                $n = $d['name_boxes'];
                $st = min(15, ($nw - 14) / $n);
                $sx = $rx + ($nw - ($n * $st - 1)) / 2;
                for ($i = 0; $i < $n; $i++) {
                    $this->rect($sx + $i * $st, $yr + 23, $st - 1, 18, 1);
                }
                // the whole panel below its title bar, so the crop never cuts letters off
                $tpl['name_box'] = [$this->uv($rx + 1, $yr + 18), $this->uv($rx + $nw - 1, $yr + $h - 1)];
            }
            if ($d['date']) {
                $dx = self::R - 158;
                $this->rect($dx, $yr, 158, $h, 1.5);
                $this->bar($dx, $yr, 158, 16, 'DATE OF EXAM (DD/MM/YYYY)', 'start');
                $x = $dx + 14;
                $chars = isset($opt['exam_date']) ? str_split(preg_replace('/\D/', '', $opt['exam_date'])) : [];
                $ci = 0;
                foreach ([2, 2, 4] as $gi => $cnt) {
                    for ($i = 0; $i < $cnt; $i++) {
                        $this->rect($x, $yr + 23, 13, 18, 1);
                        if (isset($chars[$ci])) {
                            $this->text($x + 6.5, $yr + 36.5, $chars[$ci], 11, 700, 'middle', '#111');
                        }
                        $ci++;
                        $x += 14;
                    }
                    if ($gi < 2) {
                        $this->text($x + 3, $yr + 37, '/', 11, 700, 'middle', $this->accent);
                        $x += 7;
                    }
                }
            }
            $yr += $h + 8;
        }

        // row C: small cards
        $cards = [];
        if ($d['community']) {
            $cards[] = ['type' => 'community', 'min' => 190, 'label' => 'COMMUNITY'];
        }
        if ($d['centre']) {
            $cards[] = ['type' => 'boxes', 'min' => max(130, $d['centre_boxes'] * 18 + 24), 'label' => 'TEST CENTRE CODE', 'n' => $d['centre_boxes'], 'bw' => 16, 'bh' => 20];
        }
        $seriesLabels = explode(',', $d['series_labels'] ?: 'A,B,C,D');
        if ($d['series']) {
            $cards[] = ['type' => 'series', 'min' => max(130, count($seriesLabels) * 24 + 24), 'label' => 'BOOKLET SERIES'];
        }
        foreach ($d['custom'] as $c) {
            if ($c['label'] !== '') {
                $cards[] = ['type' => 'boxes', 'min' => max($this->est(mb_strtoupper($c['label']), 9, 0.8) + 24, $c['boxes'] * 16 + 20), 'label' => mb_strtoupper($c['label']), 'n' => $c['boxes'], 'bw' => 14, 'bh' => 18];
            }
        }
        $row = [];
        $rowsC = [];
        $used = 0;
        foreach ($cards as $c) {
            $need = $c['min'] + ($row ? 8 : 0);
            if ($row && $used + $need > $rw) {
                $rowsC[] = $row;
                $row = [];
                $used = 0;
                $need = $c['min'];
            }
            $row[] = $c;
            $used += $need;
        }
        if ($row) {
            $rowsC[] = $row;
        }
        foreach ($rowsC as $rowCards) {
            $h = 52;
            $sum = array_sum(array_column($rowCards, 'min')) + 8 * (count($rowCards) - 1);
            $extra = max(0, ($rw - $sum) / count($rowCards));
            $x = $rx;
            foreach ($rowCards as $c) {
                $w = min($rw, $c['min'] + $extra);
                $this->rect($x, $yr, $w, $h, 1.5);
                $this->bar($x, $yr, $w, 16, $c['label']);
                if ($c['type'] === 'community') {
                    foreach (['GEN', 'EWS', 'OBC', 'SC', 'ST'] as $i => $l) {
                        $bx = $x + $w * ($i + 0.5) / 5;
                        $this->text($bx, $yr + 28, $l, 7.5, 700, 'middle', $this->accent);
                        $this->o[] = sprintf('<circle cx="%.1f" cy="%.1f" r="7" fill="#fff" stroke="%s" stroke-width="1"/>', $bx, $yr + 41, $this->accent);
                    }
                } elseif ($c['type'] === 'series') {
                    foreach ($seriesLabels as $i => $l) {
                        $bx = $x + $w / 2 + ($i - (count($seriesLabels) - 1) / 2) * 24;
                        $by = $yr + 35;
                        if (($opt['series_fill'] ?? '') === $l) {
                            $this->o[] = sprintf('<circle cx="%.1f" cy="%.1f" r="7.6" fill="#111"/>', $bx, $by);
                        } else {
                            $this->bubble($bx, $by, 8, $l, 9);
                        }
                        $tpl['series'][] = $this->uv($bx, $by);
                    }
                } else {
                    $n = $c['n'];
                    $st = min($c['bw'] + 2, ($w - 12) / $n);
                    $sx = $x + ($w - ($n * $st - 2)) / 2;
                    for ($i = 0; $i < $n; $i++) {
                        $this->rect($sx + $i * $st, $yr + 23, $st - 2, $c['bh'], 1);
                    }
                }
                $x += $w + 8;
            }
            $yr += $h + 8;
        }
        $rightH = max(0, $yr - 8 - $y0);
        $infoH = max($rollH, $rightH);

        // optional: name written in boxes AND darkened letter by letter (read by the scanner)
        if ($d['name_bubbles']) {
            $gy = $y0 + $infoH + ($infoH > 0 ? 10 : 0);
            $n = $d['name_letters'];
            $st = min(26, 690 / $n);
            $gw = 722;
            $gh = 52 + 26 * 13.5 + 4;
            $this->rect(36, $gy, $gw, $gh, 1.5);
            $this->bar(36, $gy, $gw, 17, 'CANDIDATE NAME — WRITE ONE LETTER IN EACH BOX, THEN DARKEN THE SAME LETTER BELOW (LEAVE A COLUMN EMPTY FOR A SPACE)');
            $sx = 36 + ($gw - ($n * $st)) / 2;
            for ($i = 0; $i < $n; $i++) {
                $cx = $sx + $st / 2 + $i * $st;
                $this->rect($cx - 7.5, $gy + 23, 15, 18, 1);
                $col = [];
                foreach (range('A', 'Z') as $k => $letter) {
                    $by = $gy + 52 + $k * 13.5;
                    $this->bubble($cx, $by, 5.8, $letter, 6.5);
                    $col[] = $this->uv($cx, $by);
                }
                $tpl['name'][] = $col;
            }
            $tpl['name_box'] = [$this->uv($sx - 3, $gy + 20), $this->uv($sx + $n * $st + 3, $gy + 44)];
            $infoH += ($infoH > 0 ? 10 : 0) + $gh;
        }

        // ---------- answers ----------
        $aTop = $infoH > 0 ? $y0 + $infoH + 10 : $y0;
        $sigOn = $d['sig_candidate'] || $d['score_table'] || $d['sig_invigilator'];
        $noteH = $d['footer'] !== '' ? 14 : 0;
        $sigH = $sigOn ? 86 : 0;
        $aBottom = self::BOTTOM - $noteH - ($sigOn ? $sigH + 10 : 0);
        $rTop = $aTop + 18 + 6 + 13 + 4;
        $rowY = fn (int $k) => $rTop + 8.5 + $k * 17 + intdiv($k, 5) * 6;
        $maxRows = 0;
        while ($rowY($maxRows) + 8.5 + 6 <= $aBottom) {
            $maxRows++;
        }
        $capacity = $maxRows * 5;
        $N = min($nQ, $capacity);
        if ($nQ > $capacity) {
            $warnings[] = "Only {$capacity} questions fit with the boxes switched on. Turn some boxes off or reduce the questions.";
        }

        if ($N > 0) {
            // rows in whole blocks of 5 where possible, spread over up to 5 columns, never more rows than fit
            $rows = min($maxRows, 5 * (int) ceil(ceil($N / 5) / 5));
            $cols = (int) ceil($N / max(1, $rows));
            if ($cols > 5) {
                $cols = 5;
                $rows = min($maxRows, (int) ceil($N / 5));
            }
            $rows = (int) ceil($N / $cols);
            $colW = 706 / 5;
            $gx = self::L + 8 + (706 - $cols * $colW) / 2;
            $blockH = ($rTop - $aTop) + ($rowY($rows - 1) + 8.5 - $rTop) + 8;
            $this->rect(36, $aTop, 722, $blockH, 1.5);
            $this->bar(36, $aTop, 722, 18, 'ANSWERS — DARKEN ONE CIRCLE PER QUESTION');
            for ($c = 0; $c < $cols; $c++) {
                $x0c = $gx + $c * $colW;
                $first = $c * $rows + 1;
                $last = min($N, ($c + 1) * $rows);
                if ($first > $last) {
                    continue;
                }
                $hy = $aTop + 18 + 6 + 10;
                $this->text($x0c + 28, $hy, 'Q.', 8.5, 700, 'end', $this->accent);
                foreach (['a', 'b', 'c', 'd'] as $i => $l) {
                    $this->text($x0c + 40 + $i * 19, $hy, $l, 8.5, 700, 'middle', $this->accent);
                }
                for ($g = 0; $g * 5 < ($last - $first + 1); $g++) {
                    if ($g % 2 === 1) {
                        $cnt = min(5, $last - $first + 1 - $g * 5);
                        $this->o[] = sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="%s" fill-opacity="0.09"/>',
                            $x0c + 4, $rowY($g * 5) - 9.5, $colW - 12, $cnt * 17 + 2, $this->accent);
                    }
                }
                for ($q = $first; $q <= $last; $q++) {
                    $k = $q - $first;
                    $y = $rowY($k);
                    $this->text($x0c + 28, $y + 3.5, (string) $q, 10, 700, 'end', '#111');
                    $tpl['questions'][$q] = [];
                    foreach (self::OPTIONS as $i => $opt1) {
                        $bx = $x0c + 40 + $i * 19;
                        $tpl['questions'][$q][] = $this->uv($bx, $y);
                        $filled = ($opt['key'][$q] ?? '') === $opt1;
                        if (! empty($opt['interactive'])) {
                            $this->o[] = sprintf('<g class="kb%s" data-q="%d" data-o="%s" tabindex="0" role="button" aria-label="Question %d option %s">',
                                $filled ? ' on' : '', $q, $opt1, $q, strtolower($opt1));
                        }
                        if ($filled && empty($opt['interactive'])) {
                            $this->o[] = sprintf('<circle cx="%.1f" cy="%.1f" r="6.6" fill="#111"/>', $bx, $y);
                        } else {
                            $this->bubble($bx, $y, 7, strtolower($opt1), 8);
                        }
                        if (! empty($opt['interactive'])) {
                            $this->o[] = sprintf('<circle class="fillc" cx="%.1f" cy="%.1f" r="6.6"/></g>', $bx, $y);
                        }
                    }
                }
            }
        }

        // ---------- footer ----------
        if ($sigOn) {
            $sy = self::BOTTOM - $noteH - $sigH;
            $items = [];
            if ($d['sig_candidate']) {
                $items[] = 'cand';
            }
            if ($d['score_table']) {
                $items[] = 'score';
            }
            if ($d['sig_invigilator']) {
                $items[] = 'inv';
            }
            $fixed = $d['score_table'] ? 262 : 0;
            $flex = count($items) - ($d['score_table'] ? 1 : 0);
            $fw = $flex ? (722 - $fixed - 10 * (count($items) - 1)) / $flex : 0;
            $x = 36;
            foreach ($items as $it) {
                $w = $it === 'score' ? ($flex ? 262 : 722) : $fw;
                $this->rect($x, $sy, $w, $sigH, 1.5);
                if ($it === 'score') {
                    $this->bar($x, $sy, $w, 18, 'FOR OFFICE USE · SCORE EVALUATION');
                    foreach (['Total correct', 'Total incorrect', 'Total score', 'Percentage (%)'] as $i => $l) {
                        $ly = $sy + 18 + $i * 17;
                        if ($i > 0) {
                            $this->line($x, $ly, $x + $w, $ly, 1);
                        }
                        $this->text($x + 8, $ly + 12, $l, 8.5, 700, 'start', '#111');
                    }
                    $this->line($x + $w - 80, $sy + 18, $x + $w - 80, $sy + $sigH, 1);
                } else {
                    $this->o[] = sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="1" stroke-dasharray="3 2"/>', $x + 12, $sy + 62, $x + $w - 12, $sy + 62, $this->accent);
                    $this->text($x + $w / 2, $sy + 76, $it === 'cand' ? 'CANDIDATE’S SIGNATURE' : 'INVIGILATOR’S SIGNATURE', 9.5, 700, 'middle', $this->accent, $w - 20, 0.6);
                }
                $x += $w + 10;
            }
        }
        if ($noteH) {
            $this->text(397, self::BOTTOM - 2, $d['footer'], 8.5, 500, 'middle', '#4A4A4A', 600);
        }

        // page, corner markers (outside the scaled layout) and the layout itself
        $page = '<rect x="0" y="0" width="794" height="1123" fill="#fff"/>';
        $h = self::MARK / 2;
        foreach ([[$this->geo['tl'][0], $this->geo['tl'][1]], [$this->geo['br'][0], $this->geo['tl'][1]], [$this->geo['tl'][0], $this->geo['br'][1]], [$this->geo['br'][0], $this->geo['br'][1]]] as [$mx, $my]) {
            $page .= sprintf('<rect x="%.1f" y="%.1f" width="%d" height="%d" fill="#111"/>', $mx - $h, $my - $h, self::MARK, self::MARK);
        }
        // sheet version mark (current print geometry only; sheets printed before it have none)
        $cells = $this->geo === self::CURRENT ? $this->versionCells() : [];
        if ($cells && isset($opt['version'])) {
            $page .= '<g data-omr-version="'.(int) $opt['version'].'">';
            $last = count($cells) - 1;
            foreach ($cells as $i => [$vx, $vy]) {
                $on = $i === 0 || $i === $last || (((int) $opt['version'] >> (self::VERSION_BITS - $i)) & 1);
                if ($on) {
                    $page .= sprintf('<rect x="%.1f" y="%.1f" width="%d" height="%d" fill="#111"/>',
                        $vx - self::VERSION_CELL / 2, $vy - self::VERSION_CELL / 2, self::VERSION_CELL, self::VERSION_CELL);
                }
            }
            $page .= '</g>';
        }
        [$tx, $ty] = $this->offset();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 794 1123" class="omr-svg" '
            .'font-family="Montserrat, \'Noto Sans Devanagari\', Arial, sans-serif">'.$page
            .sprintf('<g transform="translate(%.3f %.3f) scale(%s)">', $tx, $ty, $this->geo['scale']).implode('', $this->o).'</g></svg>';

        $wd = $this->geo['br'][0] - $this->geo['tl'][0];
        $template = [
            'name' => 'Custom sheet',
            'generated' => true,
            'reference' => ['marker_rel_width' => round(14 / 794, 5)],
            'bubble_diameter' => ['answer' => round(14 * $this->geo['scale'] / $wd, 5), 'roll' => round(15 * $this->geo['scale'] / $wd, 5), 'series' => round(16 * $this->geo['scale'] / $wd, 5), 'name' => round(11.6 * $this->geo['scale'] / $wd, 5), 'code_prefix' => round(16 * $this->geo['scale'] / $wd, 5)],
            'options' => self::OPTIONS,
            'questions' => array_map(fn ($b) => $b, $tpl['questions']),
            'roll' => $tpl['roll'],
            'name_grid' => $tpl['name'],
            'codes' => $tpl['codes'],
            'series_labels' => $d['series'] ? $seriesLabels : [],
            'name_box' => $tpl['name_box'],
            'series' => $tpl['series'],
            // where the version mark is printed (read by OmrEngine::readVersion)
            'version_mark' => $cells ? [
                'bits' => self::VERSION_BITS,
                'diameter' => round(self::VERSION_CELL / $wd, 5),
                'cells' => array_map(fn ($c) => [
                    round(($c[0] - $this->geo['tl'][0]) / $wd, 5),
                    round(($c[1] - $this->geo['tl'][1]) / ($this->geo['br'][1] - $this->geo['tl'][1]), 5),
                ], $cells),
            ] : null,
        ];

        return ['svg' => $svg, 'template' => $template, 'capacity' => $capacity, 'questions' => $N, 'warnings' => $warnings];
    }

    /**
     * A bubble panel for a code: optional letter column (one bubble per allowed letter/course code,
     * or printed text when only one is allowed) followed by digit columns 0–9.
     * @return array{0: float, 1: array} panel width and its reading template
     */
    /** Rows a letter column needs: up to 13 in one column, more are split over two columns. */
    private function letterRows(int $n): int
    {
        if ($n <= 1) {
            return 0;
        }

        return $n <= 13 ? $n : (int) ceil($n / 2);
    }

    /**
     * A bubble panel for a code: optional letter column(s) (one bubble per allowed letter/course code,
     * or printed text when only one is allowed) followed by digit columns 0–9.
     * @return array{0: float, 1: array} panel width and its reading template
     */
    private function codePanel(float $x, float $y, float $h, string $title, array $labels, int $digits, float $minW, int $rows = 10): array
    {
        $choose = count($labels) > 1;
        $fixed = count($labels) === 1 ? $labels[0] : '';
        $lcols = $choose ? (int) ceil(count($labels) / max(1, min($rows, 13))) : 1;
        $prefW = $labels ? ($lcols > 1 ? 22 * $lcols + 2 : 26) : 0;
        $cw = $prefW + ($labels && $digits ? 3 : 0) + max(0, $digits * 17 - 2);
        $pattern = ($labels ? ($choose ? 'X' : $fixed) : '').str_repeat('9', $digits);
        $w = max($minW, $cw + 16, $this->est($title, 9, 0.8) + 18);
        $this->rect($x, $y, $w, $h, 1.5);
        $this->bar($x, $y, $w, 17, $title);
        $this->text($x + $w / 2, $y + 17 + 9.5, 'e.g. '.($choose ? $labels[0] : $fixed).str_pad('1', $digits, '0', STR_PAD_LEFT), 6.8, 600, 'middle', $this->accent, $w - 8);
        $sx = $x + ($w - $cw) / 2;
        $tpl = ['prefix' => $choose ? $labels : [], 'prefix_pts' => [], 'fixed' => $fixed, 'digits' => [], 'pattern' => $pattern];
        $by0 = $y + 17 + 6 + 17 + 8 + 8.5;

        if ($labels) {
            $this->rect($sx, $y + 29, $prefW, 17, 1);
            if ($choose) {
                $perCol = (int) ceil(count($labels) / $lcols);
                foreach ($labels as $k => $l) {
                    $c = intdiv($k, $perCol);
                    $bx = $lcols > 1 ? $sx + 12 + $c * 22 : $sx + $prefW / 2;
                    $by = $by0 + ($k % $perCol) * 17;
                    $this->bubble($bx, $by, 8, $l, strlen($l) > 1 ? 6.3 : 8.5);
                    $tpl['prefix_pts'][] = $this->uv($bx, $by);
                }
            } else {
                $this->text($sx + $prefW / 2, $y + 41.5, $fixed, 10, 700, 'middle', '#111');
            }
            $sx += $prefW + 3;
        }
        for ($i = 0; $i < $digits; $i++) {
            $this->rect($sx + $i * 17, $y + 29, 15, 17, 1);
            $col = [];
            for ($k = 0; $k < 10; $k++) {
                $bx = $sx + 7.5 + $i * 17;
                $by = $by0 + $k * 17;
                $this->bubble($bx, $by, 7.5, (string) $k, 8.5);
                $col[] = $this->uv($bx, $by);
            }
            $tpl['digits'][] = $col;
        }

        return [$w, $tpl];
    }

    // ---------- drawing helpers ----------
    private function offset(): array
    {
        return [397 * (1 - $this->geo['scale']), 561.5 * (1 - $this->geo['scale'])];
    }

    /** Position on the page (after scaling) relative to the corner markers, as the reader expects. */
    private function uv(float $x, float $y): array
    {
        [$tx, $ty] = $this->offset();
        $x = $x * $this->geo['scale'] + $tx;
        $y = $y * $this->geo['scale'] + $ty;

        return [round(($x - $this->geo['tl'][0]) / ($this->geo['br'][0] - $this->geo['tl'][0]), 5), round(($y - $this->geo['tl'][1]) / ($this->geo['br'][1] - $this->geo['tl'][1]), 5)];
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function est(string $s, float $size, float $ls = 0): float
    {
        $w = 0.0;
        foreach (mb_str_split($s) as $ch) {
            $w += match (true) {
                $ch === ' ' => 0.3,
                ctype_upper($ch), ctype_digit($ch) => 0.7,
                ctype_lower($ch) => 0.56,
                strlen($ch) > 1 => 0.75, // Devanagari / symbols
                default => 0.4,
            } * $size + $ls;
        }

        return $w;
    }

    private function text(float $x, float $y, string $s, float $size, int $weight, string $anchor, string $fill, ?float $maxW = null, float $ls = 0, ?string $family = null): void
    {
        if ($s === '') {
            return;
        }
        $fit = ($maxW && $this->est($s, $size, $ls) > $maxW) ? sprintf(' textLength="%.1f" lengthAdjust="spacingAndGlyphs"', $maxW) : '';
        $fam = $family ? ' font-family="'.$this->e($family).'"' : '';
        $this->o[] = sprintf('<text x="%.1f" y="%.1f" font-size="%s" font-weight="%d" text-anchor="%s" fill="%s"%s%s%s>%s</text>',
            $x, $y, $size, $weight, $anchor, $fill, $ls ? ' letter-spacing="'.$ls.'"' : '', $fit, $fam, $this->e($s));
    }

    private function rect(float $x, float $y, float $w, float $h, float $sw): void
    {
        $this->o[] = sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="none" stroke="%s" stroke-width="%s"/>', $x, $y, $w, $h, $this->accent, $sw);
    }

    private function line(float $x1, float $y1, float $x2, float $y2, float $sw): void
    {
        $this->o[] = sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="%s"/>', $x1, $y1, $x2, $y2, $this->accent, $sw);
    }

    private function bar(float $x, float $y, float $w, float $h, string $label, string $anchor = 'middle'): void
    {
        $this->o[] = sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="%s"/>', $x, $y, $w, $h, $this->accent);
        $tx = $anchor === 'middle' ? $x + $w / 2 : $x + 8;
        $this->text($tx, $y + $h / 2 + 3.3, $label, 9, 700, $anchor, '#fff', $w - 14, 0.8);
    }

    private function bubble(float $x, float $y, float $r, string $label, float $size): void
    {
        $this->o[] = sprintf('<circle cx="%.1f" cy="%.1f" r="%.1f" fill="#fff" stroke="%s" stroke-width="1"/>', $x, $y, $r, $this->accent);
        $this->text($x, $y + $size * 0.36, $label, $size, 600, 'middle', $this->accent);
    }
}
