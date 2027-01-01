<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rule;

/**
 * How a reflection question is answered: free text, one option, or several.
 *
 * The admin modal, the form preview, the OT form and store() all read the rules
 * from here, so what is drawn is what is accepted.
 *
 * Answers are stored as readable text in reflection_responses.description
 * (several options joined with "; "), so every report and export that already
 * prints that column keeps working.
 */
final class PeerReflectionType
{
    public const TEXT = 'text';
    public const RADIO = 'radio';
    public const CHECKBOX = 'checkbox';

    public const LABELS = [
        self::TEXT => 'Open text',
        self::RADIO => 'Single choice (radio)',
        self::CHECKBOX => 'Multiple choice (checkbox)',
    ];

    /** What the "Other" choice posts instead of an option. */
    public const OTHER = '__other__';

    private const SEPARATOR = '; ';
    private const DEFAULT_MAX_CHARS = 5000;

    /**
     * Validation rules for one field's settings.
     *
     * @param  string  $prefix  '' for Edit, 'fields.*.' for Add
     */
    public static function rules(string $prefix = ''): array
    {
        return [
            $prefix . 'response_type' => ['required', Rule::in(array_keys(self::LABELS))],
            $prefix . 'options' => ['nullable', 'array', 'max:20'],
            // ";" separates stored checkbox answers, so an option cannot contain it.
            $prefix . 'options.*' => ['nullable', 'string', 'max:150', 'not_regex:/;/'],
            $prefix . 'is_required' => ['nullable', 'boolean'],
            $prefix . 'allow_other' => ['nullable', 'boolean'],
            $prefix . 'min_select' => ['nullable', 'integer', 'min:1', 'max:20'],
            $prefix . 'max_select' => ['nullable', 'integer', 'min:1', 'max:20'],
            $prefix . 'placeholder' => ['nullable', 'string', 'max:255'],
            $prefix . 'max_chars' => ['nullable', 'integer', 'min:10', 'max:' . self::DEFAULT_MAX_CHARS],
        ];
    }

    /**
     * The columns to store for validated settings. Settings that do not belong to
     * the chosen type are blanked, so a leftover cannot act later.
     *
     * @param  Closure(string $key, string $message): never  $fail
     */
    public static function attributes(array $input, Closure $fail): array
    {
        $type = $input['response_type'];
        $isChoice = $type !== self::TEXT;
        $options = [];

        if ($isChoice) {
            $options = array_values(array_filter(
                array_map(fn ($option) => trim((string) $option), $input['options'] ?? []),
                fn ($option) => $option !== ''
            ));

            if (count($options) < 2) {
                $fail('options', 'Please add at least two options.');
            }

            if (count(array_unique(array_map('mb_strtolower', $options))) !== count($options)) {
                $fail('options', 'Each option has to be different.');
            }
        }

        $allowOther = $isChoice && (bool) ($input['allow_other'] ?? false);
        $min = $type === self::CHECKBOX ? self::intOrNull($input['min_select'] ?? null) : null;
        $max = $type === self::CHECKBOX ? self::intOrNull($input['max_select'] ?? null) : null;
        $available = count($options) + ($allowOther ? 1 : 0);

        if ($min !== null && $min > $available) {
            $fail('min_select', 'Minimum selections cannot be more than the number of options.');
        }

        if ($min !== null && $max !== null && $min > $max) {
            $fail('max_select', 'Maximum selections cannot be less than the minimum.');
        }

        return [
            'response_type' => $type,
            'options' => $isChoice ? $options : null,
            'is_required' => (bool) ($input['is_required'] ?? false),
            'allow_other' => $allowOther,
            'min_select' => $min,
            'max_select' => $max,
            'placeholder' => $isChoice ? null : (trim((string) ($input['placeholder'] ?? '')) ?: null),
            'max_chars' => $isChoice ? null : self::intOrNull($input['max_chars'] ?? null),
        ];
    }

    /** @return array<int, string> */
    public static function options(object $field): array
    {
        $options = $field->options ?? null;

        return array_values(is_string($options) ? (json_decode($options, true) ?: []) : (array) $options);
    }

    /** "Leadership · Teamwork · +3", for the grid and its exports. */
    public static function optionSummary(object $field, int $show = 2): string
    {
        $options = self::options($field);
        $more = count($options) - $show;

        return implode(' · ', array_merge(array_slice($options, 0, $show), $more > 0 ? ["+{$more}"] : []));
    }

    public static function maxChars(object $field): int
    {
        return (int) ($field->max_chars ?? 0) ?: self::DEFAULT_MAX_CHARS;
    }

    /** "Choose one · optional", "Select 1 to 3 · required"; '' for a plain text box. */
    public static function hint(object $field): string
    {
        $min = self::intOrNull($field->min_select ?? null);
        $max = self::intOrNull($field->max_select ?? null);

        $how = match ($field->response_type ?? self::TEXT) {
            self::RADIO => 'Choose one',
            self::CHECKBOX => match (true) {
                $min !== null && $max !== null => $min === $max ? "Select {$min}" : "Select {$min} to {$max}",
                $min !== null => "Select at least {$min}",
                $max !== null => "Select up to {$max}",
                default => 'Select all that apply',
            },
            default => filled($field->max_chars ?? null) ? 'Up to ' . number_format(self::maxChars($field)) . ' characters' : '',
        };

        return $how === '' ? '' : $how . ' · ' . (($field->is_required ?? false) ? 'required' : 'optional');
    }

    /**
     * One posted answer as the text to store; '' means not answered.
     *
     * @param  mixed  $raw  a string, or a list for a checkbox question
     * @param  mixed  $other  what was typed beside "Other"
     * @param  bool  $final  false for a draft: limits still hold, completeness is not asked for
     *
     * @throws \InvalidArgumentException with a sentence the OT can act on
     */
    public static function answer(object $field, $raw, $other, bool $final = true): string
    {
        $type = $field->response_type ?? self::TEXT;
        $label = $field->field_label;

        if ($type === self::TEXT) {
            $answer = is_string($raw) ? trim($raw) : '';

            // Browsers count a line break as one character, PHP receives two.
            if (mb_strlen(str_replace("\r\n", "\n", $answer)) > self::maxChars($field)) {
                throw new \InvalidArgumentException(sprintf('"%s" can be at most %d characters.', $label, self::maxChars($field)));
            }
        } else {
            $options = self::options($field);
            $picked = [];

            foreach (array_unique(array_filter((array) $raw, 'is_string')) as $value) {
                if ($value === self::OTHER && ($field->allow_other ?? false)) {
                    $text = is_string($other) ? trim(str_replace(';', ',', $other)) : '';

                    if ($text === '' && $final) {
                        throw new \InvalidArgumentException(sprintf('Please write your "Other" answer for "%s".', $label));
                    }

                    if ($text !== '') {
                        $picked[] = mb_substr($text, 0, 255);
                    }
                } elseif (in_array($value, $options, true)) {
                    $picked[] = $value;
                } elseif ($value !== '') {
                    throw new \InvalidArgumentException(sprintf('"%s" has an answer that is not one of its options.', $label));
                }
            }

            $min = self::intOrNull($field->min_select ?? null);
            $max = $type === self::RADIO ? 1 : self::intOrNull($field->max_select ?? null);

            if ($max !== null && count($picked) > $max) {
                throw new \InvalidArgumentException(sprintf('Select at most %d for "%s".', $max, $label));
            }

            // Only once something is picked: an optional question may be skipped.
            if ($final && $min !== null && $picked !== [] && count($picked) < $min) {
                throw new \InvalidArgumentException(sprintf('Select at least %d for "%s".', $min, $label));
            }

            $answer = implode(self::SEPARATOR, $picked);
        }

        if ($final && $answer === '' && ($field->is_required ?? false)) {
            throw new \InvalidArgumentException(sprintf('Please answer "%s".', $label));
        }

        return $answer;
    }

    /**
     * A stored answer split back into the boxes that produced it.
     *
     * @return array{picked: array<int, string>, other: string}
     */
    public static function parse(object $field, ?string $answer): array
    {
        $answer = trim((string) $answer);
        $isCheckbox = ($field->response_type ?? self::TEXT) === self::CHECKBOX;
        $parts = $answer === '' ? [] : ($isCheckbox ? explode(self::SEPARATOR, $answer) : [$answer]);
        $options = self::options($field);

        return [
            'picked' => array_values(array_intersect($parts, $options)),
            'other' => ($field->allow_other ?? false) ? implode(', ', array_diff($parts, $options)) : '',
        ];
    }

    private static function intOrNull($value): ?int
    {
        return filled($value) ? (int) $value : null;
    }
}
