<?php

namespace Modules\OtsMessMenu\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRecipesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:5'],
            'items.*.name' => ['required', 'string', 'max:150', 'not_regex:/,/'],
            'items.*.image' => [
                'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:512', 'dimensions:max_width=3000,max_height=3000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'items.max' => 'You can add up to five recipes at a time.',
            'items.*.name.required' => 'Enter a name for each recipe.',
            'items.*.image.max' => 'Each recipe image must be 500 KB or smaller.',
            'items.*.name.not_regex' => 'Add one recipe per field, without commas.',
            'items.*.image.image' => 'The selected file must be an image.',
            'items.*.image.mimes' => 'Use a JPG, PNG or WebP image.',
            'items.*.image.dimensions' => 'Each image must be at most 3000 × 3000 pixels.',
        ];
    }
}
