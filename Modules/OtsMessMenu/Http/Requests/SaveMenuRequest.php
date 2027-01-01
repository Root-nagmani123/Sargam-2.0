<?php

namespace Modules\OtsMessMenu\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Modules\OtsMessMenu\Support\ActiveCourses;
use Modules\OtsMessMenu\Support\MealSlots;

class SaveMenuRequest extends FormRequest
{
    public function rules(): array
    {
        $menuId = $this->route('menuId');
        $existingCoursePk = $menuId ? DB::table('mess_daily_menus')->where('pk', $menuId)->value('course_master_pk') : null;
        $courseRule = Rule::exists('course_master', 'pk')
            ->where(fn ($query) => ActiveCourses::limit($query, $existingCoursePk));
        $rules = [
            'course_master_pk' => ['required', 'integer', $courseRule],
            'menu_date' => ['required', 'date', 'after_or_equal:today'],
        ];
        foreach (MealSlots::ALL as $meal) {
            $rules['recipes.' . $meal] = ['required', 'string', 'max:10000'];
        }

        return $rules;
    }

    public function messages(): array
    {
        $messages = [
            'course_master_pk.required' => 'Please select a course.',
            'course_master_pk.exists' => 'Please select an active course.',
            'menu_date.required' => 'Please select a menu date.',
            'menu_date.after_or_equal' => 'The menu date cannot be in the past.',
        ];
        foreach (MealSlots::ALL as $meal) {
            $messages['recipes.' . $meal . '.required'] = 'Please add at least one recipe for ' . $meal . '.';
            $messages['recipes.' . $meal . '.string'] = 'Recipes for ' . $meal . ' must be valid text.';
        }

        return $messages;
    }
}
