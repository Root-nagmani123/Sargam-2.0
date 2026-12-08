<?php

namespace Modules\ECM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Admin sets a student's activities for one course: ecm_master_ids[] holds one
 * activity (single-choice) or several (multiple-choice); EcmSelectionService applies the rule.
 */
class EcmSelectionChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ecm_master_ids' => ['required', 'array', 'min:1', 'max:100'],
            'ecm_master_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'ecm_master_ids.required' => 'Please select an activity.',
            'ecm_master_ids.min' => 'Please select an activity.',
        ];
    }
}
