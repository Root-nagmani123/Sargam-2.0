<?php

namespace Modules\ECM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\ECM\Entities\EcmMaster;

class EcmLimitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'limits' => ['required', 'array'],
            'limits.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /** Every submitted key must be an active ECM. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $submitted = array_map('intval', array_keys((array) $this->input('limits', [])));
            $active = EcmMaster::active()->whereIn('id', $submitted)->pluck('id')->all();

            if (array_diff($submitted, $active) !== []) {
                $validator->errors()->add('limits', 'One or more ECMs are no longer active. Please reload and try again.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'limits.required' => 'There are no ECMs to save.',
            'limits.*.integer' => 'Enter a whole number.',
            'limits.*.min' => 'The limit cannot be negative.',
            'limits.*.max' => 'The limit is too large.',
        ];
    }
}
