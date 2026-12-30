<?php

namespace Modules\OtsMessMenu\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\OtsMessMenu\Support\MealSlots;

class StoreFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        $studentPk = auth_student_master_pk();

        return $studentPk !== null && ctype_digit((string) $studentPk);
    }

    public function rules(): array
    {
        return [
            'menu_id' => ['required', 'integer', Rule::exists('mess_daily_menus', 'pk')->where(fn ($query) => $query->whereDate('menu_date', now()->toDateString()))],
            'meal_slot' => ['bail', 'required', 'string', Rule::in(MealSlots::ALL), function ($attribute, $meal, $fail) {
                if (! MealSlots::feedbackIsOpen($meal)) {
                    $fail($meal . ' feedback opens at ' . MealSlots::feedbackOpensAt($meal)->format('h:i A') . '.');
                }
            }],
            'rating' => ['required', 'integer', 'between:1,5'],
            'feedback' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'meal_slot.required' => 'Please select a meal.',
            'meal_slot.in' => 'Please select a valid meal.',
            'rating.required' => 'Please choose a star rating.',
            'rating.between' => 'Please choose between 1 and 5 stars.',
            'feedback.max' => 'Feedback cannot exceed 500 characters.',
        ];
    }
}
