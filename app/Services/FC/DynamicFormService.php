<?php

namespace App\Services\FC;

use App\Models\FC\FcForm;
use App\Models\FC\FcFormStep;
use App\Models\FC\FcFormField;
use App\Models\FC\FcFormFieldGroup;
use App\Models\FC\FcFormGroupField;
use App\Models\FC\FcPreHistory;
use App\Models\FC\StudentMasterFirst;
use App\Rules\SafeUploadedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DynamicFormService
{
    /**
     * Tables with at most one row per user (unique user_id). Must use upsert, not replace_all inserts.
     *
     * @var list<string>
     */
    private const SINGLE_ROW_PER_USER_TABLES = [
        'student_master_hobbies_details',
        'student_knowledge_hindi_masters',
        'student_master_spouse_masters',
        'student_cloth_size_master_details',
        'student_master_seconds',
    ];

    /** @var array<string, string|null> */
    protected static array $columnTypeCache = [];

    /** @var array<string, string> Per-table user-column name cache (migration-safe). */
    protected static array $userColCache = [];

    /**
     * Resolve the user-identifier column name for a given table.
     * Delegates to the global fc_user_col() helper.
     */
    private function userCol(string $table): string
    {
        return fc_user_col($table);
    }

    /**
     * Resolve the correct user-identifier VALUE for a given table.
     * Post-migration returns $userId (int); pre-migration resolves the
     * username string via fc_user_val() (looks up user_credentials.user_name).
     */
    private function userVal(string $table, int $userId): string|int
    {
        return fc_user_val($table, $userId);
    }

    /**
     * Get a form by slug.
     */
    public function getForm(string $formSlug): ?FcForm
    {
        return FcForm::where('form_slug', $formSlug)->where('is_active', 1)->first();
    }

    /**
     * Get the step definition by slug.
     */
    public function getStep(string $stepSlug): ?FcFormStep
    {
        return FcFormStep::where('step_slug', $stepSlug)->where('is_active', 1)->first();
    }

    /**
     * Get active steps for a form.
     */
    public function getFormSteps(string $formSlug): Collection
    {
        $form = $this->getForm($formSlug);
        if (! $form) {
            return collect();
        }
        return $form->activeSteps;
    }

    /**
     * Get active fields for a step, ordered by display_order.
     */
    public function getStepFields(string $stepSlug): Collection
    {
        $step = $this->getStep($stepSlug);
        if (! $step) {
            return collect();
        }
        return $step->activeFields;
    }

    /**
     * Get active groups + their fields for a step (Step 3).
     */
    public function getStepGroups(string $stepSlug): Collection
    {
        $step = $this->getStep($stepSlug);
        if (! $step) {
            return collect();
        }
        return $step->activeFieldGroups()->with('activeGroupFields')->get();
    }

    /**
     * Build Laravel validation rules from field definitions.
     * When $step and $userId are provided, file fields with an existing upload are optional on re-submit.
     */
    public function buildValidationRules(
        Collection $fields,
        ?FcFormStep $step = null,
        ?int $userId = null,
        ?object $existingData = null
    ): array {
        if ($existingData === null && $step !== null && $userId !== null) {
            $existingData = $this->existingDataForStepModel($step, $userId);
        }

        $rules = [];
        foreach ($fields as $field) {
            if ($field->field_type === 'checkbox' && count($field->decoded_options) > 0) {
                $allowed = collect($field->decoded_options)->pluck('value')->map(fn ($v) => (string) $v)->values()->all();
                if (count($allowed) > 0) {
                    $rules[$field->field_name] = trim(implode('|', array_filter([
                        $field->is_required ? 'required' : 'nullable',
                        'array',
                        $field->is_required ? 'min:1' : null,
                    ])));
                    $rules[$field->field_name.'.*'] = ['string', Rule::in($allowed)];

                    continue;
                }
            }

            $rules[$field->field_name] = $this->resolveFieldValidationRules($field, $existingData);
        }

        return $rules;
    }

    /**
     * Detect PHP upload errors and post_max_size truncation before Laravel validation runs.
     *
     * @param  string|null  $nestedPrefix  Group name when validating repeatable rows (e.g. pre_medical_history).
     */
    public function assertMultipartUploadsValid(Request $request, Collection $fields, ?string $nestedPrefix = null): void
    {
        $fileFields = $fields->where('field_type', 'file');
        if ($fileFields->isEmpty()) {
            return;
        }

        $messages = [];
        $contentLength = (int) $request->server('CONTENT_LENGTH', 0);
        $postMaxBytes = fc_ini_size_to_bytes((string) ini_get('post_max_size'));

        if ($contentLength > 0 && $postMaxBytes > 0 && $contentLength > $postMaxBytes) {
            $msg = 'The upload is too large for the server (limit '.($postMaxBytes >= 1048576 ? round($postMaxBytes / 1048576).' MB' : round($postMaxBytes / 1024).' KB').'). Reduce the file size and try again.';
            foreach ($fileFields as $field) {
                $messages[$this->validationErrorKey($field->field_name, $nestedPrefix)] = $msg;
            }
            throw ValidationException::withMessages($messages);
        }

        if ($this->multipartTextPayloadLost($request, $fields, $nestedPrefix)) {
            $maxLabel = $this->fileUploadMaxLabel($fileFields->first());
            $msg = "Your form data was lost because the file exceeds the allowed size ({$maxLabel}). Please use a smaller file and submit again.";
            foreach ($fileFields as $field) {
                $messages[$this->validationErrorKey($field->field_name, $nestedPrefix)] = $msg;
            }
            throw ValidationException::withMessages($messages);
        }

        foreach ($fileFields as $field) {
            $errorKey = $this->validationErrorKey($field->field_name, $nestedPrefix);
            $uploaded = $this->resolveUploadedFile($request, $field->field_name, $nestedPrefix);

            if ($uploaded) {
                $phpError = $uploaded->getError();
                if ($phpError !== UPLOAD_ERR_OK) {
                    $messages[$errorKey] = $this->uploadErrorMessage($phpError, $field);
                }

                continue;
            }

            $phpError = $this->rawUploadErrorCode($request, $field->field_name, $nestedPrefix);
            if ($phpError !== null && $phpError !== UPLOAD_ERR_NO_FILE) {
                $messages[$errorKey] = $this->uploadErrorMessage($phpError, $field);
            }
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * Custom attribute names and messages for flat / group field validation.
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    public function validationMessagesAndAttributes(Collection $fields, ?string $nestedPrefix = null): array
    {
        $attributes = [];
        $messages = [];

        foreach ($fields as $field) {
            $key = $this->validationErrorKey($field->field_name, $nestedPrefix);
            $attributes[$key] = $field->label;

            if ($field->field_type === 'file') {
                $maxLabel = $this->fileUploadMaxLabel($field);
                $messages[$key.'.max'] = "{$field->label} must not be larger than {$maxLabel}.";
                $messages[$key.'.uploaded'] = "{$field->label} could not be uploaded. It may exceed {$maxLabel}.";
                $messages[$key.'.mimes'] = "{$field->label} must be a ".str_replace('|', ', ', (string) ($field->file_extensions ?? 'allowed file')).'.';
            }

            $col = strtolower((string) ($field->target_column ?? $field->field_name ?? ''));
            if ($field->field_type === 'date' && in_array($col, ['date_of_birth', 'dob'], true)) {
                $messages[$key.'.before_or_equal'] = "{$field->label} must be at least 15 years ago.";
            }
        }

        return [$messages, $attributes];
    }

    /**
     * Build validation rules for a repeatable group's rows.
     */
    public function buildGroupValidationRules(
        FcFormFieldGroup $group,
        ?int $userId = null,
        ?Collection $existingRows = null
    ): array {
        $rules  = [];
        $prefix = $group->group_name;

        if ($group->min_rows > 0) {
            $rules[$prefix] = "required|array|min:{$group->min_rows}";
        } else {
            $rules[$prefix] = 'nullable|array';
        }

        $groupFields = $group->activeGroupFields->isNotEmpty()
            ? $group->activeGroupFields
            : $group->groupFields;

        if ($existingRows === null && $userId !== null) {
            $existingRows = $this->getExistingGroupRows($group, $userId);
        }

        foreach ($groupFields as $field) {
            $key = "{$prefix}.*.{$field->field_name}";
            if ($field->field_type === 'checkbox' && count($field->decoded_options) > 0) {
                $allowed = collect($field->decoded_options)->pluck('value')->map(fn ($v) => (string) $v)->values()->all();
                if (count($allowed) > 0) {
                    $rules[$key] = trim(implode('|', array_filter([
                        $field->is_required ? 'required' : 'nullable',
                        'array',
                        $field->is_required ? 'min:1' : null,
                    ])));
                    $rules["{$prefix}.*.{$field->field_name}.*"] = ['string', Rule::in($allowed)];

                    continue;
                }
            }

            $existingPath = null;
            if ($field->field_type === 'file' && $existingRows && $existingRows->isNotEmpty()) {
                $col = $field->target_column ?: $field->field_name;
                $existingPath = $existingRows->first()->{$col} ?? null;
            }

            $rules[$key] = $this->resolveFieldValidationRules($field, null, $existingPath);
        }

        return $rules;
    }

    /**
     * Get lookup data for all select fields that use lookup_table.
     */
    public function getLookupData(Collection $fields): array
    {
        $lookups = [];
        foreach ($fields as $field) {
            if (! $field->lookup_table) {
                continue;
            }

            $table = $this->normalizeLookupTable($field->lookup_table);
            if (! fc_schema_has_table($table)) {
                continue;
            }

            $orderColumn = $field->lookup_order_column
                ?: ($field->lookup_label_column ?: null);

            $lookups[$field->field_name] = $this->cachedLookupRows(
                $table,
                $orderColumn,
                $field->lookup_value_column ?? null,
                $field->lookup_label_column ?? null
            );
        }

        return $lookups;
    }

    /**
     * District options from state_district_mapping for cascading address fields.
     *
     * @return Collection<int, object>
     */
    public function getDistrictMasterOptions(): Collection
    {
        if (! fc_schema_has_table('state_district_mapping')) {
            return collect();
        }

        static $memo = null;

        if ($memo === null) {
            $fetch = static function () {
                $query = DB::table('state_district_mapping')
                    ->select('pk', 'district_name', 'state_master_pk', 'country_master_pk');

                if (fc_schema_has_column('state_district_mapping', 'active_inactive')) {
                    $query->where('active_inactive', 1);
                }

                return $query->orderBy('district_name')->get()->all();
            };

            $ttl = (int) config('fc.lookup_cache_ttl', 600);

            try {
                $memo = $ttl > 0
                    ? Cache::remember($this->lookupCacheKey('districts'), $ttl, $fetch)
                    : $fetch();
            } catch (\Throwable $e) {
                $memo = $fetch();
            }
        }

        return collect($memo);
    }

    public function getExistingDataForStep(FcFormStep $step, int $userId): ?object
    {
        return $this->existingDataForStepModel($step, $userId);
    }

    /**
     * Get lookup data for group fields.
     */
    public function getGroupLookupData(Collection $groupFields): array
    {
        $lookups = [];
        foreach ($groupFields as $field) {
            $table = $this->normalizeLookupTable((string) ($field->lookup_table ?? ''));

            if ($field->field_type === 'select' && $field->target_column === 'language_id') {
                $lookups[$field->field_name] = $this->languageMasterLookupRows($field);
                continue;
            }

            if (! $table) {
                continue;
            }

            if (property_exists($field, 'lookup_order_column') && $field->lookup_order_column) {
                $orderColumn = $field->lookup_order_column;
            } elseif (property_exists($field, 'lookup_label_column') && $field->lookup_label_column) {
                $orderColumn = $field->lookup_label_column;
            } elseif ($table === 'language_master') {
                $orderColumn = 'language_name';
            } else {
                $orderColumn = null;
            }

            $lookups[$field->field_name] = $this->cachedLookupRows($table, $orderColumn);
        }
        return $lookups;
    }

    /**
     * Cache key for a reference-table lookup, namespaced by database and by the
     * lookup cache version so fc_flush_lookup_cache() can publish master-data
     * edits instantly instead of waiting out the TTL.
     */
    private function lookupCacheKey(string $suffix): string
    {
        return 'fc_lookup:'.DB::getDatabaseName().':v'.fc_lookup_cache_version().':'.$suffix;
    }

    /**
     * Rows for a reference/master table, de-duplicated within the request and cached
     * across requests.
     *
     * These masters (states, countries, languages, districts, cities, qualifications…)
     * change very rarely but were re-queried once per field: a single Descriptive Roll
     * render fetched language_master 5x, state_master 4x and country_master 2x. Under
     * 200 concurrent users that multiplied into the dominant DB load.
     *
     * Each caller gets a fresh Collection wrapper, but the row objects inside it are the
     * shared cached instances — treat them as read-only and never mutate row properties.
     *
     * @return Collection<int, object>
     */
    private function cachedLookupRows(
        string $table,
        ?string $orderColumn = null,
        ?string $valueColumn = null,
        ?string $labelColumn = null
    ): Collection {
        static $memo = [];

        $key = $table.'|'.($orderColumn ?? '').'|'.($valueColumn ?? '').'|'.($labelColumn ?? '');

        if (! array_key_exists($key, $memo)) {
            $fetch = static function () use ($table, $orderColumn, $valueColumn, $labelColumn) {
                $query = DB::table($table);

                // Select only the columns the dropdown partials actually read — value + label
                // (with the blade's id/name fallbacks), the order column, and the optional
                // country_master_pk used for the state→country cascade — instead of SELECT *.
                // Only restrict when every core column exists; otherwise fall back to all
                // columns so a misconfigured lookup can never turn into a SQL error.
                $value = $valueColumn ?: 'id';
                $label = $labelColumn ?: 'name';
                $core  = array_values(array_unique(array_filter(
                    [$value, $label, $orderColumn],
                    static fn ($c) => is_string($c) && $c !== ''
                )));

                $restrict = $core !== [];
                foreach ($core as $col) {
                    if (! fc_schema_has_column($table, $col)) {
                        $restrict = false;
                        break;
                    }
                }

                if ($restrict) {
                    $select = $core;
                    if (fc_schema_has_column($table, 'country_master_pk')) {
                        $select[] = 'country_master_pk';
                    }
                    $query->select(array_values(array_unique($select)));
                }

                if ($orderColumn !== null && $orderColumn !== '') {
                    $query->orderBy($orderColumn);
                }

                return $query->get()->all();
            };

            $ttl = (int) config('fc.lookup_cache_ttl', 600);

            try {
                $memo[$key] = $ttl > 0
                    ? Cache::remember($this->lookupCacheKey($key), $ttl, $fetch)
                    : $fetch();
            } catch (\Throwable $e) {
                // Cache store unavailable — never fail a page render over a cache miss.
                $memo[$key] = $fetch();
            }
        }

        return collect($memo[$key]);
    }

    /**
     * Rows for language dropdown (language_master). Supports id or legacy pk as the primary key column.
     *
     * @return Collection<int, object>
     */
    private function languageMasterLookupRows(FcFormGroupField $field): Collection
    {
        $pkCol   = $this->languageMasterPrimaryKeyColumn();
        $wantCol = $field->lookup_value_column ?? $pkCol;
        $query   = DB::table('language_master');

        if ($wantCol !== $pkCol) {
            $query->selectRaw("`{$pkCol}` as `{$wantCol}`, language_name");
        } else {
            $query->select($pkCol, 'language_name');
        }
        $query->orderBy('language_name');

        return $query->get();
    }

    private function languageMasterPrimaryKeyColumn(): string
    {
        if (! fc_schema_has_table('language_master')) {
            return 'id';
        }
        $cols = fc_schema_columns('language_master');
        // Legacy Sargam uses pk; some DBs have both id and pk — prefer pk when present so values match seeded rows.
        if (in_array('pk', $cols, true)) {
            return 'pk';
        }
        if (in_array('id', $cols, true)) {
            return 'id';
        }

        return 'id';
    }

    /**
     * Align exists:language_master(s),... with the real key column (legacy tables use pk, FC-only tables use id).
     */
    private function normalizeLanguageMasterExistsInRules(string $rules, FcFormGroupField $field): string
    {
        if ($field->target_column !== 'language_id' || ! preg_match('/exists:\s*language_masters?\s*,/i', $rules)) {
            return $rules;
        }
        $col = $this->languageMasterPrimaryKeyColumn();

        return preg_replace('/exists:\s*language_masters?\s*,\s*\w+/i', 'exists:language_master,' . $col, $rules);
    }

    /**
     * Fragment for manual validation (e.g. legacy Step 3 language tab).
     */
    public function languageMasterExistsRule(): string
    {
        $col = $this->languageMasterPrimaryKeyColumn();

        return 'exists:language_master,' . $col;
    }

    /**
     * Get existing data for a step from its target table.
     *
     * Resolves the step from its slug. Callers that already hold the step model
     * should use getExistingDataForStep() instead, which skips the extra
     * fc_form_steps + fc_form_fields round trip.
     */
    public function getExistingData(string $stepSlug, int $userId): ?object
    {
        $step = $this->getStep($stepSlug);
        if (! $step) {
            return null;
        }

        return $this->existingDataForStepModel($step, $userId);
    }

    /**
     * Same as getExistingData() but for an already-loaded step model.
     */
    private function existingDataForStepModel(FcFormStep $step, int $userId): ?object
    {
        // A flat step can write to several tables (e.g. Descriptive Roll →
        // student_master_firsts + student_master_seconds + knowledge_hindi).
        // Merge every table its fields target so ALL values prefill on
        // review/edit, not just the step's primary target_table.
        $fields = $step->activeFields;

        $tables = [];
        if (filled($step->target_table)) {
            $tables[$step->target_table] = true;
        }
        foreach ($fields as $f) {
            $tbl = $f->target_table ?: $step->target_table;
            if (filled($tbl)) {
                $tables[$tbl] = true;
            }
        }

        $rowsByTable = [];
        foreach (array_keys($tables) as $tbl) {
            if (! fc_schema_has_table($tbl)) {
                continue;
            }
            $uVal = $this->userVal($tbl, $userId);
            if ($uVal === '' || $uVal === null) {
                continue;
            }
            $row = DB::table($tbl)->where($this->userCol($tbl), $uVal)->first();
            if ($row) {
                $rowsByTable[$tbl] = $row;
            }
        }

        if ($rowsByTable === []) {
            return null;
        }

        // Base on the primary target-table row (keeps completion flags etc.).
        $merged = (object) ((array) ($rowsByTable[$step->target_table] ?? []));

        // Each field pulls from its own table — correct even if two tables
        // share a column name.
        foreach ($fields as $f) {
            $col = $f->target_column;
            if (! $col || $col === '_skip') {
                continue;
            }
            $tbl = $f->target_table ?: $step->target_table;
            $row = $rowsByTable[$tbl] ?? null;
            if ($row !== null) {
                $arr = (array) $row;
                if (array_key_exists($col, $arr)) {
                    $merged->{$col} = $arr[$col];
                }
            }
        }

        return $merged;
    }

    /**
     * Get existing rows for a repeatable group.
     */
    public function getExistingGroupRows(FcFormFieldGroup $group, int $userId): Collection
    {
        if ($group->target_table === 'fc_pre_history') {
            $course = $this->registrationPreMedicalCourse($userId);
            $courseMasterPk = app(\App\Services\FC\FcActivityStudentResolver::class)->courseMasterPkFromName($course) ?: null;
            $col = $this->userCol('fc_pre_history');
            $q = DB::table('fc_pre_history')
                ->where($col, $this->userVal('fc_pre_history', $userId));
            if ($courseMasterPk) {
                $q->where('course_master_pk', $courseMasterPk);
            }
            $row = $q->first();

            return $row ? collect([$row]) : collect();
        }

        $t = $group->target_table;
        $uCol = $this->userCol($t);
        $uVal = $this->userVal($t, $userId);
        if ($uVal === '' || $uVal === null) {
            return collect();
        }

        return collect(DB::table($t)->where($uCol, $uVal)->get());
    }

    /**
     * Whether a group tab should show the green "completed" state (at least one stored field value).
     *
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     */
    public function groupRowsHaveMeaningfulData(FcFormFieldGroup $group, Collection $rows): bool
    {
        if ($rows->isEmpty()) {
            return false;
        }

        $fields = $group->activeGroupFields->isNotEmpty()
            ? $group->activeGroupFields
            : $group->groupFields;

        foreach ($rows as $row) {
            foreach ($fields as $field) {
                $col = $field->target_column;
                if (! $col || $col === '_skip') {
                    continue;
                }
                if ($this->isMeaningfulStoredValue($row->{$col} ?? null, $field)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Session/course label for fc_pre_history (matches RegistrationStep3Controller).
     */
    public function registrationPreMedicalCourse(int $userId): string
    {
        $first = StudentMasterFirst::with('session')->where(fc_user_col('student_master_firsts'), fc_user_val('student_master_firsts', $userId))->first();

        $sessionName = trim((string) ($first?->session?->session_name ?? ''));
        if ($sessionName !== '') {
            return $sessionName;
        }

        // Fallback: resolve course name from course_master via the roster record.
        // This handles cases where student_master_firsts.session_id is null (e.g. pre-migration
        // staged-login users who belong to a dynamic-form course set on fc_registration_master).
        $rosterPk = $userId < 0 ? abs($userId) : null;
        if ($rosterPk === null && fc_schema_has_table('fc_registration_master')) {
            // Positive userId post-migration: find roster via user_credentials.user_name
            $userName = fc_user_name_for_id($userId);
            if ($userName) {
                $rosterPk = (int) (\Illuminate\Support\Facades\DB::table('fc_registration_master')
                    ->where('user_id', $userName)
                    ->value('pk') ?? 0);
            }
        }

        if ($rosterPk && fc_schema_has_table('fc_registration_master')) {
            $courseMasterPk = \Illuminate\Support\Facades\DB::table('fc_registration_master')
                ->where('pk', $rosterPk)
                ->value('course_master_pk');
            if ($courseMasterPk && fc_schema_has_table('course_master')) {
                $courseName = trim((string) (\Illuminate\Support\Facades\DB::table('course_master')
                    ->where('pk', $courseMasterPk)
                    ->value('course_name') ?? ''));
                if ($courseName !== '') {
                    return $courseName;
                }
            }
        }

        return '';
    }

    /**
     * Route validated data to correct target tables and save.
     * Handles file uploads as well.
     */
    public function saveStepData(string $stepSlug, int $userId, array $validatedData, $request = null, bool $markStepComplete = true): void
    {
        $step   = $this->getStep($stepSlug);
        if (! $step) {
            return;
        }

        $this->saveStepDataForStep($step, $userId, $validatedData, $request, $markStepComplete);
    }

    /**
     * Upload one document field (per-row Upload button) without marking the step complete.
     */
    public function saveSingleFileField(FcFormStep $step, FcFormField $field, int $userId, $request): void
    {
        if ($field->field_type !== 'file' || ! $request || ! $request->hasFile($field->field_name)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $field->field_name => ['Please choose a file to upload.'],
            ]);
        }

        $targetTable = $field->target_table ?: $step->target_table;
        $path = $this->storeUploadedFieldFile($step, $field, $userId, $request->file($field->field_name));
        $uCol = $this->userCol($targetTable);
        $uVal = $this->userVal($targetTable, $userId);

        // One read, then update or insert — created_at on insert / back-filled if missing,
        // updated_at always. Replaces updateOrInsert + a re-read + a conditional update.
        // Under the trainee's lock: several documents uploaded at once used to each find no
        // row and each insert one (duplicate rows — see FcJoiningUploads).
        \App\Support\FC\FcJoiningUploads::withUserLock($userId, function () use ($field, $path, $targetTable, $uCol, $uVal) {
            $write    = [$field->target_column => $path, 'updated_at' => now()];
            $existing = DB::table($targetTable)->where($uCol, $uVal)->first();
            if ($existing) {
                if (empty($existing->created_at)) {
                    $write['created_at'] = now();
                }
                DB::table($targetTable)->where($uCol, $uVal)->update($write);
            } else {
                $write[$uCol] = $uVal;
                $write['created_at'] = now();
                DB::table($targetTable)->insert($write);
            }
        });
    }

    public function documentStepRequiredFilesSatisfied(FcFormStep $step, int $userId): bool
    {
        $fileFields = $step->activeFields->filter(fn ($f) => $f->field_type === 'file' && $f->is_required);
        if ($fileFields->isEmpty()) {
            return true;
        }

        $t = $step->target_table;
        $row = DB::table($t)->where($this->userCol($t), $this->userVal($t, $userId))->first();
        foreach ($fileFields as $field) {
            $col = $field->target_column ?: $field->field_name;
            if (! $row || blank($row->{$col} ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Mark document step complete when every required file field has a stored path.
     */
    public function syncDocumentStepCompletion(FcFormStep $step, int $userId): void
    {
        if (! $this->documentStepRequiredFilesSatisfied($step, $userId)) {
            return;
        }

        $fileFields = $step->activeFields->filter(fn ($f) => $f->field_type === 'file');
        if ($fileFields->isEmpty()) {
            return;
        }

        $form = $step->form;
        $data = ['updated_at' => now()];
        if ($step->completion_column) {
            $data[$step->completion_column] = 1;
        }

        $t = $step->target_table;
        // Locked, and every row of the trainee updated (not updateOrInsert's LIMIT 1), so an
        // existing duplicate row cannot be left behind with different values.
        \App\Support\FC\FcJoiningUploads::withUserLock($userId, function () use ($t, $data, $userId) {
            $uCol = $this->userCol($t);
            $uVal = $this->userVal($t, $userId);
            if (DB::table($t)->where($uCol, $uVal)->exists()) {
                DB::table($t)->where($uCol, $uVal)->update($data);
            } else {
                DB::table($t)->insert($data + [$uCol => $uVal, 'created_at' => now()]);
            }
        });

        if ($step->tracker_column && $form) {
            $trackerTable = $form->trackerStorageTable();
            $userKey = fc_user_col($trackerTable);
            $trackerKey = [$userKey => fc_user_val($trackerTable, $userId)];
            $trackerData = [$step->tracker_column => 1, 'updated_at' => now()];
            if (fc_schema_has_column($trackerTable, 'form_id')) {
                $trackerKey['form_id'] = $form->id;
                $trackerData['form_id'] = $form->id;
            }
            DB::table($trackerTable)->updateOrInsert($trackerKey, $trackerData);
        }

        app(FcRegistrationRegisteredSyncService::class)->syncForCredentialsUser($userId, $form);
    }

    public function saveStepDataForStep(FcFormStep $step, int $userId, array $validatedData, $request = null, bool $markStepComplete = true): void
    {
        $fields = $step->activeFields;

        foreach ($fields as $field) {
            if ($field->field_type === 'checkbox' && count($field->decoded_options) > 0) {
                $validatedData[$field->field_name] = $validatedData[$field->field_name] ?? [];
            }
        }

        // Group fields by target_table
        $tableData = [];
        // Columns of typed text fields the trainee may clear: an empty value is what they
        // submitted, so it must overwrite the stored one (see the keep-existing guard below).
        $clearable = [];
        foreach ($fields as $field) {
            // Skip fields with _skip target (like confirm fields)
            if ($field->target_column === '_skip') {
                continue;
            }

            $targetTable = $field->target_table ?: $step->target_table;

            if ($field->field_type === 'file') {
                if ($request && $request->hasFile($field->field_name)) {
                    $tableData[$targetTable][$field->target_column] = $this->storeUploadedFieldFile(
                        $step,
                        $field,
                        $userId,
                        $request->file($field->field_name)
                    );
                }
            } elseif ($field->field_type === 'checkbox' && count($field->decoded_options) > 0) {
                $arr = $validatedData[$field->field_name] ?? [];
                $arr = is_array($arr) ? $arr : [];
                $tableData[$targetTable][$field->target_column] = json_encode(array_values($arr), JSON_UNESCAPED_UNICODE);
            } else {
                if (array_key_exists($field->field_name, $validatedData)) {
                    $value = $validatedData[$field->field_name];
                    if ($field->field_type === 'checkbox') {
                        $value = $value ? 1 : 0;
                    } elseif ($field->field_type === 'number' && $value !== null && $value !== '') {
                        $value = fc_numeric_display_value($value);
                    }

                    $value = $this->normalizeValueForColumn(
                        $targetTable,
                        $field->target_column,
                        $value,
                        $field
                    );

                    if ($field->target_column === 'adjustment_required'
                        && ! in_array($field->field_type, ['radio', 'select', 'checkbox'], true)
                        && is_string($validatedData[$field->field_name] ?? null)
                        && strlen(trim((string) $validatedData[$field->field_name])) > 10
                        && empty($tableData[$targetTable]['adjustment_type'] ?? null)) {
                        $tableData[$targetTable]['adjustment_type'] = trim((string) $validatedData[$field->field_name]);
                    }

                    $tableData[$targetTable][$field->target_column] = $value;
                    if (in_array($field->field_type, ['text', 'textarea'], true)) {
                        $clearable[$targetTable][$field->target_column] = true;
                    }
                }
            }
        }

        // Save to each target table — the whole transaction under the trainee's lock, so two
        // saves at once cannot both insert a row (see FcJoiningUploads).
        \App\Support\FC\FcJoiningUploads::withUserLock($userId, fn () => DB::transaction(function () use ($tableData, $clearable, $userId, $step, $markStepComplete) {
            $form = $step->form;

            foreach ($tableData as $table => $data) {
                $uCol = $this->userCol($table);
                $uVal = $this->userVal($table, $userId);
                $data[$uCol] = $uVal;

                $existing = DB::table($table)->where($uCol, $uVal)->first();
                if ($existing) {
                    foreach ($data as $col => $val) {
                        if (in_array($col, [$uCol, 'updated_at', 'created_at'], true)) {
                            continue;
                        }
                        // Keep the stored value when an empty one arrives (e.g. a dropdown whose
                        // options had not loaded) — except for typed text fields, where empty
                        // means the trainee cleared it.
                        if (isset($clearable[$table][$col])) {
                            continue;
                        }
                        if (($val === null || $val === '') && filled($existing->{$col} ?? null)) {
                            unset($data[$col]);
                        }
                    }
                }

                if ($markStepComplete && $table === $step->target_table && $step->completion_column) {
                    $data[$step->completion_column] = 1;
                }

                // Reuse $existing (already read above) to update-or-insert without a second
                // read — skips updateOrInsert's internal SELECT and the re-read. created_at is
                // written on insert and back-filled for legacy rows missing it; updated_at always.
                $write = array_merge($data, ['updated_at' => now()]);
                if ($existing) {
                    if (empty($existing->created_at)) {
                        $write['created_at'] = now();
                    }
                    DB::table($table)->where($uCol, $uVal)->update($write);
                } else {
                    $write['created_at'] = now();
                    DB::table($table)->insert($write);
                }
            }

            if ($markStepComplete && $step->tracker_column) {
                $trackerData = [$step->tracker_column => 1, 'updated_at' => now()];

                if ($step->step_slug === 'step1' || str_contains((string) $step->step_slug, 'step1')) {
                    $step1Data = DB::table('student_master_firsts')->where(fc_user_col('student_master_firsts'), fc_user_val('student_master_firsts', $userId))->first();
                    if ($step1Data) {
                        $trackerData['full_name']    = $step1Data->full_name ?? null;
                        $trackerData['session_id']   = $step1Data->session_id ?? null;
                        $trackerData['cadre']        = $step1Data->cadre ?? null;
                        $serviceCode = DB::table('service_master')->where('pk', $step1Data->service_id ?? 0)->value('service_short_name');
                        $trackerData['service_code'] = $serviceCode;
                    }
                }

                $trackerTable = $form->trackerStorageTable();
                $userKey = fc_user_col($trackerTable);
                $trackerKey = [$userKey => fc_user_val($trackerTable, $userId)];
                if (fc_schema_has_column($trackerTable, 'form_id')) {
                    $trackerKey['form_id'] = $form->id;
                    $trackerData['form_id'] = $form->id;
                }
                DB::table($trackerTable)->updateOrInsert(
                    $trackerKey,
                    $trackerData
                );
            }
        }));

        if ($markStepComplete) {
            $fileFields = $fields->filter(fn ($f) => $f->field_type === 'file');
            if ($fileFields->count() === $fields->count() && $fileFields->isNotEmpty()) {
                $this->syncDocumentStepCompletion($step, $userId);
            }

            app(FcRegistrationRegisteredSyncService::class)->syncForCredentialsUser($userId, $step->form);
        }
    }

    private function storeUploadedFieldFile(FcFormStep $step, FcFormField $field, int $userId, $file): string
    {
        $slug = (string) $step->step_slug;
        $subfolder = match (true) {
            str_contains($slug, 'document') => 'documents',
            $slug === 'bank' || str_contains($slug, 'bank') => 'bank',
            default => '',
        };
        $dir = 'uploads/'.fc_upload_path_segment($userId).($subfolder !== '' ? '/'.$subfolder : '');

        return $file->storeAs(
            $dir,
            $field->field_name.'_'.time().'.'.$file->extension(),
            'public'
        );
    }

    /**
     * Save repeatable group data (delete-and-recreate or upsert).
     */
    public function saveGroupData(FcFormFieldGroup $group, int $userId, array $rows, ?Request $request = null): void
    {
        $fields = $group->activeGroupFields->isNotEmpty()
            ? $group->activeGroupFields
            : $group->groupFields;

        if ($group->target_table === 'fc_pre_history') {
            $this->saveFcPreHistoryGroup($group, $userId, $rows, $fields, $request);

            return;
        }

        foreach ($rows as $i => $_row) {
            foreach ($fields as $field) {
                if ($field->field_type === 'checkbox' && count($field->decoded_options) > 0) {
                    $rows[$i][$field->field_name] = $rows[$i][$field->field_name] ?? [];
                }
            }
        }

        DB::transaction(function () use ($group, $userId, $rows, $fields) {
            $gt = $group->target_table;
            $uCol = $this->userCol($gt);
            $uVal = $this->userVal($gt, $userId);
            $useUpsert = $group->save_mode === 'upsert'
                || in_array($gt, self::SINGLE_ROW_PER_USER_TABLES, true);

            if (! $useUpsert) {
                DB::table($gt)->where($uCol, $uVal)->delete();

                // Build every row first, then insert in a SINGLE statement instead of one
                // INSERT per row. Same rows are written (identical columns per row), just
                // one round-trip instead of N — cheaper under concurrent registration saves.
                $bulk = [];
                foreach ($rows as $row) {
                    $data = [$uCol => $uVal, 'created_at' => now(), 'updated_at' => now()];
                    foreach ($fields as $field) {
                        $value = $row[$field->field_name] ?? null;
                        $data[$field->target_column] = $this->normalizeGroupFieldStoredValue($field, $value);
                    }
                    $bulk[] = $data;
                }
                if ($bulk !== []) {
                    DB::table($gt)->insert($bulk);
                }
            } else {
                // upsert mode (single-row tables like spouse, hobbies, dress sizes)
                $row = count($rows) > 1
                    ? $this->collapseGroupRowsForUpsert($rows, $fields)
                    : ($rows[0] ?? []);
                $data = [$uCol => $uVal, 'updated_at' => now()];
                $hasMeaningful = false;

                foreach ($fields as $field) {
                    $value = $row[$field->field_name] ?? null;
                    $stored = $this->normalizeGroupFieldStoredValue($field, $value);
                    $data[$field->target_column] = $stored;
                    if ($this->isMeaningfulStoredValue($stored, $field)) {
                        $hasMeaningful = true;
                    }
                }

                if (! $hasMeaningful) {
                    DB::table($gt)->where($uCol, $uVal)->delete();

                    return;
                }

                // One read, then update or insert — replaces updateOrInsert + a re-read + a
                // conditional created_at update (3-4 queries -> 2). created_at is written on
                // insert and back-filled for legacy rows missing it; updated_at always. Same result.
                $existing = DB::table($gt)->where($uCol, $uVal)->first();
                if ($existing) {
                    if (empty($existing->created_at)) {
                        $data['created_at'] = now();
                    }
                    DB::table($gt)->where($uCol, $uVal)->update($data);
                } else {
                    $data['created_at'] = now();
                    DB::table($gt)->insert($data);
                }
            }
        });
    }

    /**
     * When a single-row table receives multiple repeatable rows, merge values per field.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function collapseGroupRowsForUpsert(array $rows, Collection $fields): array
    {
        $merged = [];

        foreach ($fields as $field) {
            $parts = [];
            foreach ($rows as $row) {
                $value = $row[$field->field_name] ?? null;
                $stored = $this->normalizeGroupFieldStoredValue($field, $value);
                if ($this->isMeaningfulStoredValue($stored, $field)) {
                    $parts[] = is_array($stored) ? implode(', ', $stored) : (string) $stored;
                }
            }

            if ($parts !== []) {
                $merged[$field->field_name] = count($parts) === 1 ? $parts[0] : implode(', ', $parts);
            }
        }

        return $merged;
    }

    /**
     * @param  mixed  $value
     */
    private function validationErrorKey(string $fieldName, ?string $nestedPrefix): string
    {
        if ($nestedPrefix) {
            return "{$nestedPrefix}.0.{$fieldName}";
        }

        return $fieldName;
    }

    private function multipartTextPayloadLost(Request $request, Collection $fields, ?string $nestedPrefix): bool
    {
        $nonFileFields = $fields->where('field_type', '!=', 'file');
        if ($nonFileFields->isEmpty()) {
            return false;
        }

        $contentLength = (int) $request->server('CONTENT_LENGTH', 0);
        if ($contentLength < 1024) {
            return false;
        }

        $hasAnyFileAttempt = false;
        foreach ($fields->where('field_type', 'file') as $field) {
            if ($this->rawUploadErrorCode($request, $field->field_name, $nestedPrefix) !== null) {
                $hasAnyFileAttempt = true;
                break;
            }
        }

        if (! $hasAnyFileAttempt) {
            return false;
        }

        foreach ($nonFileFields as $field) {
            if ($nestedPrefix) {
                $rows = $request->input($nestedPrefix);
                if (is_array($rows)) {
                    foreach ($rows as $row) {
                        if (is_array($row) && filled($row[$field->field_name] ?? null)) {
                            return false;
                        }
                    }
                }
            } elseif ($request->filled($field->field_name)) {
                return false;
            }
        }

        return true;
    }

    private function resolveUploadedFile(Request $request, string $fieldName, ?string $nestedPrefix): ?\Illuminate\Http\UploadedFile
    {
        if ($nestedPrefix) {
            $rows = $request->file($nestedPrefix);
            if (! is_array($rows)) {
                return null;
            }
            $first = $rows[0] ?? null;

            return is_array($first) ? ($first[$fieldName] ?? null) : null;
        }

        $file = $request->file($fieldName);

        return $file instanceof \Illuminate\Http\UploadedFile ? $file : null;
    }

    private function rawUploadErrorCode(Request $request, string $fieldName, ?string $nestedPrefix): ?int
    {
        if ($nestedPrefix) {
            $files = $_FILES[$nestedPrefix] ?? null;
            if (! is_array($files) || ! isset($files['error'][0][$fieldName])) {
                return null;
            }

            return (int) $files['error'][0][$fieldName];
        }

        if (! isset($_FILES[$fieldName]['error'])) {
            return null;
        }

        return (int) $_FILES[$fieldName]['error'];
    }

    private function uploadErrorMessage(int $phpError, FcFormField|FcFormGroupField $field): string
    {
        $maxLabel = $this->fileUploadMaxLabel($field);

        return match ($phpError) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "{$field->label} is too large. Maximum allowed size is {$maxLabel}.",
            UPLOAD_ERR_PARTIAL => "{$field->label} was only partially uploaded. Please try again.",
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => "{$field->label} could not be saved on the server. Please contact support.",
            default => "{$field->label} could not be uploaded. Please try again.",
        };
    }

    private function fileUploadMaxLabel(FcFormField|FcFormGroupField $field): string
    {
        if (! empty($field->file_max_kb)) {
            $kb = (int) $field->file_max_kb;

            return $kb >= 1024 && $kb % 1024 === 0 ? ($kb / 1024).' MB' : $kb.' KB';
        }

        if ($field->validation_rules && preg_match('/max:(\d+)/', $field->validation_rules, $m)) {
            $kb = (int) $m[1];

            return $kb >= 1024 && $kb % 1024 === 0 ? ($kb / 1024).' MB' : $kb.' KB';
        }

        return '5 MB';
    }

    /**
     * @param  FcFormField|FcFormGroupField  $field
     */
    /**
     * @return string|array<int, mixed> file fields return a rule LIST so the
     *                                  content-verifying rule object can ride along
     */
    private function resolveFieldValidationRules(
        FcFormField|FcFormGroupField $field,
        ?object $existingData = null,
        mixed $existingFilePath = null
    ): string|array {
        if ($field->field_type === 'file') {
            if ($existingFilePath === null && $existingData !== null) {
                $col = $field->target_column ?: $field->field_name;
                $existingFilePath = $existingData->{$col} ?? null;
            }

            return $this->buildFileValidationRules($field, filled($existingFilePath));
        }

        $rules = $field->validation_rules
            ?: ($field->is_required ? 'required' : 'nullable');

        // The "Required" checkbox drives the red star, so when an admin unticks it the
        // field must also stop being required server-side — a leftover plain `required`
        // in the rules text otherwise rejects an empty value the form shows as optional.
        // Only the bare token is swapped; required_if/with/... conditions are kept.
        if (! $field->is_required && is_string($rules)) {
            $rules = implode('|', array_map(
                static fn ($rule) => trim($rule) === 'required' ? 'nullable' : $rule,
                explode('|', $rules)
            ));
        }

        if ($field instanceof FcFormGroupField) {
            $rules = $this->normalizeLanguageMasterExistsInRules($rules, $field);
        }

        $rules = $this->normalizeExistsTableInRules($rules);
        $rules = $this->appendFieldTypeValidationRules($field, $rules);
        $rules = $this->appendDateOfBirthRule($field, $rules);
        $rules = $this->syncChoiceConstraintToSource($field, $rules);

        return $this->cleanValidationRules($rules);
    }

    /**
     * Keep a select/radio field's allow-list constraint aligned with whatever choice
     * source is currently active — because a dynamic form lets admins switch that source
     * at any time and the stale rule left behind rejects otherwise-valid values:
     *
     *  - Now lookup-backed (lookup_table set): values are table keys, so a leftover
     *    manual `in:…` list (e.g. in:Indian,Other) is stale → drop it. The field's
     *    `exists:` rule (if any) still enforces the lookup.
     *  - Now manual options (no lookup_table): a leftover `exists:…` from a former lookup
     *    config is stale → drop it, and keep the `in:…` list in sync with the current
     *    options (e.g. Indian,Other → Indian,RBCS).
     *
     * Both the renderer and validator treat lookup_table presence as the active source,
     * so this detection matches the field's behaviour everywhere.
     *
     * @param  FcFormField|FcFormGroupField  $field
     */
    private function syncChoiceConstraintToSource(FcFormField|FcFormGroupField $field, string $rules): string
    {
        if (! in_array($field->field_type, ['select', 'radio'], true)) {
            return $rules;
        }

        // Lookup-backed now → strip any leftover manual allow-list.
        if (filled($field->lookup_table ?? null)) {
            $rules = preg_replace('/\|?\bin:[^|]*/', '', $rules) ?? $rules;

            // Keep the existence check bound to the CURRENT lookup config, always — the admin
            // can repoint a field to a different table/value-column at any time and the rule
            // must follow, never a stale per-field table. Only the table+column are derived;
            // the rest of the rule (required, etc.) is preserved.
            if (preg_match('/\bexists:\s*([^,\s|]+)\s*,\s*([^|,\s]+)/', $rules, $m)) {
                // language_id fields have their key column resolved upstream
                // (normalizeLanguageMasterExistsInRules) because language_master mixes pk/id —
                // keep that column; everyone else uses the field's configured value column.
                $column = ($field->target_column === 'language_id')
                    ? trim($m[2])
                    : (filled($field->lookup_value_column ?? null) ? $field->lookup_value_column : trim($m[2]));

                $rules = preg_replace('/\bexists:[^|]*/', 'exists:'.$field->lookup_table.','.$column, $rules) ?? $rules;
            }

            return $rules;
        }

        // Manual now → strip any leftover lookup existence check.
        $rules = preg_replace('/\|?\bexists:[^|]*/', '', $rules) ?? $rules;

        // Only keep an explicit allow-list in sync; if there is none, leave the rule as-is.
        if (! preg_match('/\bin:[^|]*/', $rules)) {
            return $rules;
        }

        $allowed = collect($field->decoded_options ?? [])
            ->pluck('value')
            ->map(fn ($v) => (string) $v)
            ->filter(fn ($v) => $v !== '')
            ->values();

        if ($allowed->isEmpty()) {
            // Options were cleared — drop the stale allow-list rather than reject everything.
            return preg_replace('/\|?\bin:[^|]*/', '', $rules) ?? $rules;
        }

        return preg_replace('/\bin:[^|]*/', 'in:'.$allowed->implode(','), $rules) ?? $rules;
    }

    /**
     * @param  FcFormField|FcFormGroupField  $field
     */
    /**
     * @return array<int, mixed> rule list (ends with the content-verifying rule)
     */
    private function buildFileValidationRules(FcFormField|FcFormGroupField $field, bool $hasExistingUpload): array
    {
        $rules = $field->validation_rules ?: ($field->is_required ? 'required' : 'nullable');

        if ($hasExistingUpload) {
            $rules = preg_replace('/\brequired\b/', 'nullable', $rules) ?? $rules;
        }

        $maxKb = $this->resolveFileMaxKb($field);
        $ext = $field->file_extensions ?: 'jpeg,jpg,png,pdf';

        if (! preg_match('/\b(file|image)\b/', $rules)) {
            $rules .= str_contains(strtolower($ext), 'pdf') && ! str_contains(strtolower($ext), 'jpg')
                ? '|file'
                : '|image';
        }

        if (! preg_match('/\bmimes:/', $rules)) {
            $rules .= '|mimes:'.str_replace(' ', '', $ext);
        }

        // Never promise more than php.ini accepts: a file above upload_max_filesize
        // is discarded before validation runs, which reads to the trainee as a
        // form that silently did nothing (CWE-434 retest finding on row 1).
        $maxKb = SafeUploadedDocument::maxKilobytes($maxKb);

        if (preg_match('/max:\d+/', $rules)) {
            $rules = preg_replace('/max:\d+/', 'max:'.$maxKb, $rules) ?? $rules;
        } else {
            $rules .= '|max:'.$maxKb;
        }

        // Reject a name carrying more than one extension (e.g. "Document1.txt.pdf.pdf"
        // or "scan.jpg.pdf") on the FC form steps. SafeUploadedDocument only blocks a
        // *script* extension anywhere in the name; a VAPT "double extension" finding also
        // covers benign stacks like .txt.pdf, so this closure enforces a single extension.
        // Scoped here (form-steps path) so other FC uploads are not affected.
        $singleExtensionOnly = function ($attribute, $value, $fail) {
            if ($value instanceof \Illuminate\Http\UploadedFile
                    && $this->hasMultipleFileExtensions((string) $value->getClientOriginalName())) {
                $fail('The file name has more than one extension (e.g. "name.txt.pdf"). '
                    . 'Rename it to a single extension like "name.pdf" and upload again.');
            }
        };

        // `mimes` only maps the guessed MIME back to an extension. SafeUploadedDocument
        // is what verifies the bytes actually are that type, rejects a script
        // extension anywhere in the submitted name, and blocks image/PHP polyglots.
        return array_merge(
            explode('|', $this->cleanValidationRules($rules)),
            [$singleExtensionOnly, new SafeUploadedDocument(explode(',', str_replace(' ', '', $ext)))]
        );
    }

    /**
     * True when the submitted file name carries more than one extension — a
     * "double extension" like "Document1.txt.pdf.pdf" or "scan.jpg.pdf". We count
     * dot-segments (after the base name) that are recognised file extensions; two
     * or more means a stacked extension. Names with incidental dots in the base
     * ("Dr. Smith CV.pdf", "invoice.2024.pdf") have only one real extension and pass.
     */
    private function hasMultipleFileExtensions(string $name): bool
    {
        $name = basename(str_replace('\\', '/', $name));
        $segments = explode('.', strtolower($name));

        // "file.ext" = 2 segments = a single extension; nothing stacked.
        if (count($segments) < 3) {
            return false;
        }

        array_shift($segments); // drop the base name; only trailing segments can be extensions

        $known = [
            'pdf', 'txt', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'rtf', 'odt', 'ods',
            'jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg', 'tif', 'tiff', 'heic',
            'zip', 'rar', '7z', 'gz', 'tar', 'bz2',
            'php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'exe', 'com', 'bat', 'cmd', 'sh',
            'bash', 'js', 'mjs', 'html', 'htm', 'xhtml', 'asp', 'aspx', 'jsp', 'pl', 'py', 'rb',
            'dll', 'msi', 'jar', 'vbs', 'ps1',
        ];

        $extCount = 0;
        foreach ($segments as $segment) {
            if (in_array(trim($segment), $known, true)) {
                $extCount++;
            }
        }

        return $extCount >= 2;
    }

    /**
     * @param  FcFormField|FcFormGroupField  $field
     */
    private function resolveFileMaxKb(FcFormField|FcFormGroupField $field): int
    {
        if (! empty($field->file_max_kb)) {
            return (int) $field->file_max_kb;
        }

        if ($field->validation_rules && preg_match('/max:(\d+)/', $field->validation_rules, $m)) {
            return (int) $m[1];
        }

        return 5120;
    }

    private function normalizeLookupTable(string $table): string
    {
        $aliases = [
            'language_masters' => 'language_master',
            'country_masters' => 'country_master',
            'state_masters' => 'state_master',
            'district_masters' => 'district_master',
            'state_district_masters' => 'state_district_mapping',
            'qualification_masters' => 'qualification_master',
            'religion_masters' => 'religion_master',
            'category_masters' => 'category_master',
        ];

        return $aliases[$table] ?? $table;
    }

    private function normalizeExistsTableInRules(string $rules): string
    {
        $map = [
            'language_masters' => 'language_master',
            'country_masters' => 'country_master',
            'state_masters' => 'state_master',
            'district_masters' => 'district_master',
            'state_district_masters' => 'state_district_mapping',
        ];

        foreach ($map as $from => $to) {
            $rules = preg_replace('/exists:\s*'.preg_quote($from, '/').'\s*,/i', 'exists:'.$to.',', $rules) ?? $rules;
        }

        return $rules;
    }

    /**
     * @param  FcFormField|FcFormGroupField  $field
     */
    private function appendFieldTypeValidationRules(FcFormField|FcFormGroupField $field, string $rules): string
    {
        if ($field->field_type === 'number') {
            if (! preg_match('/\b(numeric|integer|digits|decimal)\b/', $rules)) {
                $rules .= '|numeric';
            }

            return $rules;
        }

        if (in_array($field->field_type, ['text', 'textarea'], true)) {
            if (! preg_match('/\b(regex|alpha_num|alpha_dash)\b/', $rules)) {
                $rules .= '|string';
            }
        }

        if ($field->field_type === 'email' && ! preg_match('/\bemail\b/', $rules)) {
            $rules .= '|email';
        }

        if (preg_match('/\balpha_num\b/', $rules) === 0
            && preg_match('/regex:.*\[A-Z\]\{5\}/i', $rules)) {
            // PAN-style fields already have regex
        } elseif (str_contains(strtolower((string) $field->field_name), 'pan')
            && ! preg_match('/\bregex:/', $rules)) {
            $rules .= '|regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/';
        }

        // Reject HTML / angle brackets in ANY user-supplied value (CWE-20 / CWE-79),
        // not only free-text — this also covers select / date / radio inputs that can
        // be tampered with (e.g. via the browser or a searchable dropdown). Non-string
        // values (checkbox arrays, uploaded files) pass the rule untouched, so it is
        // safe across field types; number fields already returned above with a numeric
        // rule. Existing data is unaffected — only new submissions are validated.
        if ($field->field_type !== 'file' && ! preg_match('/\bno_html\b/', $rules)) {
            $rules .= '|no_html';
        }

        return $rules;
    }

    /**
     * @param  FcFormField|FcFormGroupField  $field
     */
    private function appendDateOfBirthRule(FcFormField|FcFormGroupField $field, string $rules): string
    {
        $col = strtolower((string) ($field->target_column ?? $field->field_name ?? ''));
        if ($field->field_type !== 'date' || ! in_array($col, ['date_of_birth', 'dob'], true)) {
            return $rules;
        }

        $maxDob = now()->subYears(15)->format('Y-m-d');
        if (preg_match('/\bbefore_or_equal:/', $rules)) {
            return preg_replace('/before_or_equal:[^\|]+/', 'before_or_equal:'.$maxDob, $rules) ?? $rules;
        }
        if (preg_match('/\bbefore:/', $rules) && ! preg_match('/\bbefore_or_equal:/', $rules)) {
            return preg_replace('/before:[^\|]+/', 'before_or_equal:'.$maxDob, $rules) ?? $rules;
        }

        return $rules.'|date|before_or_equal:'.$maxDob;
    }

    private function cleanValidationRules(string $rules): string
    {
        $rules = trim($rules, '|');
        $rules = preg_replace('/\|{2,}/', '|', $rules) ?? $rules;

        return $rules;
    }

    private function isMeaningfulStoredValue(mixed $value, FcFormGroupField $field): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if ($field->field_type === 'checkbox') {
            $opts = $field->decoded_options ?? [];
            if (count($opts) > 0) {
                if (is_string($value)) {
                    $decoded = json_decode($value, true);

                    return is_array($decoded) && $decoded !== [];
                }

                return is_array($value) && $value !== [];
            }

            return (bool) $value;
        }

        if (is_string($value) && trim($value) === '') {
            return false;
        }

        return true;
    }

    /**
     * @param  mixed  $value
     * @return mixed
     */
    private function normalizeGroupFieldStoredValue(FcFormGroupField $field, $value)
    {
        if ($field->field_type === 'checkbox') {
            $opts = $field->decoded_options ?? [];
            if (count($opts) > 0) {
                $arr = is_array($value) ? $value : [];

                return json_encode(array_values($arr), JSON_UNESCAPED_UNICODE);
            }

            return $value ? 1 : 0;
        }
        if ($field->field_type === 'number' && $value !== null && $value !== '') {
            return fc_numeric_display_value($value);
        }

        return $value;
    }

    /**
     * fc_pre_history uses (userid, course) not username alone; optional file upload.
     *
     * @param  \Illuminate\Support\Collection<int, FcFormGroupField>  $fields
     */
    private function saveFcPreHistoryGroup(
        FcFormFieldGroup $group,
        int $userId,
        array $rows,
        Collection $fields,
        ?Request $request
    ): void {
        $course = $this->registrationPreMedicalCourse($userId);
        $row = $rows[0] ?? [];
        $uCol = $this->userCol('fc_pre_history');
        $uVal = $this->userVal('fc_pre_history', $userId);

        foreach ($fields as $field) {
            if ($field->field_type === 'checkbox' && count($field->decoded_options) > 0) {
                $row[$field->field_name] = $row[$field->field_name] ?? [];
            }
        }

        $courseMasterPk = app(\App\Services\FC\FcActivityStudentResolver::class)->courseMasterPkFromName($course) ?: null;

        $existing = FcPreHistory::where($uCol, $uVal)
            ->when($courseMasterPk, fn ($q) => $q->where('course_master_pk', $courseMasterPk))
            ->first();

        $payload = [
            $uCol             => $uVal,
            'course_master_pk'=> $courseMasterPk,
            'status'          => 1,
        ];

        foreach ($fields as $field) {
            if ($field->field_type === 'file') {
                continue;
            }
            $value = $row[$field->field_name] ?? null;
            if ($field->field_type === 'checkbox') {
                $opts = $field->decoded_options ?? [];
                if (count($opts) > 0) {
                    $arr = is_array($value) ? $value : [];
                    $value = json_encode(array_values($arr), JSON_UNESCAPED_UNICODE);
                } else {
                    $value = $value ? 1 : 0;
                }
            } elseif ($field->field_type === 'number' && $value !== null && $value !== '') {
                $value = fc_numeric_display_value($value);
            }
            $payload[$field->target_column] = $value;
        }

        $docPath = $existing?->doc_path;
        $fileField = $fields->first(fn ($f) => $f->field_type === 'file');
        if ($request && $fileField) {
            $fileKey = $group->group_name.'.0.'.$fileField->field_name;
            if ($request->hasFile($fileKey)) {
                $file = $request->file($fileKey);
                if ($file->isValid()) {
                    $stored = $file->storeAs(
                        'fc/pre_history',
                        // Extension derived from validated content, not the client name (CWE-434).
                        $userId.'_'.uniqid('', true).'.'.$file->extension(),
                        'public'
                    );
                    $docPath = 'storage/'.$stored;
                }
            }
        }
        if ($fileField) {
            $payload[$fileField->target_column] = $docPath;
        }

        FcPreHistory::updateOrCreate(
            [$uCol => $uVal, 'course_master_pk' => $courseMasterPk],
            $payload
        );
    }

    /**
     * Coerce submitted values to match DB column types (e.g. tinyint yes/no flags).
     */
    protected function normalizeValueForColumn(
        string $table,
        string $column,
        mixed $value,
        FcFormField $field
    ): mixed {
        if ($value === null || $value === '') {
            return $value;
        }

        if (in_array($field->field_type, ['select', 'radio'], true) && $field->lookup_table) {
            $type = $this->getColumnType($table, $column);
            if ($type !== null && in_array($type, ['smallint', 'integer', 'int', 'bigint', 'tinyint'], true)) {
                return is_numeric($value) ? (int) $value : $value;
            }
        }

        $type = $this->getColumnType($table, $column);
        if ($type === null) {
            return $value;
        }

        if ($field->field_type === 'checkbox' && count($field->decoded_options ?? []) === 0) {
            return $this->coerceToBoolInt($value) ? 1 : 0;
        }

        if (in_array($type, ['smallint', 'integer', 'int', 'bigint'], true)) {
            return is_numeric($value) ? (int) $value : $value;
        }

        if (in_array($type, ['tinyint', 'boolean', 'bool'], true)) {
            if (str_ends_with($column, '_id') || $field->lookup_table) {
                return is_numeric($value) ? (int) $value : $value;
            }

            return $this->coerceToBoolInt($value) ? 1 : 0;
        }

        return $value;
    }

    protected function getColumnType(string $table, string $column): ?string
    {
        $key = $table.'.'.$column;
        if (! array_key_exists($key, self::$columnTypeCache)) {
            if (! fc_schema_has_table($table) || ! fc_schema_has_column($table, $column)) {
                self::$columnTypeCache[$key] = null;
            } else {
                self::$columnTypeCache[$key] = $this->cachedColumnType($table, $column);
            }
        }

        return self::$columnTypeCache[$key];
    }

    /**
     * Read column data type without Doctrine DBAL (Schema::getColumnType requires it).
     */
    protected function fetchMysqlColumnType(string $table, string $column): ?string
    {
        if (! preg_match('/^[a-zA-Z0-9_]+$/', $table) || ! preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
            return null;
        }

        $row = DB::selectOne(
            'SELECT DATA_TYPE AS data_type
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
             LIMIT 1',
            [$table, $column]
        );

        if (! $row || empty($row->data_type)) {
            return null;
        }

        return strtolower((string) $row->data_type);
    }

    /**
     * Column data type, cached ACROSS requests (keyed by the schema cache version so a
     * runtime ALTER still invalidates it, with a TTL backstop). Without this the per-field
     * type check runs a fresh information_schema query per column on every save — the
     * dominant cost of saving a wide step (e.g. Descriptive Roll ~200 metadata queries).
     * fc_schema_has_* already guards existence, so only real columns reach here.
     */
    protected function cachedColumnType(string $table, string $column): ?string
    {
        $ttl = (int) config('fc.schema_cache_ttl', 86400);
        $ttl = $ttl > 0 ? $ttl : 86400;
        $cacheKey = 'fc_col_type:'.DB::getDatabaseName().':v'.fc_schema_cache_version().':'.$table.'.'.$column;

        try {
            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }

            // Only ever cache a real result — never persist a null (a transient failure or a
            // missing column), so a hiccup can't poison the type for the whole TTL (cf. F-02).
            $type = $this->fetchMysqlColumnType($table, $column);
            if ($type !== null) {
                Cache::put($cacheKey, $type, $ttl);
            }

            return $type;
        } catch (\Throwable $e) {
            return $this->fetchMysqlColumnType($table, $column);
        }
    }

    protected function coerceToBoolInt(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value !== 0;
        }

        $s = strtolower(trim((string) $value));

        if (in_array($s, ['1', 'yes', 'y', 'true', 'on'], true)) {
            return true;
        }
        if (in_array($s, ['0', 'no', 'n', 'false', 'off', 'none', 'na', 'n/a'], true)) {
            return false;
        }
        if (str_starts_with($s, 'no')) {
            return false;
        }
        if (str_starts_with($s, 'yes')) {
            return true;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $filtered ?? false;
    }
}
