<?php

namespace Modules\ECM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The courses the ECM module works with: courses[] of active course_master.pk (none = all). */
class EcmCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'courses' => ['nullable', 'array'],
            'courses.*' => ['integer', 'distinct', Rule::exists('course_master', 'pk')->where('active_inactive', 1)],
        ];
    }

    public function messages(): array
    {
        return [
            'courses.*.exists' => 'Please select only active courses.',
        ];
    }
}
