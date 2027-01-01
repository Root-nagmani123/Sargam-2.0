<?php

namespace Modules\OtsMessMenu\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReportFilterRequest extends FormRequest
{
    public function rules(): array
    {
        // The average report opens with no filters.
        if ($this->routeIs('mess-menu.feedback.average') && ! $this->query()) {
            return [];
        }
        $presence = $this->routeIs('mess-menu.export', 'mess-menu.feedback.export') ? 'nullable' : 'required';

        return [
            'course' => [$presence, 'integer', 'exists:course_master,pk'],
            'date_from' => [$presence, 'date'],
            'date_to' => [$presence, 'date', 'after_or_equal:date_from'],
            'cols' => ['nullable', 'string'],
        ];
    }

    /** The report's own unfiltered page; redirecting back could return to the same invalid URL forever. */
    protected function getRedirectUrl()
    {
        return route(match (true) {
            $this->routeIs('mess-menu.feedback.average*') => 'mess-menu.feedback.average',
            $this->routeIs('mess-menu.feedback.*') => 'mess-menu.feedback.listing',
            default => 'mess-menu.listing',
        });
    }
}
