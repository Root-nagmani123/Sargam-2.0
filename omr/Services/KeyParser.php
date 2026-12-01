<?php

namespace Omr\Services;

class KeyParser
{
    /**
     * Accepts either
     *  - a letter string: "AAAAABBBBB CCCCC..."  ('-', '?', '.' or '*' = no answer), or
     *  - lines like "1,A" / "1;A" / "1 A" / "1,A,1,Note" (e.g. LBSNAA_Answer_Key.csv).
     * Returns a 0-indexed list of $total entries ('A'..'D' or '').
     */
    public static function parse(string $text, int $total): array
    {
        $text = trim(str_replace("\xEF\xBB\xBF", '', $text));
        $out = array_fill(0, $total, '');
        if ($text === '') {
            return $out;
        }

        $lines = preg_split('/\R/', $text);
        $numbered = 0;
        foreach ($lines as $line) {
            if (preg_match('/^\s*(\d{1,4})\s*[,;:\t ]\s*"?([A-Da-d]?)(?![A-Za-z])"?/', $line, $m)) {
                $numbered++;
                $q = (int) $m[1];
                if ($q >= 1 && $q <= $total) {
                    $out[$q - 1] = strtoupper($m[2]);
                }
            }
        }
        if ($numbered >= 2) {
            return $out;
        }

        $letters = preg_replace('/[^A-Da-d\-\?\.\*]/', '', $text);
        foreach (str_split($letters) as $i => $ch) {
            if ($i >= $total) {
                break;
            }
            $out[$i] = ctype_alpha($ch) ? strtoupper($ch) : '';
        }

        return $out;
    }
}
