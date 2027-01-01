<?php

namespace App\Services\ClubSociety;

use App\Models\NoticeNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mpdf\Mpdf;

/**
 * Club/ Society Election, Phase 3: the appointment order (BRD Feature A, A-01 to A-07;
 * Figma 11 to 13).
 *
 * The order is built from the locked draws (each House's Chief Steward draw, each
 * society's Stage 2) and the staff set in Election Rules. Bodies follow the configured
 * display order; inside a body staff come first, then OTs in position order (A-01, A-02).
 * Photo, email and mobile are read live from the OT or employee record; a missing photo
 * gets a placeholder and never blocks the order (A-03).
 *
 * Publishing (A-07), in one transaction: the DRAFT staff rows and an OT row per drawn
 * position become ACTIVE from the order date (an unfilled position is written VACANT),
 * Change History gets its PUBLISH entry, the PDF is stored on the private disk, and a
 * Sargam notice to All carries it to all OTs and all LBSNAA. A published order is never
 * edited; changes go through Feature B (Phase 4).
 */
class AppointmentOrderService
{
    public const DISK = 'private';

    // ------------------------------------------------------------------ reads

    public static function original(int $coursePk): ?object
    {
        return DB::table('appointment_order')
            ->where('course_master_pk', $coursePk)
            ->where('type', 'ORIGINAL')
            ->first();
    }

    public static function isPublished(int $coursePk): bool
    {
        return (self::original($coursePk)->status ?? null) === 'PUBLISHED';
    }

    /** What stops the order: draws not yet run, staff not yet set. */
    public static function blocking(int $coursePk): array
    {
        $blocking = [];

        foreach (ElectionSetupService::houseGroups($coursePk) as $house) {
            if (! DrawService::run($coursePk, (int) $house->pk, DrawService::STAGE1)) {
                $blocking[] = "{$house->group_name}: Stage 1 has not been run.";
            } elseif (! DrawService::run($coursePk, (int) $house->pk, DrawService::CHIEF)) {
                $blocking[] = "{$house->group_name}: the " . DrawService::chiefTitle($coursePk, (int) $house->pk) . ' has not been drawn.';
            }
        }
        foreach (DrawService::societies($coursePk) as $body) {
            if (! DrawService::bodyRun($coursePk, (int) $body->pk)) {
                $blocking[] = "{$body->name}: Stage 2 has not been run.";
            }
        }

        $staff = ElectionSetupService::staffDrafts($coursePk);
        foreach (ElectionSetupService::bodies($coursePk) as $body) {
            foreach (collect(ElectionSetupService::responsibilities($coursePk)->get($body->pk, []))->where('person_type', 'STAFF') as $r) {
                if (! $staff->has($r->pk)) {
                    $blocking[] = "{$body->name}: no {$r->title} is set in Election Rules.";
                }
            }
        }

        return $blocking;
    }

    /**
     * The order's content (A-01, A-02): bodies in display order, each with its rows.
     *
     * @return object{bodies: Collection, ot: int, staff: int, vacant: int}
     */
    public static function build(int $coursePk): object
    {
        $resps  = ElectionSetupService::responsibilities($coursePk);
        $staff  = ElectionSetupService::staffDrafts($coursePk);
        $runs   = DB::table('election_draw_run')->where('course_master_pk', $coursePk)->whereIn('stage', [DrawService::CHIEF, DrawService::STAGE2])->get();
        $ranks  = DB::table('election_draw_rank')->whereIn('election_draw_run_pk', $runs->pluck('pk'))->orderBy('rank_no')->get()
            ->groupBy('election_draw_run_pk');

        $students  = self::students($ranks->flatten(1)->pluck('student_pk')->all());
        $employees = self::employees($staff->pluck('employee_pk')->all());

        $bodies = ElectionSetupService::bodies($coursePk)->map(function ($body) use ($resps, $staff, $runs, $ranks, $students, $employees) {
            $rows = collect();

            foreach (collect($resps->get($body->pk, []))->where('person_type', 'STAFF') as $r) {
                $a = $staff->get($r->pk);
                $rows->push(self::row($r->title, (int) $r->pk, 'STAFF', $a ? ($employees[(int) $a->employee_pk] ?? null) : null, [
                    'assignmentPk' => $a ? (int) $a->pk : null,
                    'employeePk'   => $a ? (int) $a->employee_pk : null,
                    'missing'      => ! $a,
                ]));
            }

            $run = $body->kind === 'HOUSE'
                ? $runs->first(fn ($x) => $x->stage === DrawService::CHIEF && (int) $x->house_group_pk === (int) $body->house_group_pk)
                : $runs->first(fn ($x) => $x->stage === DrawService::STAGE2 && (int) $x->election_body_pk === (int) $body->pk);
            $drawn = $run ? collect($ranks->get($run->pk, []))->values() : collect();

            foreach (DrawService::positions((int) $body->pk) as $i => $slot) {
                $rank = $drawn[$i] ?? null;
                $rows->push(self::row($slot->title, $slot->pk, 'OT', $rank ? ($students[(int) $rank->student_pk] ?? null) : null, [
                    'studentPk' => $rank ? (int) $rank->student_pk : null,
                    'runPk'     => $run ? (int) $run->pk : null,
                    'rank'      => $rank ? (int) $rank->rank_no : null,
                    'vacant'    => ! $rank,
                ]));
            }

            return (object) ['pk' => (int) $body->pk, 'name' => $body->name, 'kind' => $body->kind, 'rows' => $rows];
        });

        $all = $bodies->flatMap(fn ($b) => $b->rows);

        return (object) [
            'bodies' => $bodies,
            'ot'     => $all->where('type', 'OT')->where('vacant', false)->count(),
            'staff'  => $all->where('type', 'STAFF')->where('missing', false)->count(),
            'vacant' => $all->where('vacant', true)->count(),
        ];
    }

    /**
     * The order's content from the live office bearer rows instead of the draws: for a
     * list copied from another course (Phase 5, C-03). Same shape as build().
     */
    public static function fromAssignments(int $coursePk): object
    {
        $bodies = OfficeBearerChangeService::current($coursePk)
            ->map(fn ($b) => (object) ['pk' => $b->pk, 'name' => $b->name, 'kind' => $b->kind, 'rows' => collect($b->rows)]);
        $all = $bodies->flatMap(fn ($b) => $b->rows);

        return (object) [
            'bodies' => $bodies,
            'ot'     => $all->where('type', 'OT')->where('vacant', false)->count(),
            'staff'  => $all->where('type', 'STAFF')->where('vacant', false)->count(),
            'vacant' => $all->where('vacant', true)->count(),
        ];
    }

    /** Letterhead values for a course: name, dates, default intro. */
    public static function course(int $coursePk): object
    {
        $c = DB::table('course_master')->where('pk', $coursePk)->first();
        $name = (string) ($c->course_name ?? '');
        $from = ! empty($c->start_year) ? Carbon::parse($c->start_year)->format('d/m/Y') : null;
        $to   = ! empty($c->end_date) ? Carbon::parse($c->end_date)->format('d/m/Y') : null;

        $fromHi = ! empty($c->start_year) ? self::hindiDate($c->start_year) : null;
        $toHi   = ! empty($c->end_date) ? self::hindiDate($c->end_date) : null;

        return (object) [
            'name'    => $name,
            'short'   => (string) ($c->couse_short_name ?? '') ?: $name,
            'dates'   => $from && $to ? "{$from} to {$to}" : ($from ? "from {$from}" : ''),
            'nameHi'  => self::hindiCourseName($name),
            'datesHi' => $fromHi && $toHi ? "{$fromHi} से {$toHi}" : ($fromHi ? "{$fromHi} से" : ''),
            'intro'   => 'The following Officer Trainees are appointed to various positions across different Houses, Clubs, and Societies '
                . "for the duration of the {$name}. The appointments aim to promote leadership, teamwork, and active engagement in "
                . 'co-curricular activities. All selected Officer Trainees are expected to fulfil their responsibilities with sincerity '
                . 'and commitment:-',
        ];
    }

    /** A date as the order's letterhead writes it: "02 सितंबर, 2025". */
    public static function hindiDate($date): string
    {
        $months = ['जनवरी', 'फ़रवरी', 'मार्च', 'अप्रैल', 'मई', 'जून', 'जुलाई', 'अगस्त', 'सितंबर', 'अक्टूबर', 'नवंबर', 'दिसंबर'];
        $d = Carbon::parse($date);

        return $d->format('d') . ' ' . $months[$d->month - 1] . ', ' . $d->format('Y');
    }

    /**
     * "100th Foundation Course" as "100वां आधारिक पाठ्यक्रम". A name that is not an
     * ordinal Foundation Course is returned unchanged.
     */
    public static function hindiCourseName(string $name): string
    {
        if (! preg_match('/^\s*(\d+)\s*(?:st|nd|rd|th)?\s+Foundation\s+Course\b(.*)$/iu', $name, $m)) {
            return $name;
        }
        $n = (int) $m[1];
        $ordinal = [1 => 'पहला', 2 => 'दूसरा', 3 => 'तीसरा', 4 => 'चौथा', 6 => 'छठा'][$n] ?? "{$n}वां";

        return trim("{$ordinal} आधारिक पाठ्यक्रम" . $m[2]);
    }

    // ------------------------------------------------------------------ writes

    /** Save the letterhead fields of the course's draft order (Figma 11). */
    public static function saveDraft(int $coursePk, array $data, ?int $userPk): object
    {
        $values = self::checkHeader($data);

        return DB::transaction(function () use ($coursePk, $values, $userPk) {
            self::lockRule($coursePk);
            $order = DB::table('appointment_order')->where('course_master_pk', $coursePk)->where('type', 'ORIGINAL')->lockForUpdate()->first();

            if ($order && $order->status === 'PUBLISHED') {
                self::fail('order', 'The order is published and can no longer be edited. Changes go through Office Bearers.');
            }

            if ($order) {
                DB::table('appointment_order')->where('pk', $order->pk)->update($values);
            } else {
                DB::table('appointment_order')->insert($values + [
                    'course_master_pk' => $coursePk,
                    'type'             => 'ORIGINAL',
                    'corr_no'          => 0,
                    'status'           => 'DRAFT',
                    'created_by'       => $userPk,
                ]);
            }

            return self::original($coursePk);
        });
    }

    /** A-07: publish the original order. Returns the published order row. */
    public static function publish(int $coursePk, ?int $userPk): object
    {
        $written = null;

        try {
            return DB::transaction(function () use ($coursePk, $userPk, &$written) {
                self::lockRule($coursePk);
                $order = DB::table('appointment_order')->where('course_master_pk', $coursePk)->where('type', 'ORIGINAL')->lockForUpdate()->first();

                if (! $order) {
                    self::fail('order', 'Save the order details (order number, date, signing officer) first.');
                }
                if ($order->status === 'PUBLISHED') {
                    self::fail('order', 'The order has already been published.');
                }
                if ($blocking = self::blocking($coursePk)) {
                    self::fail('order', implode(' ', $blocking));
                }

                $built = self::build($coursePk);
                $start = Carbon::parse($order->order_date)->format('Y-m-d');
                $now   = NominationService::now();

                foreach ($built->bodies as $body) {
                    foreach ($body->rows as $row) {
                        if ($row->type === 'STAFF') {
                            DB::table('office_bearer_assignment')->where('pk', $row->assignmentPk)->where('status', 'DRAFT')
                                ->update(['status' => 'ACTIVE', 'start_date' => $start]);
                            continue;
                        }

                        DB::table('office_bearer_assignment')->insert([
                            'course_master_pk'           => $coursePk,
                            'election_responsibility_pk' => $row->respPk,
                            'person_type'                => 'OT',
                            'student_pk'                 => $row->studentPk,
                            'start_date'                 => $start,
                            'appointed_via'              => 'DRAW',
                            'election_draw_run_pk'       => $row->runPk,
                            'draw_rank'                  => $row->rank,
                            'status'                     => $row->vacant ? 'VACANT' : 'ACTIVE',
                            'created_by'                 => $userPk,
                        ]);
                    }
                }

                $published = (object) array_merge((array) $order, ['status' => 'PUBLISHED']);
                $path = 'notice_docs/appointment-order-' . $coursePk . '-' . $order->pk . '.pdf';
                Storage::disk(self::DISK)->put($path, self::pdf($coursePk, $published, $built));
                $written = $path;

                $course = self::course($coursePk);
                $notice = NoticeNotification::create([
                    'notice_title'    => mb_substr("Appointment order: office bearers, {$course->short} ({$order->order_no})", 0, 255),
                    'description'     => '<p>' . e("The appointment order {$order->order_no} dated " . Carbon::parse($order->order_date)->format('d/m/Y')
                        . " for the office bearers of the Houses, the Officers' Mess and the Societies of the {$course->name} is attached.") . '</p>',
                    'notice_type'     => 'Office order',
                    'display_date'    => $now->format('Y-m-d'),
                    'document'        => $path,
                    'target_audience' => 'All',
                    'audience_mode'   => NoticeNotification::MODE_ALL,
                    'created_by'      => (int) $userPk,
                    'active_inactive' => 1,
                ]);

                DB::table('appointment_order')->where('pk', $order->pk)->update([
                    'status'       => 'PUBLISHED',
                    'pdf_path'     => $path,
                    'published_at' => $now,
                    'published_by' => $userPk,
                    'notice_pk'    => (int) $notice->pk,
                ]);

                DB::table('office_bearer_change')->insert([
                    'course_master_pk'     => $coursePk,
                    'change_type'          => 'PUBLISH',
                    'remarks'              => "Original order {$order->order_no} published: {$built->ot} OTs, {$built->staff} staff"
                        . ($built->vacant ? ", {$built->vacant} vacant" : '') . '.',
                    'effective_date'       => $start,
                    'changed_by'           => $userPk,
                    'changed_at'           => $now,
                    'appointment_order_pk' => (int) $order->pk,
                ]);

                return DB::table('appointment_order')->where('pk', $order->pk)->first();
            });
        } catch (\Throwable $e) {
            if ($written) {
                Storage::disk(self::DISK)->delete($written);
            }
            throw $e;
        }
    }

    // ------------------------------------------------------------------ PDF

    /** A-04 to A-06: the order as PDF, A4 portrait, running header from page 2, "Page n of N". */
    public static function pdf(int $coursePk, object $order, ?object $built = null): string
    {
        $html = view('admin.master.appointment_order.document', [
            'order'  => $order,
            'course' => self::course($coursePk),
            'built'  => $built ?? self::build($coursePk),
            'signer' => self::signer($order),
            'pdf'    => true,
        ])->render();

        // The order's footer is the bare page number, as on the printed order.
        return self::renderPdf($html, "Appointment order {$order->order_no}", $order->status !== 'PUBLISHED', 'P',
            '<div style="text-align:center; font-family:freeserif; font-size:11pt;">{PAGENO}</div>');
    }

    /** The order's mPDF settings, shared with the corrigendum and the Change History export. */
    public static function renderPdf(string $html, string $title, bool $draft = false, string $orientation = 'P', ?string $footer = null): string
    {
        $tempDir = storage_path('app/mpdf-temp');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        if ((int) ini_get('pcre.backtrack_limit') < 50000000) {
            ini_set('pcre.backtrack_limit', '50000000');
        }

        $mpdf = new Mpdf([
            'mode'          => 'utf-8',
            'format'        => $orientation === 'L' ? 'A4-L' : 'A4',
            'orientation'   => $orientation,
            'tempDir'       => $tempDir,
            'default_font'  => 'dejavusans',
            // Hindi in the letterhead: dejavusans has no Devanagari, so let mPDF switch faces.
            'autoScriptToLang' => true,
            'autoLangToFont'   => true,
            'margin_top'    => 22,
            'margin_bottom' => 18,
            'margin_left'   => 12,
            'margin_right'  => 12,
            'margin_header' => 8,
            'margin_footer' => 8,
        ]);
        $mpdf->SetTitle($title);
        $mpdf->SetHTMLFooter($footer ?? '<div style="text-align:center; font-size:8pt; color:#555;">Page {PAGENO} of {nbpg}</div>');
        if ($draft) {
            $mpdf->SetWatermarkText('DRAFT');
            $mpdf->showWatermarkText = true;
        }
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }

    public static function signer(object $order): object
    {
        $e = DB::table('employee_master')->where('pk', $order->signed_by_employee_pk)->first(['first_name', 'middle_name', 'last_name']);

        return (object) [
            'name'        => $e ? NominationService::fullName($e) : '',
            'designation' => $order->signer_designation,
        ];
    }

    // ------------------------------------------------------------------ helpers

    private static function row(string $title, int $respPk, string $type, ?object $person, array $extra): object
    {
        return (object) array_merge([
            'responsibility' => $title,
            'respPk'         => $respPk,
            'type'           => $type,
            'name'           => $person->name ?? null,
            'formal'         => $person->formal ?? null,
            'code'           => $person->code ?? null,
            'email'          => $person->email ?? null,
            'mobile'         => $person->mobile ?? null,
            'photoUrl'       => $person->photoUrl ?? null,
            'photoFile'      => $person->photoFile ?? null,
            'assignmentPk'   => null,
            'employeePk'     => null,
            'studentPk'      => null,
            'runPk'          => null,
            'rank'           => null,
            'vacant'         => false,
            'missing'        => false,
        ], $extra);
    }

    /** OT profile data at generation time (A-03). */
    public static function students(array $pks): array
    {
        if (! $pks) {
            return [];
        }

        return DB::table('student_master')->whereIn('pk', array_unique($pks))
            ->get(['pk', 'first_name', 'middle_name', 'last_name', 'generated_OT_code', 'email', 'contact_no', 'photo_path'])
            ->mapWithKeys(fn ($s) => [(int) $s->pk => (object) [
                'name'      => NominationService::fullName($s),
                'code'      => $s->generated_OT_code,
                'email'     => $s->email,
                'mobile'    => $s->contact_no,
                'photoUrl'  => OfficeBearerService::photoUrl($s->photo_path),
                'photoFile' => self::photoFile($s->photo_path),
            ]])->all();
    }

    /** Employee data at generation time (A-03): the official email when there is one. */
    public static function employees(array $pks): array
    {
        $pks = array_values(array_unique(array_filter(array_map('intval', $pks))));
        if (! $pks) {
            return [];
        }

        $query = DB::table('employee_master as e')->whereIn('e.pk', $pks);
        $cols  = ['e.pk', 'e.first_name', 'e.middle_name', 'e.last_name', 'e.email', 'e.officalemail', 'e.mobile', 'e.profile_picture'];
        if (Schema::hasColumn('employee_master', 'appellation') && Schema::hasTable('appellation_master')) {
            $query->leftJoin('appellation_master as ap', 'ap.pk', '=', 'e.appellation');
            $cols[] = 'ap.appettation_name as appellation_name';
        }
        if (Schema::hasColumn('employee_master', 'designation_master_pk') && Schema::hasTable('designation_master')) {
            $query->leftJoin('designation_master as dm', 'dm.pk', '=', 'e.designation_master_pk');
            $cols[] = 'dm.designation_name';
        }

        return $query->get($cols)
            ->mapWithKeys(fn ($e) => [(int) $e->pk => (object) [
                'name'      => NominationService::fullName($e),
                // As the order writes staff: "Shri Shelesh Nawal, Deputy Director".
                'formal'    => self::formalName(NominationService::fullName($e), $e->appellation_name ?? null, $e->designation_name ?? null),
                'code'      => null,
                'email'     => $e->officalemail ?: $e->email,
                'mobile'    => $e->mobile,
                'photoUrl'  => OfficeBearerService::photoUrl($e->profile_picture),
                'photoFile' => self::photoFile($e->profile_picture),
            ]])->all();
    }

    private static function formalName(string $name, ?string $appellation, ?string $designation): string
    {
        $appellation = trim((string) $appellation);
        $designation = trim((string) $designation);
        $prefixed = $appellation !== '' && ! str_starts_with(mb_strtolower($name), mb_strtolower($appellation))
            ? "{$appellation} {$name}" : $name;

        return $designation !== '' ? "{$prefixed}, {$designation}" : $prefixed;
    }

    /** Local file of a public-disk photo for mPDF, or null when it is missing. */
    private static function photoFile(?string $path): ?string
    {
        $path = ltrim(trim((string) $path), '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        $file = public_path('storage/' . $path);

        return is_file($file) ? $file : null;
    }

    public static function checkHeader(array $data): array
    {
        $orderNo = trim((string) ($data['order_no'] ?? ''));
        if ($orderNo === '' || mb_strlen($orderNo) > 100) {
            self::fail('order_no', 'Enter the order number (at most 100 characters).');
        }

        $raw = (string) ($data['order_date'] ?? '');
        try {
            $date = Carbon::createFromFormat('Y-m-d', $raw, 'Asia/Kolkata');
        } catch (\Throwable) {
            $date = null;
        }
        if (! $date || $date->format('Y-m-d') !== $raw) {
            self::fail('order_date', 'Enter the order date.');
        }

        $signer = $data['signed_by'] ?? null;
        if (! is_numeric($signer) || ! DB::table('employee_master')->where('pk', (int) $signer)->exists()) {
            self::fail('signed_by', 'Choose the signing officer.');
        }

        $designation = trim((string) ($data['signer_designation'] ?? ''));
        if ($designation === '' || mb_strlen($designation) > 255) {
            self::fail('signer_designation', "Enter the signing officer's designation (at most 255 characters).");
        }

        $intro = trim((string) ($data['intro'] ?? ''));
        if ($intro === '' || mb_strlen($intro) > 3000) {
            self::fail('intro', 'Enter the opening paragraph (at most 3000 characters).');
        }

        return [
            'order_no'              => $orderNo,
            'order_date'            => $date->format('Y-m-d'),
            'signed_by_employee_pk' => (int) $signer,
            'signer_designation'    => $designation,
            'intro'                 => $intro,
        ];
    }

    private static function lockRule(int $coursePk): object
    {
        $rule = DB::table('election_rule')->where('course_master_pk', $coursePk)->lockForUpdate()->first();
        if (! $rule) {
            self::fail('course', 'This course has no Election Rules.');
        }

        return $rule;
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
