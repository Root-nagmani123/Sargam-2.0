<?php

namespace App\Services\FC;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Fills empty student_master columns of migrated FC trainees from their FC registration forms.
 *
 * Why this exists: the roster → student_master migration (StudentImportController::migrate)
 * copies fc_registration_master columns, but the FC registration form saves its answers to
 * student_master_firsts / student_master_seconds / student_knowledge_hindi_masters. So every
 * migrated trainee arrives in student_master with no photo, DOB, address, category … and every
 * screen that reads student_master (Who's Who, profile photo, …) shows N/A.
 *
 * Rules, in order of importance:
 *
 *  1. Right person. A form row is keyed by user_credentials.pk, and that id space overlaps the
 *     roster pk space, so a form row can belong to a different human. A row is used only when
 *     its email or mobile is this trainee's own. Otherwise the trainee is "blocked", untouched.
 *  2. Never overwrite. Only empty columns (NULL, '', and 0 for integer columns) are written, and
 *     the guard is inside the UPDATE itself, so a value written concurrently is never replaced.
 *  3. Never truncate. A value longer than the column is skipped, not cut.
 *  4. Undoable. Every write is logged with the value it replaced (student_master_sync_changes).
 */
class StudentMasterSyncService
{
    public const GROUPS = [
        'identity' => 'Identity & contact',
        'photo' => 'Photo',
        'personal' => 'Personal',
        'address' => 'Permanent address',
        'postal' => 'Present (postal) address',
        'domicile' => 'Domicile & birth',
        'family' => 'Family & guardian',
        'language' => 'Language / medium',
    ];

    private const BATCH = 200;

    private const PHOTO_DIR = 'form-uploads/photo';

    private const PHOTO_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /** Source table aliases used in the mapping. */
    private const SOURCES = [
        'f' => 'student_master_firsts',
        's' => 'student_master_seconds',
        'h' => 'student_knowledge_hindi_masters',
    ];

    /**
     * student_master column => [group, label, type, source(s), options].
     *
     * Types: text | int | date | concat | map | fk | lookup_name | category | nationality | photo.
     * fk: the source holds an id of the named table; it is copied only if that id exists there.
     * lookup_name: the source holds an id; the stored value is its label, resolved through the
     *              lookup the trainee's own form declares in fc_form_fields.
     */
    private const MAP = [
        // identity & contact
        'first_name' => ['identity', 'First name', 'text', 'f.first_name'],
        'middle_name' => ['identity', 'Middle name', 'text', 'f.middle_name'],
        'last_name' => ['identity', 'Last name', 'text', 'f.last_name'],
        'display_name' => ['identity', 'Display name', 'concat', ['f.first_name', 'f.middle_name', 'f.last_name'], ' '],
        'hindiname' => ['identity', 'Name in Hindi', 'text', 'f.full_name_hindi'],
        'dob' => ['identity', 'Date of birth', 'date', 'f.date_of_birth'],
        'gender' => ['identity', 'Gender', 'text', 'f.gender'],
        'email' => ['identity', 'Email', 'text', 'f.email'],
        'contact_no' => ['identity', 'Mobile', 'text', 'f.mobile_no'],
        'pemail_id' => ['identity', 'Alternate email', 'text', 'f.alt_email'],
        'pan_card' => ['identity', 'PAN', 'text', 'f.pan_card'],
        'passport_no' => ['identity', 'Passport no.', 'text', 'f.passport_no'],
        'instagram_id' => ['identity', 'Instagram', 'text', 'f.instagram_id'],
        'twitter_id' => ['identity', 'Twitter', 'text', 'f.twitter_id'],
        'background' => ['identity', 'Background', 'text', 'f.background'],

        // photo
        'photo_path' => ['photo', 'Photograph', 'photo', 'f.photo_path'],

        // personal
        'admission_category_pk' => ['personal', 'Category', 'category', 's.category_id'],
        'religion_master_pk' => ['personal', 'Religion', 'fk', 's.religion_id', ['religion_master', 'pk']],
        'nationality' => ['personal', 'Nationality', 'nationality', 's.nationality'],
        'merital_status' => ['personal', 'Marital status', 'text', 's.marital_status'],
        'blood_group' => ['personal', 'Blood group', 'text', 's.blood_group'],
        'height' => ['personal', 'Height (cm)', 'int', 's.height_cm'],
        'weight' => ['personal', 'Weight (kg)', 'int', 's.weight_kg'],
        'dietary' => ['personal', 'Dietary preference', 'map', 's.dietary_preference', ['vegetarian' => 'Veg', 'non-vegetarian' => 'Non-Veg', '*' => true]],
        // legacy coding: 1 = Yes, 2 = No
        'highattitude_trek' => ['personal', 'High-altitude condition', 'map', 's.high_altitude_condition', ['yes' => 1, 'no' => 2]],
        'highattremarks' => ['personal', 'High-altitude remarks', 'text', 's.high_altitude_remarks'],
        'no_of_attempt' => ['personal', 'CSE attempts', 'int', 's.cse_attempts'],
        'highest_stream_pk' => ['personal', 'Highest stream', 'fk', 's.highest_stream_id', ['highest_stream', 'pk']],
        'last_service_pk' => ['personal', 'Previous service', 'fk', 's.previous_service_id', ['service_master', 'pk']],

        // permanent address
        'address' => ['address', 'Address', 'concat', ['s.perm_address_line1', 's.perm_address_line2'], ', '],
        'city' => ['address', 'City', 'text', 's.perm_city_name'],
        'city_type' => ['address', 'City type', 'text', 's.perm_city'],
        'country_master_pk' => ['address', 'Country', 'fk', 's.perm_country_id', ['country_master', 'pk']],
        'pin_code' => ['address', 'PIN code', 'text', 's.perm_pincode'],

        // present (postal) address
        'postal_address' => ['postal', 'Postal address', 'concat', ['s.pres_address_line1', 's.pres_address_line2'], ', '],
        'postal_city' => ['postal', 'Postal city', 'text', 's.pres_city_name'],
        'pcity_type' => ['postal', 'Postal city type', 'text', 's.pres_city'],
        'postal_state_pk' => ['postal', 'Postal state', 'fk', 's.pres_state_id', ['state_master', 'pk']],
        'postal_country_pk' => ['postal', 'Postal country', 'fk', 's.pres_country_id', ['country_master', 'pk']],
        'postal_pin_code' => ['postal', 'Postal PIN code', 'text', 's.pres_pincode'],

        // domicile & birth — state_master_pk is the domicile state in legacy data
        // (1,342 of 1,364 legacy rows with both set have them equal) and Who's Who shows it as "Domicile".
        'state_master_pk' => ['domicile', 'State (domicile)', 'fk', 's.domicile_state_id', ['state_master', 'pk']],
        'domicile_state_pk' => ['domicile', 'Domicile state', 'fk', 's.domicile_state_id', ['state_master', 'pk']],
        'birth_state' => ['domicile', 'Birth state', 'lookup_name', 's.birth_state_id'],
        'birth_distict' => ['domicile', 'Birth district', 'text', 's.birth_district'],
        'birth_city_village_name' => ['domicile', 'Birth city / village', 'text', 's.birth_city'],

        // family & guardian
        'father_fname' => ['family', "Father's first name", 'text', 's.father_first_name'],
        'father_mname' => ['family', "Father's middle name", 'text', 's.father_middle_name'],
        'father_lname' => ['family', "Father's last name", 'text', 's.father_last_name'],
        'father_profession' => ['family', "Father's profession", 'lookup_name', 's.father_profession_id'],
        'father_qualification' => ['family', "Father's qualification", 'lookup_name', 's.father_qualification_id'],
        'family_annual_income' => ['family', "Father's annual income", 'text', 's.father_annual_income'],
        'mother_firstname' => ['family', "Mother's first name", 'text', 's.mother_first_name'],
        'mother_middlename' => ['family', "Mother's middle name", 'text', 's.mother_middle_name'],
        'mother_lastname' => ['family', "Mother's last name", 'text', 's.mother_last_name'],
        'mother_name' => ['family', "Mother's name", 'concat', ['s.mother_first_name', 's.mother_middle_name', 's.mother_last_name'], ' '],
        'mother_profession' => ['family', "Mother's profession", 'lookup_name', 's.mother_profession_id'],
        'mother_qualification' => ['family', "Mother's qualification", 'lookup_name', 's.mother_qualification_id'],
        'mother_annualincom' => ['family', "Mother's annual income", 'text', 's.mother_annual_income'],
        'guardian_firstname' => ['family', "Guardian's first name", 'text', 's.guardian_first_name'],
        'guardian_middlename' => ['family', "Guardian's middle name", 'text', 's.guardian_middle_name'],
        'guardian_lastname' => ['family', "Guardian's last name", 'text', 's.guardian_last_name'],
        'guardian_contact' => ['family', "Guardian's contact", 'text', 's.guardian_contact_no'],
        'guardian_email' => ['family', "Guardian's email", 'text', 's.guardian_email'],
        // legacy coding: 1 = Yes, 2 = No
        'isspouse' => ['family', 'Spouse details given', 'map', 's.guardian_or_spouse', ['spouse' => 1, 'guardian' => 2]],

        // language / medium — language_master ids, as legacy rows store them
        'pre_university_medium' => ['language', 'Medium in class 12', 'fk', 'h.medium_12th', ['language_master', 'pk']],
        'university_medium' => ['language', 'Medium in graduation', 'fk', 'h.medium_graduation', ['language_master', 'pk']],
        'upsc_exam_medium' => ['language', 'UPSC exam medium', 'fk', 'h.medium_civil_service', ['language_master', 'pk']],
        'upsc_viva_medium' => ['language', 'UPSC viva medium', 'fk', 'h.viva_language', ['language_master', 'pk']],
        'mother_Lang' => ['language', 'Mother tongue', 'fk', 'h.mother_tongue', ['language_master', 'pk']],
    ];

    /** @var array<string, array{type: string, max: ?int}>|null */
    private ?array $targetColumns = null;

    /** @var array<string, array<int, string>> */
    private array $sourceColumns = [];

    /** @var array<string, array<string, true>> table => set of existing ids */
    private array $idSets = [];

    /** @var array<string, array<string, string>> "table|key|label" => id => label */
    private array $labelSets = [];

    /** @var array<string, array<int|string, array{0:string,1:string,2:string}>>|null source column => form_id => lookup */
    private ?array $formLookups = null;

    /** @var array<string, int>|null */
    private ?array $categoryByName = null;

    /** @var array<int, string> student_master columns declared ON UPDATE CURRENT_TIMESTAMP */
    private array $autoUpdated = [];

    private int|null|false $indiaPk = false;

    // ------------------------------------------------------------------ reading

    /**
     * Migrated FC trainees: a student_master row whose login exists in user_credentials as a
     * student linked back to that same row, and whose username is on the FC roster.
     */
    public function baseQuery(): Builder
    {
        $rosterLogins = DB::table('fc_registration_master')
            ->whereNotNull('user_id')
            ->selectRaw('TRIM(user_id)');

        $latestTracker = DB::table('student_masters')
            ->selectRaw('user_id, MAX(id) AS max_id')
            ->groupBy('user_id');

        return DB::table('student_master as sm')
            ->join('user_credentials as uc', function ($j) {
                $j->on('uc.user_name', '=', 'sm.user_id')
                    ->on('uc.user_id', '=', 'sm.pk')
                    ->where('uc.user_category', '=', 'S');
            })
            ->whereIn('sm.user_id', $rosterLogins)
            ->leftJoin('student_master_firsts as f', 'f.user_id', '=', 'uc.pk')
            ->leftJoin('student_master_seconds as s', 's.user_id', '=', 'uc.pk')
            ->leftJoin('student_knowledge_hindi_masters as h', 'h.user_id', '=', 'uc.pk')
            ->leftJoinSub($latestTracker, 'tl', 'tl.user_id', '=', 'uc.pk')
            ->leftJoin('student_masters as tr', 'tr.id', '=', 'tl.max_id')
            ->leftJoin('course_master as cm', 'cm.pk', '=', 'sm.course_master_pk')
            ->leftJoin('service_master as sv', 'sv.pk', '=', 'sm.service_master_pk');
    }

    /**
     * @param  array{course?: mixed, services?: mixed, search?: mixed, pks?: array<int,int>}  $filters
     */
    public function loadRows(array $filters = []): Collection
    {
        $q = $this->baseQuery()->select($this->selectList())->orderBy('sm.pk');

        if (! empty($filters['pks'])) {
            $q->whereIn('sm.pk', array_map('intval', (array) $filters['pks']));
        }
        if (! empty($filters['course'])) {
            $q->where('sm.course_master_pk', (int) $filters['course']);
        }
        $services = array_filter(array_map('intval', (array) ($filters['services'] ?? [])));
        if ($services) {
            $q->whereIn('sm.service_master_pk', $services);
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $q->where(function ($w) use ($like) {
                $w->where('sm.user_id', 'like', $like)
                    ->orWhere('sm.display_name', 'like', $like)
                    ->orWhere('sm.first_name', 'like', $like)
                    ->orWhere('sm.last_name', 'like', $like)
                    ->orWhere('sm.email', 'like', $like)
                    ->orWhere('sm.contact_no', 'like', $like)
                    ->orWhere('uc.email_id', 'like', $like)
                    ->orWhere('uc.mobile_no', 'like', $like)
                    ->orWhere('cm.couse_short_name', 'like', $like)
                    ->orWhere('sv.service_short_name', 'like', $like);
            });
        }

        return $q->get();
    }

    /** @return array<int, \Illuminate\Database\Query\Expression|string> */
    private function selectList(): array
    {
        $cols = [
            'sm.pk as sm_pk', 'sm.user_id as login', 'sm.course_master_pk', 'sm.service_master_pk',
            'uc.pk as uc_pk', 'uc.email_id as uc_email', 'uc.mobile_no as uc_mobile',
            'f.id as f_id', 's.id as s_id', 'h.id as h_id', 'tr.form_id as form_id',
            'cm.course_name', 'cm.couse_short_name as course_short',
            'sv.service_name', 'sv.service_short_name as service_short',
        ];

        // every student_master column the mapping targets (plus email/contact for identity)
        $targets = array_unique(array_merge(array_keys(self::MAP), ['email', 'contact_no', 'display_name', 'first_name', 'last_name']));
        foreach ($targets as $col) {
            if ($this->targetColumn($col)) {
                $cols[] = "sm.$col as sm__$col";
            }
        }

        // every source column referenced, if it exists in this environment
        $sources = ['f.email', 'f.mobile_no'];
        foreach (self::MAP as $spec) {
            foreach ((array) $spec[3] as $ref) {
                $sources[] = $ref;
            }
        }
        foreach (array_unique($sources) as $ref) {
            if ($this->sourceExists($ref)) {
                $cols[] = $ref.' as '.str_replace('.', '__', $ref);
            }
        }

        return $cols;
    }

    // ------------------------------------------------------------------ planning

    /**
     * What the sync would do for each row, without writing anything.
     *
     * @param  array<int, string>  $groups
     * @return array<int, array<string, mixed>>
     */
    public function plan(Collection $rows, array $groups): array
    {
        $groups = $this->normaliseGroups($groups);

        $out = [];
        foreach ($rows as $row) {
            $out[] = $this->planRow($row, $groups);
        }

        return $out;
    }

    /** @param array<int, string> $groups */
    private function planRow(object $row, array $groups): array
    {
        $name = trim((string) ($row->{'sm__display_name'} ?? '')) !== ''
            ? trim((string) $row->{'sm__display_name'})
            : trim(($row->{'sm__first_name'} ?? '').' '.($row->{'sm__last_name'} ?? ''));

        $result = [
            'pk' => (int) $row->sm_pk,
            'login' => (string) $row->login,
            'name' => $name !== '' ? $name : (string) $row->login,
            'course' => $row->course_short ?: ($row->course_name ?: ''),
            'service' => $row->service_short ?: ($row->service_name ?: ''),
            'status' => 'needs',
            'reason' => '',
            'fill_count' => 0,
            'fill_groups' => [],
            'empty_count' => 0,
            'fc_photo' => $this->sourceExists('f.photo_path') ? ($row->{'f__photo_path'} ?? null) : null,
            'sm_photo' => $row->{'sm__photo_path'} ?? null,
            'changes' => [],
        ];

        if (! $row->f_id) {
            $result['status'] = 'no_form';
            $result['reason'] = 'No FC registration (step 1) form row for this login.';

            return $result;
        }

        if (! $this->identityMatches($row)) {
            $result['status'] = 'blocked';
            $result['reason'] = sprintf(
                'Form email/mobile (%s / %s) does not match this trainee (%s / %s). The form row may belong to someone else.',
                $row->{'f__email'} ?? '—', $row->{'f__mobile_no'} ?? '—',
                $row->{'sm__email'} ?: ($row->uc_email ?: '—'), $row->{'sm__contact_no'} ?: ($row->uc_mobile ?: '—')
            );

            return $result;
        }

        foreach (self::MAP as $column => $spec) {
            [$group, $label, $type] = $spec;
            $meta = $this->targetColumn($column);
            if (! $meta) {
                continue;
            }
            if (! $this->specSourcesExist($spec)) {
                continue;
            }

            $current = $row->{'sm__'.$column} ?? null;
            $isEmpty = $this->isEmpty($current, $meta['type']);
            if ($isEmpty) {
                $result['empty_count']++;
            }

            [$new, $problem] = $this->resolveValue($row, $column, $spec, $meta);

            if ($problem === null && ($new === null || $new === '')) {
                continue; // nothing in the form for this column
            }

            $action = match (true) {
                ! $isEmpty => 'has_value',
                $problem !== null => $problem,
                ! in_array($group, $groups, true) => 'group_off',
                default => 'fill',
            };

            if ($action === 'fill') {
                $result['fill_count']++;
                $result['fill_groups'][$group] = self::GROUPS[$group];
            }

            $result['changes'][] = [
                'column' => $column,
                'label' => $label,
                'group' => $group,
                'current' => $current,
                'new' => $new,
                'source' => implode(' + ', array_map(
                    fn ($r) => self::SOURCES[explode('.', $r)[0]].'.'.explode('.', $r)[1],
                    (array) $spec[3]
                )),
                'action' => $action,
            ];
        }

        $result['fill_groups'] = array_values($result['fill_groups']);
        if ($result['fill_count'] === 0) {
            $result['status'] = 'synced';
        }

        return $result;
    }

    /**
     * The form row is this trainee's only if its email or mobile is the trainee's own,
     * on the student_master row or the login. A matching join id alone proves nothing.
     */
    private function identityMatches(object $row): bool
    {
        $email = fn ($v) => strtolower(trim((string) $v));
        $mobile = function ($v) {
            $d = preg_replace('/\D+/', '', (string) $v);

            return strlen($d) >= 10 ? substr($d, -10) : '';
        };

        $fEmail = $email($row->{'f__email'} ?? '');
        $fMobile = $mobile($row->{'f__mobile_no'} ?? '');

        if ($fEmail === '' && $fMobile === '') {
            return false;
        }

        foreach ([$row->{'sm__email'} ?? null, $row->uc_email ?? null] as $known) {
            if ($fEmail !== '' && $fEmail === $email($known)) {
                return true;
            }
        }
        foreach ([$row->{'sm__contact_no'} ?? null, $row->uc_mobile ?? null] as $known) {
            if ($fMobile !== '' && $fMobile === $mobile($known)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{0: mixed, 1: ?string} [value, problem] — problem is one of
     *         too_long | invalid | unmapped | lookup_unknown | file_missing | name_taken
     */
    private function resolveValue(object $row, string $column, array $spec, array $meta): array
    {
        [, , $type, $src] = $spec;
        $opt = $spec[4] ?? null;
        $raw = is_array($src) ? null : ($row->{str_replace('.', '__', $src)} ?? null);
        $rawStr = is_scalar($raw) ? trim((string) $raw) : '';

        switch ($type) {
            case 'text':
                return $this->fitText($rawStr, $meta);

            case 'concat':
                $parts = [];
                foreach ($src as $ref) {
                    $p = trim((string) ($row->{str_replace('.', '__', $ref)} ?? ''));
                    if ($p !== '') {
                        $parts[] = $p;
                    }
                }

                return $this->fitText(implode($opt, $parts), $meta);

            case 'int':
                if ($rawStr === '') {
                    return [null, null];
                }
                if (! is_numeric($rawStr)) {
                    return [$rawStr, 'invalid'];
                }

                return [(int) round((float) $rawStr), null];

            case 'date':
                if ($rawStr === '') {
                    return [null, null];
                }
                try {
                    $d = Carbon::parse($rawStr);
                } catch (\Throwable) {
                    return [$rawStr, 'invalid'];
                }
                if ($d->year < 1900 || $d->isFuture()) {
                    return [$rawStr, 'invalid'];
                }

                return [$d->format('Y-m-d'), null];

            case 'map':
                if ($rawStr === '') {
                    return [null, null];
                }
                $key = strtolower($rawStr);
                if (array_key_exists($key, $opt)) {
                    return $meta['type'] === 'int' ? [(int) $opt[$key], null] : $this->fitText((string) $opt[$key], $meta);
                }
                if (! empty($opt['*'])) {
                    return $this->fitText($rawStr, $meta); // pass other options through as-is
                }

                return [$rawStr, 'unmapped'];

            case 'fk':
                if ($rawStr === '') {
                    return [null, null];
                }
                [$table, $key] = $opt;
                if (! ctype_digit($rawStr) || ! isset($this->idSet($table, $key)[$rawStr])) {
                    return [$rawStr, 'invalid'];
                }

                return [$meta['type'] === 'int' ? (int) $rawStr : $rawStr, null];

            case 'lookup_name':
                if ($rawStr === '') {
                    return [null, null];
                }
                $label = $this->lookupLabel($src, $row->form_id ?? null, $rawStr);
                if ($label === false) {
                    return [$rawStr, 'lookup_unknown'];
                }
                if ($label === null) {
                    return [$rawStr, 'invalid'];
                }

                return $this->fitText($label, $meta);

            case 'category':
                if ($rawStr === '') {
                    return [null, null];
                }
                $label = $this->lookupLabel($src, $row->form_id ?? null, $rawStr);
                if ($label === false) {
                    return [$rawStr, 'lookup_unknown'];
                }
                $pk = $label === null ? null : ($this->admissionCategoryByName()[strtoupper(trim($label))] ?? null);

                return $pk === null ? [$label ?? $rawStr, 'unmapped'] : [(int) $pk, null];

            case 'nationality':
                if ($rawStr === '') {
                    return [null, null];
                }
                if (in_array(strtolower($rawStr), ['indian', 'india'], true) && $this->indiaPk() !== null) {
                    return [$this->indiaPk(), null];
                }

                return [$rawStr, 'unmapped'];

            case 'photo':
                if ($rawStr === '') {
                    return [null, null];
                }

                return $this->planPhoto($rawStr, (int) $row->sm_pk, $meta);
        }

        return [null, null];
    }

    /** @return array{0: ?string, 1: ?string} */
    private function fitText(string $value, array $meta): array
    {
        $value = trim($value);
        if ($value === '') {
            return [null, null];
        }
        if ($meta['type'] === 'int') {
            return ctype_digit($value) ? [(int) $value, null] : [$value, 'invalid'];
        }
        if ($meta['max'] !== null && mb_strlen($value) > $meta['max']) {
            return [$value, 'too_long'];
        }

        return [$value, null];
    }

    /**
     * The FC photo is copied into the folder student photos are served from
     * (storage/form-uploads/photo, see build_student_photo_url()) under a short name that fits
     * student_master.photo_path (varchar(25) on production).
     */
    private function planPhoto(string $source, int $smPk, array $meta): array
    {
        $ext = strtolower(pathinfo($source, PATHINFO_EXTENSION));
        if (str_contains($source, '..') || ! in_array($ext, self::PHOTO_EXTENSIONS, true)) {
            return [$source, 'invalid'];
        }

        $name = $this->photoFileName($smPk, $ext);
        if ($meta['max'] !== null && strlen($name) > $meta['max']) {
            return [$name, 'too_long'];
        }

        $disk = Storage::disk('public');
        if (! $disk->exists(ltrim($source, '/'))) {
            return [$name, 'file_missing'];
        }
        if ($disk->exists(self::PHOTO_DIR.'/'.$name)) {
            return [$name, 'name_taken'];
        }

        return [$name, null];
    }

    private function photoFileName(int $smPk, string $ext): string
    {
        return 'fcsm_'.$smPk.'.'.$ext;
    }

    // ------------------------------------------------------------------ writing

    /**
     * Apply the sync to the given student_master pks.
     *
     * @param  array<int, int>  $smPks
     * @param  array<int, string>  $groups
     * @return array{run_id: ?int, students_selected: int, students_updated: int, fields_filled: int, photos_copied: int, blocked: int, skipped: int}
     */
    public function apply(array $smPks, array $groups, ?int $actorPk, string $source = 'page'): array
    {
        $smPks = array_values(array_unique(array_filter(array_map('intval', $smPks))));
        $groups = $this->normaliseGroups($groups);

        $summary = [
            'run_id' => null, 'students_selected' => count($smPks), 'students_updated' => 0,
            'fields_filled' => 0, 'photos_copied' => 0, 'blocked' => 0, 'skipped' => 0,
        ];
        if ($smPks === [] || $groups === []) {
            return $summary;
        }

        $lock = Cache::lock('student-master-sync', 600);
        if (! $lock->get()) {
            throw new \RuntimeException('Another Student Master sync is running. Try again in a minute.');
        }

        try {
            $runId = DB::table('student_master_sync_runs')->insertGetId([
                'source' => $source,
                'actor_user_pk' => $actorPk,
                'field_groups' => json_encode($groups),
                'students_selected' => count($smPks),
                'created_at' => now(),
            ]);
            $summary['run_id'] = $runId;

            foreach (array_chunk($smPks, self::BATCH) as $chunk) {
                $rows = $this->loadRows(['pks' => $chunk]);
                $plans = $this->plan($rows, $groups);
                $this->applyBatch($runId, $plans, $summary);
            }

            DB::table('student_master_sync_runs')->where('id', $runId)->update([
                'students_updated' => $summary['students_updated'],
                'fields_filled' => $summary['fields_filled'],
                'photos_copied' => $summary['photos_copied'],
            ]);
        } finally {
            $lock->release();
        }

        return $summary;
    }

    private function applyBatch(int $runId, array $plans, array &$summary): void
    {
        $createdFiles = [];

        try {
            DB::transaction(function () use ($runId, $plans, &$summary, &$createdFiles) {
                $log = [];

                foreach ($plans as $plan) {
                    if (in_array($plan['status'], ['blocked', 'no_form'], true)) {
                        $summary['blocked']++;

                        continue;
                    }

                    $fills = array_values(array_filter($plan['changes'], fn ($c) => $c['action'] === 'fill'));
                    if ($fills === []) {
                        $summary['skipped']++;

                        continue;
                    }

                    $sets = [];
                    $bindings = [];
                    $fileFor = [];
                    foreach ($fills as $c) {
                        $col = $c['column'];
                        $meta = $this->targetColumn($col);

                        if ($col === 'photo_path') {
                            $target = self::PHOTO_DIR.'/'.$c['new'];
                            if (! Storage::disk('public')->copy(ltrim((string) $plan['fc_photo'], '/'), $target)) {
                                continue;
                            }
                            $createdFiles[] = $target;
                            $fileFor[$col] = $target;
                        }

                        // Guard inside the UPDATE: a column filled since the plan was read is left alone.
                        $emptyTest = $meta['type'] === 'int'
                            ? "(`$col` IS NULL OR `$col` = 0)"
                            : "(`$col` IS NULL OR TRIM(`$col`) = '')";
                        $sets[] = "`$col` = CASE WHEN $emptyTest THEN ? ELSE `$col` END";
                        $bindings[] = $c['new'];
                    }

                    if ($sets === []) {
                        continue;
                    }

                    $bindings[] = $plan['pk'];
                    DB::update('UPDATE `student_master` SET '.implode(', ', array_merge($sets, $this->pinAutoUpdated())).' WHERE `pk` = ?', $bindings);

                    $written = 0;
                    foreach ($fills as $c) {
                        if ($c['column'] === 'photo_path' && ! isset($fileFor['photo_path'])) {
                            continue;
                        }
                        $written++;
                        $log[] = [
                            'run_id' => $runId,
                            'student_master_pk' => $plan['pk'],
                            'column_name' => $c['column'],
                            'old_value' => $c['current'] === null ? null : (string) $c['current'],
                            'new_value' => (string) $c['new'],
                            'file_created' => $fileFor[$c['column']] ?? null,
                        ];
                    }

                    if ($written > 0) {
                        $summary['students_updated']++;
                        $summary['fields_filled'] += $written;
                        if (isset($fileFor['photo_path'])) {
                            $summary['photos_copied']++;
                        }
                    }
                }

                foreach (array_chunk($log, 500) as $part) {
                    DB::table('student_master_sync_changes')->insert($part);
                }
            });
        } catch (\Throwable $e) {
            // The batch rolled back: remove the photo copies it made so nothing is orphaned.
            foreach ($createdFiles as $file) {
                Storage::disk('public')->delete($file);
            }
            throw $e;
        }

        // The sidebar caches each student's profile picture for 10 minutes (get_profile_pic()).
        foreach ($plans as $plan) {
            Cache::forget('profile_pic_'.$plan['pk']);
        }
    }

    /**
     * Put back what a run replaced. A column is reverted only if it still holds the value the
     * run wrote — anything edited since is left alone and counted as skipped.
     *
     * @return array{reverted: int, skipped: int}
     */
    public function undo(int $runId, ?int $actorPk): array
    {
        $run = DB::table('student_master_sync_runs')->where('id', $runId)->first();
        if (! $run) {
            throw new \RuntimeException('Sync run not found.');
        }
        if ($run->undone_at) {
            throw new \RuntimeException('This sync run has already been undone.');
        }

        $lock = Cache::lock('student-master-sync', 600);
        if (! $lock->get()) {
            throw new \RuntimeException('A Student Master sync is running. Try again in a minute.');
        }

        $reverted = 0;
        $skipped = 0;
        $filesToDelete = [];

        try {
            DB::transaction(function () use ($runId, $actorPk, &$reverted, &$skipped, &$filesToDelete) {
                $pks = DB::table('student_master_sync_changes')
                    ->where('run_id', $runId)->where('reverted', 0)
                    ->distinct()->orderBy('student_master_pk')->pluck('student_master_pk');

                foreach ($pks->chunk(self::BATCH) as $chunk) {
                    $changes = DB::table('student_master_sync_changes')
                        ->where('run_id', $runId)->where('reverted', 0)
                        ->whereIn('student_master_pk', $chunk->all())
                        ->get()->groupBy('student_master_pk');

                    $columns = $changes->flatten(1)->pluck('column_name')->unique()
                        ->filter(fn ($c) => $this->targetColumn($c) !== null)->values()->all();
                    if ($columns === []) {
                        $skipped += $changes->flatten(1)->count();

                        continue;
                    }

                    // Current values, locked, in one read for the whole chunk.
                    $current = DB::table('student_master')
                        ->whereIn('pk', $chunk->all())
                        ->lockForUpdate()
                        ->get(array_merge(['pk'], $columns))
                        ->keyBy('pk');

                    $revertedIds = [];
                    foreach ($changes as $smPk => $rows) {
                        $sets = [];
                        $bindings = [];
                        foreach ($rows as $c) {
                            $now = $current[$smPk]->{$c->column_name} ?? null;
                            // Only a value the run wrote is put back; anything edited since stays.
                            if (! $this->targetColumn($c->column_name) || (string) $now !== (string) $c->new_value) {
                                $skipped++;

                                continue;
                            }
                            $sets[] = '`'.$c->column_name.'` = ?';
                            $bindings[] = $c->old_value;
                            $revertedIds[] = $c->id;
                            if ($c->file_created) {
                                $filesToDelete[] = $c->file_created;
                            }
                        }
                        if ($sets !== []) {
                            $bindings[] = $smPk;
                            DB::update('UPDATE `student_master` SET '.implode(', ', array_merge($sets, $this->pinAutoUpdated())).' WHERE `pk` = ?', $bindings);
                            Cache::forget('profile_pic_'.$smPk);
                        }
                    }

                    foreach (array_chunk($revertedIds, 1000) as $ids) {
                        DB::table('student_master_sync_changes')->whereIn('id', $ids)->update(['reverted' => 1]);
                    }
                    $reverted += count($revertedIds);
                }

                DB::table('student_master_sync_runs')->where('id', $runId)->update([
                    'undone_at' => now(),
                    'undone_by' => $actorPk,
                ]);
            });
        } finally {
            $lock->release();
        }

        foreach ($filesToDelete as $file) {
            Storage::disk('public')->delete($file);
        }

        return ['reverted' => $reverted, 'skipped' => $skipped];
    }

    /**
     * Called by the migration after it commits, so newly migrated trainees arrive complete.
     * Never throws: a sync problem must not turn a committed migration into an error page.
     *
     * @param  array<int, int>  $credentialPks
     */
    public function syncAfterMigration(array $credentialPks, ?int $actorPk): ?array
    {
        try {
            if (! Schema::hasTable('student_master_sync_runs') || $credentialPks === []) {
                return null;
            }
            $smPks = DB::table('user_credentials')
                ->whereIn('pk', $credentialPks)
                ->where('user_category', 'S')
                ->pluck('user_id')
                ->map(fn ($v) => (int) $v)
                ->filter()
                ->all();

            return $this->apply($smPks, array_keys(self::GROUPS), $actorPk, 'migration');
        } catch (\Throwable $e) {
            Log::warning('FC migration: student_master sync failed: '.$e->getMessage());

            return null;
        }
    }

    // ------------------------------------------------------------------ runs

    public function runs(int $limit = 50): Collection
    {
        if (! Schema::hasTable('student_master_sync_runs')) {
            return collect();
        }

        return DB::table('student_master_sync_runs as r')
            ->leftJoin('user_credentials as u', 'u.pk', '=', 'r.actor_user_pk')
            ->leftJoin('user_credentials as ub', 'ub.pk', '=', 'r.undone_by')
            ->orderByDesc('r.id')
            ->limit($limit)
            ->get([
                'r.id', 'r.source', 'r.field_groups', 'r.students_selected', 'r.students_updated',
                'r.fields_filled', 'r.photos_copied', 'r.created_at', 'r.undone_at',
                'u.user_name as actor', 'ub.user_name as undone_by_name',
            ]);
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<int, string> */
    public function normaliseGroups(array $groups): array
    {
        return array_values(array_intersect(array_keys(self::GROUPS), array_map('strval', $groups)));
    }

    private function isEmpty(mixed $value, string $type): bool
    {
        if ($value === null) {
            return true;
        }
        $v = trim((string) $value);

        return $v === '' || ($type === 'int' && $v === '0') || $v === '0000-00-00';
    }

    /**
     * SET fragments that keep ON UPDATE CURRENT_TIMESTAMP columns as they are.
     *
     * student_master.created_date is declared ON UPDATE CURRENT_TIMESTAMP, so any UPDATE that
     * does not name it rewrites every trainee's created date to "now". Assigning a column to
     * itself suppresses that.
     *
     * @return array<int, string>
     */
    private function pinAutoUpdated(): array
    {
        $this->targetColumn('pk');

        return array_map(fn ($c) => "`$c` = `$c`", $this->autoUpdated);
    }

    /** @return array{type: string, max: ?int}|null */
    private function targetColumn(string $column): ?array
    {
        if ($this->targetColumns === null) {
            $this->targetColumns = [];
            $rows = DB::select(
                'SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, EXTRA FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                ['student_master']
            );
            foreach ($rows as $r) {
                if (stripos((string) $r->EXTRA, 'on update') !== false) {
                    $this->autoUpdated[] = $r->COLUMN_NAME;
                }
                $t = strtolower($r->DATA_TYPE);
                $this->targetColumns[$r->COLUMN_NAME] = [
                    'type' => in_array($t, ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'], true) ? 'int'
                        : (in_array($t, ['date', 'datetime', 'timestamp'], true) ? 'date' : 'text'),
                    'max' => $r->CHARACTER_MAXIMUM_LENGTH !== null ? (int) $r->CHARACTER_MAXIMUM_LENGTH : null,
                ];
            }
        }

        return $this->targetColumns[$column] ?? null;
    }

    private function sourceExists(string $ref): bool
    {
        [$alias, $col] = explode('.', $ref, 2);
        $table = self::SOURCES[$alias] ?? null;
        if (! $table) {
            return false;
        }
        if (! array_key_exists($table, $this->sourceColumns)) {
            $this->sourceColumns[$table] = Schema::hasTable($table) ? Schema::getColumnListing($table) : [];
        }

        return in_array($col, $this->sourceColumns[$table], true);
    }

    private function specSourcesExist(array $spec): bool
    {
        foreach ((array) $spec[3] as $ref) {
            if (! $this->sourceExists($ref)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, true> */
    private function idSet(string $table, string $key): array
    {
        $k = "$table|$key";
        if (! isset($this->idSets[$k])) {
            $this->idSets[$k] = Schema::hasTable($table)
                ? array_fill_keys(DB::table($table)->pluck($key)->map(fn ($v) => (string) $v)->all(), true)
                : [];
        }

        return $this->idSets[$k];
    }

    /**
     * Label for an id through the lookup the trainee's OWN form declares for this column.
     * Forms differ (father's profession is father_professions on one form and
     * parents_profession_master on another), so a single global table would be wrong.
     *
     * @return string|null|false label, null when the id is not in the lookup, false when the lookup is unknown
     */
    private function lookupLabel(string $ref, mixed $formId, string $id): string|null|false
    {
        $byForm = $this->formLookups()[$ref] ?? [];
        $def = $byForm[(string) $formId] ?? null;
        if ($def === null) {
            // No tracker form: usable only if every form agrees on one lookup.
            $distinct = array_unique(array_map(fn ($d) => implode('|', $d), $byForm));
            if (count($distinct) !== 1) {
                return false;
            }
            $def = reset($byForm);
        }

        $labels = $this->labelSet(...$def);

        return $labels[$id] ?? null;
    }

    /** @return array<string, array<string, array{0:string,1:string,2:string}>> */
    private function formLookups(): array
    {
        if ($this->formLookups !== null) {
            return $this->formLookups;
        }
        $this->formLookups = [];

        $wanted = [];
        foreach (self::MAP as $spec) {
            if (in_array($spec[2], ['lookup_name', 'category'], true)) {
                [$alias, $col] = explode('.', $spec[3], 2);
                $wanted[self::SOURCES[$alias].'.'.$col] = $spec[3];
            }
        }

        if (! Schema::hasTable('fc_form_fields') || ! Schema::hasTable('fc_form_steps')) {
            return $this->formLookups;
        }

        $rows = DB::table('fc_form_fields as f')
            ->join('fc_form_steps as st', 'st.id', '=', 'f.step_id')
            ->where('f.is_active', 1)
            ->whereNotNull('f.lookup_table')
            ->whereIn(DB::raw("CONCAT(f.target_table, '.', f.target_column)"), array_keys($wanted))
            ->get(['st.form_id', 'f.target_table', 'f.target_column', 'f.lookup_table', 'f.lookup_value_column', 'f.lookup_label_column']);

        foreach ($rows as $r) {
            $table = (string) $r->lookup_table;
            $key = (string) ($r->lookup_value_column ?: 'pk');
            $label = (string) $r->lookup_label_column;
            if (! preg_match('/^\w+$/', $table.$key.$label) || ! Schema::hasTable($table)
                || ! Schema::hasColumn($table, $key) || ! Schema::hasColumn($table, $label)) {
                continue;
            }
            $ref = $wanted[$r->target_table.'.'.$r->target_column];
            $this->formLookups[$ref][(string) $r->form_id] = [$table, $key, $label];
        }

        return $this->formLookups;
    }

    /** @return array<string, string> */
    private function labelSet(string $table, string $key, string $label): array
    {
        $k = "$table|$key|$label";
        if (! isset($this->labelSets[$k])) {
            $this->labelSets[$k] = DB::table($table)->pluck($label, $key)
                ->mapWithKeys(fn ($v, $id) => [(string) $id => trim((string) $v)])
                ->all();
        }

        return $this->labelSets[$k];
    }

    /** @return array<string, int> upper(Seat_name) => admission_category_master.pk */
    private function admissionCategoryByName(): array
    {
        if ($this->categoryByName === null) {
            $this->categoryByName = Schema::hasTable('admission_category_master')
                ? DB::table('admission_category_master')->get(['pk', 'Seat_name'])
                    ->mapWithKeys(fn ($r) => [strtoupper(trim((string) $r->Seat_name)) => (int) $r->pk])->all()
                : [];
        }

        return $this->categoryByName;
    }

    private function indiaPk(): ?int
    {
        if ($this->indiaPk === false) {
            $v = Schema::hasTable('country_master')
                ? DB::table('country_master')->whereRaw('UPPER(TRIM(country_name)) = ?', ['INDIA'])->value('pk')
                : null;
            $this->indiaPk = $v === null ? null : (int) $v;
        }

        return $this->indiaPk;
    }
}
