<?php

namespace Modules\ECM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A student's ECM choice for one course. ecm_master_ids[] holds one ECM
 * (single-choice link) or several (multiple-choice link); EcmSelectionService
 * applies the link's rules.
 */
class EcmChoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'course_master_pk' => ['required', 'integer'],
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
