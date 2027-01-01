<?php

namespace Modules\GuestTaClaim\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class Format
{
    /** Indian digit grouping: 1234567 -> ₹12,34,567 */
    public static function money(float|int|string|null $amount): string
    {
        $n = (int) round((float) $amount);
        $neg = $n < 0;
        $s = self::groupIndianDigits((string) abs($n));

        return ($neg ? '-' : '').'₹'.$s;
    }

    public static function moneyWithPaise(float|int|string|null $amount): string
    {
        $value = (float) $amount;
        $formatted = number_format(abs($value), 2, '.', '');
        [$integer, $fraction] = explode('.', $formatted, 2);

        return ($value < 0 ? '-' : '').self::groupIndianDigits($integer).'.'.$fraction;
    }

    private static function groupIndianDigits(string $digits): string
    {
        if (strlen($digits) > 3) {
            $last3 = substr($digits, -3);
            $rest = substr($digits, 0, -3);
            $digits = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;
        }

        return $digits;
    }

    public static function date(CarbonInterface|string|null $d): string
    {
        return $d ? Carbon::parse($d)->format('d-m-Y') : '';
    }

    public static function dateTime(CarbonInterface|string|null $d): string
    {
        return $d ? Carbon::parse($d)->format('d-m-Y H:i') : '';
    }

    public static function initials(?string $name): string
    {
        $name = trim($name ?? '');

        if ($name === '') {
            return 'NA';
        }

        $name = preg_replace('/^(Dr\.|Shri|Smt\.|Ms\.|Mr\.|Prof\.)\s+/i', '', $name);

        $parts = preg_split('/\s+/', $name) ?: [];

        return strtoupper(
            implode('', array_map(
                fn ($w) => mb_substr($w, 0, 1),
                array_slice($parts, 0, 2)
            ))
        ) ?: 'NA';
    }

    public static function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__).'/Resources/assets/css/gtc.css');
    }

    public static function js(): string
    {
        return (string) file_get_contents(dirname(__DIR__).'/Resources/assets/js/gtc.js');
    }
}
