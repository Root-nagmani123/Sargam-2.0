<?php

namespace Modules\ECM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\ECM\Entities\EcmChoiceLink;

class EcmChoiceLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn (string $key) => ($v = trim((string) $this->input($key))) === '' ? null : $v;

        $this->merge([
            'name'        => trim((string) $this->input('name')),
            'slug'        => trim((string) $this->input('slug')),
            'course_pk'   => $clean('course_pk'),
            'alert_title' => $clean('alert_title'),
            'title'       => $clean('title'),
            'subtitle'    => $clean('subtitle'),
        ]);
    }

    public function rules(): array
    {
        $link = $this->route('choiceLink');

        return [
            // For administrators only: students never see it.
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'required',
                'string',
                'max:150',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('ecm_choice_links', 'slug')->ignore($link?->getKey()),
            ],
            'group_type_pk' => [
                'required',
                'integer',
                Rule::exists('course_group_type_master', 'pk')->where('active_inactive', 1),
            ],
            'course_pk' => [
                'nullable',
                'integer',
                Rule::exists('course_master', 'pk')->where('active_inactive', 1),
            ],
            'alert_title' => ['nullable', 'string', 'max:100'],
            'title'       => ['nullable', 'string', 'max:150'],
            'subtitle'    => ['nullable', 'string', 'max:255'],
            // No SVG: an uploaded SVG opened directly could run script on this site.
            'icon'        => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_icon' => ['nullable', 'boolean'],
            'can_update'  => ['required', 'boolean'],
            'selection_mode' => ['required', 'string', Rule::in(array_keys(EcmChoiceLink::MODES))],
            'allow_repeat' => ['required', 'boolean'],
            'status'      => ['required', 'integer', Rule::in(array_keys(EcmChoiceLink::STATUSES))],
        ];
    }

    /** The validated fields that are saved to the row (the icon is handled as a file). */
    public function linkData(): array
    {
        return collect($this->validated())->except(['icon', 'remove_icon'])->all();
    }

    public function messages(): array
    {
        return [
            'name.required'          => 'Please enter a name for this link.',
            'slug.required'        => 'Please enter the slug.',
            'slug.regex'             => 'Use only letters, numbers, - and _ in the slug.',
            'slug.unique'            => 'This slug already exists.',
            'group_type_pk.required' => 'Please select the group type.',
            'group_type_pk.exists'   => 'Please select an active group type.',
            'course_pk.exists'       => 'Please select an active course.',
            'icon.mimes'             => 'The icon must be a PNG, JPG or WEBP image.',
            'icon.max'               => 'The icon must not be larger than 1 MB.',
            'status.in'              => 'Please select Active or Inactive.',
            'can_update.required'    => 'Please select whether OTs can update their choice.',
            'selection_mode.in'      => 'Please select Single or Multiple.',
            'allow_repeat.required'  => 'Please select Enable or Disable for previously chosen activities.',
        ];
    }
}
