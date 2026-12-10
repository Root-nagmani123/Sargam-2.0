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
            'group_type_pk' => [
                'required',
                'integer',
                Rule::exists('course_group_type_master', 'pk')->where('active_inactive', 1),
            ],
            'ecm_name' => [
                'required',
                'string',
                'max:150',
                // Unique within its group type.
                Rule::unique('ecm_masters', 'ecm_name')
                    ->where('group_type_pk', (int) $this->input('group_type_pk'))
                    ->ignore($ecmMaster?->getKey()),
            ],
            'status' => ['required', 'integer', Rule::in(array_keys(EcmMaster::STATUSES))],
        ];
    }

    public function messages(): array
    {
        return [
            'group_type_pk.required' => 'Please select the group type.',
            'group_type_pk.exists' => 'Please select an active group type.',
            'ecm_name.required' => 'Please enter the activity name.',
            'ecm_name.unique' => 'This activity name already exists for this group type.',
            'status.in' => 'Please select Active or Inactive.',
        ];
    }
}
