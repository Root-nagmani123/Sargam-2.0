<?php

namespace Modules\ECM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Admin assigns activities to a student who has none through a choice link:
 * choice_link, course, student and ecm_master_ids[] (one in single mode, several in
 * multiple). EcmSelectionService::adminAssign() applies the rules.
 */
class EcmSelectionAssignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'choice_link' => ['required', 'integer', 'exists:ecm_choice_links,id'],
            'course' => ['required', 'integer', 'min:1'],
            'student' => ['required', 'integer', 'min:1'],
            'ecm_master_ids' => ['required', 'array', 'min:1', 'max:100'],
            'ecm_master_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'choice_link.required' => 'Please select a choice link.',
            'course.required' => 'Please select a course.',
            'student.required' => 'Please select an OT.',
            'ecm_master_ids.required' => 'Please select an activity.',
            'ecm_master_ids.min' => 'Please select an activity.',
        ];
    }
}
