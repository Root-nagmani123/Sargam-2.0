<?php

namespace Modules\OtsMessMenu\Support;

use Illuminate\Support\Collection;

class RecipeNames
{
    /** Tagify normally submits a JSON array; older/plain submissions may be comma-separated text. */
    public static function parse(string $value): Collection
    {
        $raw = trim($value);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $values = array_is_list($decoded) ? $decoded : [$decoded];
                return collect($values)->map(function ($item) {
                    return is_array($item) ? ($item['value'] ?? '') : (string) $item;
                })->map(fn ($name) => trim((string) $name))->filter()->values();
            }
            if (is_string($decoded)) {
                $raw = trim($decoded);
                continue;
            }
            $unescaped = stripslashes($raw);
            if ($unescaped !== $raw) {
                $raw = $unescaped;
                continue;
            }
            break;
        }

        if (preg_match_all('/"value"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/', $raw, $matches)) {
            $values = collect($matches[1])->map(fn ($name) => json_decode('"' . $name . '"') ?: stripcslashes($name));
            if ($values->isNotEmpty()) {
                return $values->map(fn ($name) => trim((string) $name))->filter()->values();
            }
        }
        // Strip JSON punctuation only from broken Tagify JSON, not from names such as "Rice [Jain]".
        $trim = preg_match('/^(\[\s*[\{"]|\{)/', $raw) ? " \t\n\r\0\x0B\"'[]{}" : " \t\n\r\0\x0B";
        return collect(explode(',', $raw))->map(fn ($name) => trim($name, $trim))->filter()->values();
    }
}
