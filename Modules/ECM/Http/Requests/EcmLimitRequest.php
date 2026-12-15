<?php

namespace Modules\ECM\Http\Requests;

use App\Models\GroupTypeMasterCourseMasterMap;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\ECM\Entities\EcmMaster;
use Modules\ECM\Repositories\EcmLimitRepository;

/**
 * Limits for one or more groups at once, saved under course_master_pk:
 * groups[] (all active, all of one group type)
 * and limits[ecm_master_id] => number, or empty for unlimited. ECMs left out of
 * limits[] keep each group's own limit.
 */
class EcmLimitRequest extends FormRequest
{
    /** @var Collection<int, GroupTypeMasterCourseMasterMap>|null */
    private ?Collection $groups = null;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // The course the limits are saved under (ecm_limits.course_master_pk).
            'course_master_pk' => [
                'required',
                'integer',
                Rule::exists('course_master', 'pk')->where('active_inactive', 1),
            ],
            'groups' => ['required', 'array', 'min:1', 'max:500'],
            'groups.*' => ['required', 'integer', 'distinct'],
            // May be absent: every ECM left as "different limits" keeps each group's own.
            'limits' => ['nullable', 'array'],
            'limits.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $groupPks = array_map('intval', (array) $this->input('groups'));
            $groups = app(EcmLimitRepository::class)->findActiveGroups($groupPks);

            if ($groups->count() !== count($groupPks)) {
                $validator->errors()->add('groups', 'One or more groups are no longer active. Please reload and try again.');

                return;
            }

            $types = $groups->pluck('type_name')->map(fn ($t) => (int) $t)->unique();
            if ($types->count() !== 1) {
                $validator->errors()->add('groups', 'All selected groups must be of the same group type.');

                return;
            }

            // Every submitted key must be an active ECM of that group type.
            $submitted = array_map('intval', array_keys((array) $this->input('limits', [])));
            $active = EcmMaster::active()->forGroupType($types->first())->whereIn('id', $submitted)->pluck('id')->all();

            if (array_diff($submitted, $active) !== []) {
                $validator->errors()->add('limits', 'One or more activities are no longer active for this group type. Please reload and try again.');

                return;
            }

            $this->groups = $groups;
        });
    }

    /** @return Collection<int, GroupTypeMasterCourseMasterMap> the validated groups */
    public function groups(): Collection
    {
        return $this->groups ?? collect();
    }

    public function messages(): array
    {
        return [
            'course_master_pk.required' => 'Please select the course.',
            'course_master_pk.exists' => 'Please select an active course.',
            'groups.required' => 'Please select at least one group.',
            'groups.min' => 'Please select at least one group.',
            'limits.*.integer' => 'Enter a whole number.',
            'limits.*.min' => 'The limit cannot be negative.',
            'limits.*.max' => 'The limit is too large.',
        ];
    }
}
