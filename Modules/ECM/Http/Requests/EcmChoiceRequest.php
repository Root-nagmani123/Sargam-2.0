<?php

namespace Modules\ECM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
            'ecm_master_id' => ['required', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'ecm_master_id.required' => 'Please select an ECM.',
        ];
    }
}
