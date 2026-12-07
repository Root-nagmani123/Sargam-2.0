<?php

namespace Modules\ECM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\ECM\Entities\EcmMaster;

class EcmMasterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['ecm_name' => trim((string) $this->input('ecm_name'))]);
    }

    public function rules(): array
    {
        $ecmMaster = $this->route('ecmMaster');

        return [
            'ecm_name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('ecm_masters', 'ecm_name')->ignore($ecmMaster?->getKey()),
            ],
            'status' => ['required', 'integer', Rule::in(array_keys(EcmMaster::STATUSES))],
        ];
    }

    public function messages(): array
    {
        return [
            'ecm_name.required' => 'Please enter the ECM name.',
            'ecm_name.unique' => 'This ECM name already exists.',
            'status.in' => 'Please select Active or Inactive.',
        ];
    }
}
