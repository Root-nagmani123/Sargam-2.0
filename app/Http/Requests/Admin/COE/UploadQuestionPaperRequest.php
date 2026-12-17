<?php

namespace App\Http\Requests\Admin\COE;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Add Question Paper (faculty): the paper written in the editor, from a
 * template or from scratch - faculty no longer upload a file. Which paper the
 * faculty may add is checked by the service, not here - authorize() only gates
 * the shape of the request.
 */
class UploadQuestionPaperRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'paper_html' => ['required', 'string', 'max:2000000'],
            // Sets (App\Support\COE\PaperSets): JSON, checked by the service; none = a single paper.
            'sets' => ['nullable', 'string', 'max:20000'],
            // Different questions in each set: Sets B, C … (paper_html is Set A).
            'set_html' => ['nullable', 'array', 'max:'.(\App\Support\COE\PaperSets::MAX - 1)],
            'set_html.*' => ['nullable', 'string', 'max:2000000'],
            // An objective paper's answer key (App\Support\COE\AnswerKey): JSON, checked by the service.
            'answer_key' => ['nullable', 'string', 'max:20000'],
            // "Who can see your answer Key" (App\Support\COE\AnswerKeyAccess): JSON list, checked by the service.
            'key_viewers' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** The posted sets, decoded; null for a single paper. */
    public function setsInput(): ?array
    {
        $sets = json_decode((string) $this->input('sets', ''), true);

        return is_array($sets) && $sets !== [] ? $sets : null;
    }

    /** The posted answer key, decoded: set letter => options, question by question; null when none. */
    public function answerKeyInput(): ?array
    {
        $key = json_decode((string) $this->input('answer_key', ''), true);

        return is_array($key) ? $key : null;
    }

    /** @return list<string> */
    public function setHtml(): array
    {
        return array_values(array_map('strval', (array) $this->input('set_html', [])));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'paper_html.required' => 'Write the question paper before uploading it.',
        ];
    }
}
