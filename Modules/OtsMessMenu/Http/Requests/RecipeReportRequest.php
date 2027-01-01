<?php

namespace Modules\OtsMessMenu\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\OtsMessMenu\Support\MealSlots;

class RecipeReportRequest extends FormRequest
{
    /** The unfiltered page; redirecting back could return to the same invalid URL. */
    protected $redirectRoute = 'mess-menu.recipe-report';

    public function rules(): array
    {
        // The report page opens with no filters; the sidebar adds ?menu= to its links.
        if ($this->routeIs('mess-menu.recipe-report') && ! $this->except('menu')) {
            return [];
        }

        return [
            'course' => ['required', 'integer', 'exists:course_master,pk'],
            // Empty means all meals
            'meal' => ['nullable', Rule::in(MealSlots::ALL)],
        ];
    }

    public function messages(): array
    {
        return [
            'course.required' => 'Please select a course.',
            'course.*' => 'Please select a valid course.',
            'meal.in' => 'Please select a valid meal type.',
        ];
    }
}
