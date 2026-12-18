<?php

namespace Omr\Services;

use RuntimeException;

/**
 * Reads the LBSNAA 150-question OMR sheet from a scanned image.
 *
 * 1. Loads the image, scales it to a working width and converts it to grayscale.
 * 2. Finds the four black corner squares.
 * 3. Maps every bubble from the template (positions relative to the corner squares)
 *    onto the scan, and measures how dark the inside of each bubble is.
 * 4. Decides marked / blank / multiple per question and flags doubtful ones for review.
 */
class OmrEngine
{
    private int $w = 0;
    private int $h = 0;
    private string $gray = '';
    private int $threshold = 128;
    /** fine alignment after the corner marks: [scaleX, scaleY, shiftX, shiftY] around the page centre */
    private array $adj = [1.0, 1.0, 0.0, 0.0];

    public function __construct(
        private array $template,
        private array $config = []
    ) {
        $this->config = array_merge([
            'working_width'   => 1240,   // ~150 dpi for A4
            'mark_threshold'  => 0.45,   // fill ratio that counts as a mark
            'clear_margin'    => 0.30,   // if one mark is this much darker than the next, take it (and flag)
            'review_low'      => 0.33,   // fill between review_low and mark_threshold = doubtful
            'sample_ratio'    => 0.36,   // sample radius as a share of bubble diameter
            'corner_search_x' => 0.14,
            'corner_search_y' => 0.10,
        ], $config);
    }

    public static function fromTemplateFile(string $path, array $config = []): self
    {
        $json = json_decode((string) file_get_contents($path), true);
        if (! is_array($json)) {
            throw new RuntimeException("OMR template not readable: {$path}");
        }

        return new self($json, $config);
    }

    /** @return array{answers: array<int,string>, fills: array<int,array<int,float>>, review: array<int,string>, roll: string, series: string, corners: array, threshold: int} */
    public function process(string $imagePath): array
    {
        $this->load($imagePath);
        $corners = $this->findCorners();
        $this->refine($corners);

        $opts = $this->template['options'];
        $answers = [];
        $fills = [];
        $review = [];

        $dAns = $this->template['bubble_diameter']['answer'];
        foreach ($this->template['questions'] as $qNo => $bubbles) {
            $f = [];
            foreach ($bubbles as $b) {
                $f[] = round($this->fillAt($corners, $b[0], $b[1], $dAns), 3);
            }
            [$value, $note] = $this->decide($f, $opts);
            $answers[(int) $qNo] = $value;
            $fills[(int) $qNo] = $f;
            if ($note) {
                $review[(int) $qNo] = $note;
            }
        }

        $roll = '';
        $rollDetail = [];
        $dRoll = $this->template['bubble_diameter']['roll'];
        foreach ($this->template['roll'] as $col) {
            $f = [];
            foreach ($col as $b) {
                $f[] = $this->fillAt($corners, $b[0], $b[1], $dRoll);
            }
            [$v] = $this->decide($f, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9']);
            $rollDetail[] = $v;
            $roll .= $v === '' ? '?' : (strlen($v) > 1 ? '#' : $v);
        }

        // LBSNAA code panels (roll number with course letters, OT code)
        $codes = [];
        foreach ((array) ($this->template['codes'] ?? []) as $key => $code) {
            $codes[$key] = $this->readCode($corners, $code);
        }
        if (isset($codes['roll'])) {
            $roll = $codes['roll']['value'];
            $rollDetail = $codes['roll']['detail'];
        }

        // name darkened letter by letter (custom sheets with the name grid)
        $name = '';
        $nameDetail = [];
        if (! empty($this->template['name_grid']) && is_array($this->template['name_grid'])) {
            $dName = $this->template['bubble_diameter']['name'] ?? $this->template['bubble_diameter']['roll'];
            foreach ($this->template['name_grid'] as $col) {
                $f = [];
                foreach ($col as $b) {
                    $f[] = $this->fillAt($corners, $b[0], $b[1], $dName);
                }
                [$v] = $this->decide($f, range('A', 'Z'));
                $nameDetail[] = $v;
                $name .= $v === '' ? ' ' : (strlen($v) > 1 ? '?' : $v);
            }
            $name = trim(preg_replace('/\s+/', ' ', $name));
        }

        $f = [];
        $dSer = $this->template['bubble_diameter']['series'];
        [$seriesPoints, $labels] = $this->printedSeries($corners);
        foreach ($seriesPoints as $b) {
            $f[] = $this->fillAt($corners, $b[0], $b[1], $dSer);
        }
        [$series, $seriesNote, $marked] = $this->decide($f, $labels);
        if (count($marked) > 1) {
            $series = '';
        } elseif (! $marked && $f) {
            // light or partly filled bubble: take it only when it is clearly darker than all the others
            $sorted = $f;
            arsort($sorted);
            $keys = array_keys($sorted);
            $next = count($keys) > 1 ? $sorted[$keys[1]] : 0.0;
            if ($sorted[$keys[0]] >= 0.28 && $sorted[$keys[0]] - $next >= 0.15) {
                $series = $labels[$keys[0]];
                $seriesNote = 'faint';
            }
        }
        $seriesFills = [];
        foreach ($f as $i => $v) {
            $seriesFills[$labels[$i] ?? $i] = (int) round($v * 100);
        }

        return [
            'answers'   => $answers,
            'fills'     => $fills,
            'review'    => $review,
            'roll'      => $roll,
            'roll_detail' => $rollDetail,
            'codes'     => $codes,
            'name'      => $name,
            'name_detail' => $nameDetail,
            'name_crop' => ! empty($this->template['name_box']) ? $this->crop($corners, $this->template['name_box']) : null,
            'series'    => $series,
            'series_note' => $seriesNote,
            'series_fills' => $seriesFills,
            'corners'   => $corners,
            'threshold' => $this->threshold,
            'fit'       => $this->fit($corners),
            'version'   => $this->readVersion($corners),
        ];
    }

    /**
     * The sheet version mark printed between the top corner markers (SheetDesign): null when the
     * template has none; present = its dark start and stop cells are there (sheets printed before
     * the mark have a blank strip); value = the bits between them.
     *
     * @return array{present: bool, value: ?int, fills: array<int, float>}|null
     */
    private function readVersion(array $corners): ?array
    {
        $mark = $this->template['version_mark'] ?? null;
        if (! is_array($mark) || empty($mark['cells'])) {
            return null;
        }
        $fills = [];
        foreach ($mark['cells'] as [$u, $v]) {
            $fills[] = round($this->fillAt($corners, $u, $v, $mark['diameter']), 3);
        }
        $last = count($fills) - 1;
        $present = $fills[0] >= 0.5 && $fills[$last] >= 0.5;
        $value = null;
        if ($present) {
            $value = 0;
            for ($i = 1; $i < $last; $i++) {
                $value = ($value << 1) | ($fills[$i] >= 0.5 ? 1 : 0);
            }
        }

        return ['present' => $present, 'value' => $value, 'fills' => $fills];
    }

    /**
     * Series bubbles actually printed on this sheet. The bubbles are centred in their box, so a sheet printed
     * with 5 series does not line up with a 4-series template. Take the largest layout whose every bubble
     * outline is found on the scan; otherwise keep the template's own positions.
     *
     * @return array{0: array, 1: array} bubble points and their labels
     */
    private function printedSeries(array $corners): array
    {
        $best = [$this->template['series'], ($this->template['series_labels'] ?? []) ?: ['A', 'B', 'C', 'D']];
        if (! $this->template['series'] || empty($this->template['series_variants'])) {
            return $best;
        }
        $width = (($corners['tr'][0] - $corners['tl'][0]) + ($corners['br'][0] - $corners['bl'][0])) / 2;
        $r = $this->template['bubble_diameter']['series'] * $width / 2;
        $found = 0;
        foreach ($this->template['series_variants'] as $variant) {
            if (count($variant['points']) <= $found) {
                continue;
            }
            foreach ($variant['points'] as $p) {
                if ($this->ringScore($corners, $p, $r) < 0.15) {
                    continue 2;
                }
            }
            $found = count($variant['points']);
            $best = [$variant['points'], $variant['labels']];
        }

        return $best;
    }

    /** How clearly a bubble outline (or a filled bubble) sits at this point. */
    private function ringScore(array $corners, array $point, float $r): float
    {
        [$x, $y] = $this->map($corners, $point[0], $point[1]);
        $ring = 0;
        $out = 0;
        for ($a = 0; $a < 16; $a++) {
            $t = $a * M_PI / 8;
            for ($d = -1; $d <= 1; $d++) {
                $ring += $this->dark((int) round($x + ($r + $d) * cos($t)), (int) round($y + ($r + $d) * sin($t))) ? 1 : 0;
            }
            $out += $this->dark((int) round($x + ($r + 4) * cos($t)), (int) round($y + ($r + 4) * sin($t))) ? 1 : 0;
        }

        return $ring / 48 - $out / 16;
    }

    /** @return array{0:string,1:?string} value (''=blank, 'AC'=multiple) and review note */
    /** @return array{0:string,1:?string,2:array} marked labels joined, review note, marked labels as a list */
    private function decide(array $fills, array $labels): array
    {
        $mark = $this->config['mark_threshold'];
        $low = $this->config['review_low'];
        $list = [];
        $doubt = false;
        foreach ($fills as $i => $v) {
            if ($v >= $mark) {
                $list[] = $labels[$i];
            } elseif ($v >= $low) {
                $doubt = true;
            }
        }
        $note = null;
        if (count($list) > 1) {
            $sorted = $fills;
            arsort($sorted);
            $keys = array_keys($sorted);
            if ($sorted[$keys[0]] - $sorted[$keys[1]] >= $this->config['clear_margin']) {
                $list = [$labels[$keys[0]]];
                $note = 'extra-mark';
            } else {
                $note = 'multiple';
            }
        } elseif ($doubt) {
            $note = $list ? 'extra-faint' : 'faint';
        }

        return [implode('', $list), $note, $list];
    }

    /** Reads a code panel: optional letter/course column, then digit columns. */
    private function readCode(array $corners, array $code): array
    {
        $value = '';
        $detail = [];
        if (! empty($code['prefix'])) {
            $d = $this->template['bubble_diameter']['code_prefix'] ?? $this->template['bubble_diameter']['series'];
            $f = [];
            foreach ($code['prefix_pts'] as [$u, $v]) {
                $f[] = $this->fillAt($corners, $u, $v, $d);
            }
            [, , $list] = $this->decide($f, $code['prefix']);
            $detail[] = $list;
            $value .= count($list) === 1 ? $list[0] : (count($list) === 0 ? '?' : '#');
        } elseif (($code['fixed'] ?? '') !== '') {
            $value .= $code['fixed'];
        }
        $d = $this->template['bubble_diameter']['roll'];
        foreach ($code['digits'] as $col) {
            $f = [];
            foreach ($col as [$u, $v]) {
                $f[] = $this->fillAt($corners, $u, $v, $d);
            }
            [, , $list] = $this->decide($f, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9']);
            $detail[] = $list;
            $value .= count($list) === 1 ? $list[0] : (count($list) === 0 ? '?' : '#');
        }

        return ['value' => $value, 'detail' => $detail];
    }

    private function load(string $path): void
    {
        // Large scans (e.g. 600 dpi) need more memory than PHP's default 128M while GD decodes them.
        $size = @getimagesize($path);
        if ($size) {
            $needMb = (int) ceil($size[0] * $size[1] * 6 / 1048576) + 96;
            $this->raiseMemory(min(2048, max(256, $needMb)));
        }

        $data = @file_get_contents($path);
        $img = $data !== false ? @imagecreatefromstring($data) : false;
        unset($data);
        if (! $img) {
            throw new RuntimeException('Cannot read image (use JPG or PNG).');
        }
        $ow = imagesx($img);
        $oh = imagesy($img);
        $tw = (int) $this->config['working_width'];
        if ($ow !== $tw) {
            $th = (int) round($oh * $tw / $ow);
            $scaled = imagecreatetruecolor($tw, $th);
            imagefill($scaled, 0, 0, imagecolorallocate($scaled, 255, 255, 255));
            imagecopyresampled($scaled, $img, 0, 0, 0, 0, $tw, $th, $ow, $oh);
            imagedestroy($img);
            $img = $scaled;
        }
        $this->w = imagesx($img);
        $this->h = imagesy($img);

        $hist = array_fill(0, 256, 0);
        $buf = '';
        $isTrue = imageistruecolor($img);
        for ($y = 0; $y < $this->h; $y++) {
            for ($x = 0; $x < $this->w; $x++) {
                $c = imagecolorat($img, $x, $y);
                if ($isTrue) {
                    $r = ($c >> 16) & 0xFF; $g = ($c >> 8) & 0xFF; $b = $c & 0xFF;
                } else {
                    $col = imagecolorsforindex($img, $c);
                    $r = $col['red']; $g = $col['green']; $b = $col['blue'];
                }
                $l = (int) (0.299 * $r + 0.587 * $g + 0.114 * $b);
                $buf .= chr($l);
                $hist[$l]++;
            }
        }
        imagedestroy($img);
        $this->gray = $buf;
        $this->threshold = max(90, min(180, $this->otsu($hist, $this->w * $this->h)));
    }

    private function raiseMemory(int $mb): void
    {
        $cur = trim((string) ini_get('memory_limit'));
        if ($cur === '-1') {
            return;
        }
        $unit = strtolower(substr($cur, -1));
        $val = (int) $cur;
        $curMb = match ($unit) {
            'g' => $val * 1024,
            'm' => $val,
            'k' => intdiv($val, 1024),
            default => intdiv($val, 1048576),
        };
        if ($curMb < $mb) {
            @ini_set('memory_limit', $mb.'M');
        }
    }

    private function otsu(array $hist, int $total): int
    {
        $sum = 0;
        foreach ($hist as $i => $c) {
            $sum += $i * $c;
        }
        $sumB = 0; $wB = 0; $best = 0; $t = 128;
        for ($i = 0; $i < 256; $i++) {
            $wB += $hist[$i];
            if ($wB === 0) continue;
            $wF = $total - $wB;
            if ($wF === 0) break;
            $sumB += $i * $hist[$i];
            $mB = $sumB / $wB;
            $mF = ($sum - $sumB) / $wF;
            $between = $wB * $wF * ($mB - $mF) ** 2;
            if ($between > $best) {
                $best = $between;
                $t = $i;
            }
        }

        return $t;
    }

    private function dark(int $x, int $y): bool
    {
        if ($x < 0 || $y < 0 || $x >= $this->w || $y >= $this->h) {
            return false;
        }

        return ord($this->gray[$y * $this->w + $x]) < $this->threshold;
    }

    /** @return array{tl:array,tr:array,bl:array,br:array} */
    private function findCorners(): array
    {
        $m = max(6, (int) round($this->template['reference']['marker_rel_width'] * $this->w));
        $rw = (int) ($this->w * $this->config['corner_search_x']);
        $rh = (int) ($this->h * $this->config['corner_search_y']);
        $regions = [
            'tl' => [0, 0],
            'tr' => [$this->w - $rw, 0],
            'bl' => [0, $this->h - $rh],
            'br' => [$this->w - $rw, $this->h - $rh],
        ];
        $out = [];
        foreach ($regions as $k => [$ox, $oy]) {
            $out[$k] = $this->findMarker($ox, $oy, $rw, $rh, $m, $k);
        }

        return $out;
    }

    /**
     * Finds the corner square in one corner region as a compact dark blob about one marker wide.
     * Printers often cut part of a square near the paper edge, leaving a flat bar; the side facing
     * the page centre is then still exact, so the centre is rebuilt from that edge and the bar width.
     */
    private function findMarker(int $ox, int $oy, int $rw, int $rh, int $m, string $corner): array
    {
        $seen = [];
        $cands = [];
        for ($y = 0; $y < $rh; $y++) {
            for ($x = 0; $x < $rw; $x++) {
                $k = $y * $rw + $x;
                if (isset($seen[$k]) || ! $this->dark($ox + $x, $oy + $y)) {
                    continue;
                }
                // flood fill one blob
                $stack = [$k];
                $seen[$k] = true;
                $n = 0; $x0 = $x1 = $x; $y0 = $y1 = $y;
                while ($stack) {
                    $c = array_pop($stack);
                    $cx = $c % $rw; $cy = intdiv($c, $rw);
                    $n++;
                    if ($cx < $x0) $x0 = $cx; if ($cx > $x1) $x1 = $cx;
                    if ($cy < $y0) $y0 = $cy; if ($cy > $y1) $y1 = $cy;
                    if ($n > $m * $m * 4) break; // far too big: a frame or a block of text
                    foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
                        $nx = $cx + $dx; $ny = $cy + $dy;
                        if ($nx < 0 || $ny < 0 || $nx >= $rw || $ny >= $rh) continue;
                        $nk = $ny * $rw + $nx;
                        if (! isset($seen[$nk]) && $this->dark($ox + $nx, $oy + $ny)) {
                            $seen[$nk] = true;
                            $stack[] = $nk;
                        }
                    }
                }
                $w = $x1 - $x0 + 1;
                $h = $y1 - $y0 + 1;
                // printers and scanners change the square's size, so accept a wide range
                if ($w < 0.3 * $m || $w > 1.8 * $m || $h < 0.12 * $m || $h > 1.8 * $m || $h > 1.25 * $w) continue;
                if ($n / ($w * $h) < 0.72) continue;
                $cands[] = [$x0, $y0, $x1, $y1];
            }
        }
        if (! $cands) {
            throw new RuntimeException('Corner marks not found. Rescan the sheet straight, full page, with all four black squares visible.');
        }
        // the blob nearest to the page corner
        $cornerX = str_ends_with($corner, 'l') ? 0 : $rw;
        $cornerY = str_starts_with($corner, 't') ? 0 : $rh;
        usort($cands, fn ($a, $b) => (($a[0] + $a[2]) / 2 - $cornerX) ** 2 + (($a[1] + $a[3]) / 2 - $cornerY) ** 2
            <=> (($b[0] + $b[2]) / 2 - $cornerX) ** 2 + (($b[1] + $b[3]) / 2 - $cornerY) ** 2);
        [$x0, $y0, $x1, $y1] = $cands[0];
        $w = $x1 - $x0 + 1;
        $h = $y1 - $y0 + 1;
        $cx = ($x0 + $x1) / 2;
        if ($h >= 0.85 * $w) {
            $cy = ($y0 + $y1) / 2;            // whole square
        } elseif (str_starts_with($corner, 't')) {
            $cy = $y1 + 0.5 - $w / 2;         // top cut off: bottom edge is exact
        } else {
            $cy = $y0 - 0.5 + $w / 2;         // bottom cut off: top edge is exact
        }

        return [round($ox + $cx, 1), round($oy + $cy, 1)];
    }

    /** PNG of a region of the sheet (e.g. the handwritten name), given as two [u, v] corners. */
    private function crop(array $corners, array $box): ?string
    {
        [[$u0, $v0], [$u1, $v1]] = $box;
        $pts = [$this->map($corners, $u0, $v0), $this->map($corners, $u1, $v0), $this->map($corners, $u0, $v1), $this->map($corners, $u1, $v1)];
        $x0 = max(0, (int) floor(min(array_column($pts, 0))) - 4);
        $y0 = max(0, (int) floor(min(array_column($pts, 1))) - 4);
        $x1 = min($this->w - 1, (int) ceil(max(array_column($pts, 0))) + 4);
        $y1 = min($this->h - 1, (int) ceil(max(array_column($pts, 1))) + 4);
        $w = $x1 - $x0 + 1;
        $h = $y1 - $y0 + 1;
        if ($w < 10 || $h < 5) {
            return null;
        }
        $img = imagecreate($w, $h);
        $pal = [];
        for ($g = 0; $g < 256; $g++) {
            $pal[$g] = imagecolorallocate($img, $g, $g, $g);
        }
        for ($y = 0; $y < $h; $y++) {
            $row = ($y0 + $y) * $this->w + $x0;
            for ($x = 0; $x < $w; $x++) {
                imagesetpixel($img, $x, $y, $pal[ord($this->gray[$row + $x])]);
            }
        }
        ob_start();
        imagepng($img, null, 6);
        imagedestroy($img);

        return ob_get_clean() ?: null;
    }

    /** How well the printed bubble outlines line up with the template (higher is better). */
    private function fit(array $corners, int $limit = 240): float
    {
        $width = (($corners['tr'][0] - $corners['tl'][0]) + ($corners['br'][0] - $corners['bl'][0])) / 2;
        $r = $this->template['bubble_diameter']['answer'] * $width / 2;
        $pts = [];
        foreach ($this->template['questions'] as $bubbles) {
            foreach ($bubbles as $b) $pts[] = $b;
        }
        foreach ($this->template['roll'] as $col) {
            foreach ($col as $b) $pts[] = $b;
        }
        foreach ((array) ($this->template['codes'] ?? []) as $code) {
            foreach ($code['digits'] as $col) {
                foreach ($col as $b) $pts[] = $b;
            }
        }
        if (count($pts) > $limit) {
            $every = (int) ceil(count($pts) / $limit);
            $pts = array_values(array_filter($pts, fn ($k) => $k % $every === 0, ARRAY_FILTER_USE_KEY));
        }
        $ring = 0; $out = 0; $n = 0;
        foreach ($pts as [$u, $v]) {
            [$x, $y] = $this->map($corners, $u, $v);
            for ($a = 0; $a < 16; $a++) {
                $t = $a * M_PI / 8;
                for ($d = -1; $d <= 1; $d++) {
                    $ring += $this->dark((int) round($x + ($r + $d) * cos($t)), (int) round($y + ($r + $d) * sin($t))) ? 1 : 0;
                }
                $out += $this->dark((int) round($x + ($r + 4) * cos($t)), (int) round($y + ($r + 4) * sin($t))) ? 1 : 0;
                $n++;
            }
        }

        return $n ? round($ring / ($n * 3) - $out / $n, 3) : 0.0;
    }

    private function map(array $c, float $u, float $v): array
    {
        $x = (1 - $u) * (1 - $v) * $c['tl'][0] + $u * (1 - $v) * $c['tr'][0] + (1 - $u) * $v * $c['bl'][0] + $u * $v * $c['br'][0];
        $y = (1 - $u) * (1 - $v) * $c['tl'][1] + $u * (1 - $v) * $c['tr'][1] + (1 - $u) * $v * $c['bl'][1] + $u * $v * $c['br'][1];
        [$sx, $sy, $dx, $dy] = $this->adj;
        $cx = $this->w / 2;
        $cy = $this->h / 2;

        return [$cx + ($x - $cx) * $sx + $dx, $cy + ($y - $cy) * $sy + $dy];
    }

    /**
     * Printers often scale or shift the page slightly. Starting from the corner marks, nudge scale and
     * position until the printed bubble outlines line up best, so every bubble is sampled at its centre.
     */
    private function refine(array $corners): void
    {
        $this->adj = [1.0, 1.0, 0.0, 0.0];
        $best = $this->fit($corners, 140);
        $steps = [[0.006, 0.006, 3.0, 3.0], [0.003, 0.003, 1.5, 1.5], [0.0015, 0.0015, 0.75, 0.75]];
        foreach ($steps as $step) {
            for ($round = 0; $round < 3; $round++) {
                $moved = false;
                for ($k = 0; $k < 4; $k++) {
                    foreach ([-1, 1] as $dir) {
                        for ($n = 0; $n < 6; $n++) {
                            $try = $this->adj;
                            $try[$k] += $dir * $step[$k];
                            if (abs($try[0] - 1) > 0.04 || abs($try[1] - 1) > 0.04 || abs($try[2]) > 18 || abs($try[3]) > 18) {
                                break;
                            }
                            $keep = $this->adj;
                            $this->adj = $try;
                            $f = $this->fit($corners, 140);
                            if ($f > $best + 0.002) {
                                $best = $f;
                                $moved = true;
                            } else {
                                $this->adj = $keep;
                                break;
                            }
                        }
                    }
                }
                if (! $moved) {
                    break;
                }
            }
        }
    }

    private function fillAt(array $corners, float $u, float $v, float $relDiameter): float
    {
        [$cx, $cy] = $this->map($corners, $u, $v);
        $width = (($corners['tr'][0] - $corners['tl'][0]) + ($corners['br'][0] - $corners['bl'][0])) / 2;
        $r = max(2.0, $relDiameter * $width * $this->config['sample_ratio']);
        $r2 = $r * $r;
        $dark = 0; $all = 0;
        for ($y = (int) floor($cy - $r); $y <= (int) ceil($cy + $r); $y++) {
            for ($x = (int) floor($cx - $r); $x <= (int) ceil($cx + $r); $x++) {
                if (($x - $cx) ** 2 + ($y - $cy) ** 2 > $r2) continue;
                $all++;
                if ($this->dark($x, $y)) $dark++;
            }
        }

        return $all ? $dark / $all : 0.0;
    }
}
