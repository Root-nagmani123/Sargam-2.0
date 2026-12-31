<?php

namespace Database\Seeders;

use App\Models\COE\EvaluationMark;
use App\Models\COE\SeatPlan;
use App\Services\COE\DutyPayService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DEV ONLY. Demo data for COE → Duty Pay, built the way the real flow leaves it, so the three Duty Pay
 * pages show figures:
 *
 *   Duty Pay Settings   → rates (Chief raised 300 → 350 from 15 Dec 2026, so one is Archived)
 *   Examination Drive   → "DEMO Duty Pay – Mid-Term Exam" (course 41), 3 components with exam dates
 *   Venue Allocation    → 3 frozen seating plans (+1 not frozen, which is never paid) with
 *                         Chief / Assistant / MTS in each room
 *   Result Entry        → approved marks with evaluated_by_faculty_pk (scripts), on a normal and a
 *                         "Hindi (DEMO)" subject
 *   Payment status      → one person marked Paid for December 2026
 *
 * Run:     php8.2 artisan db:seed --class=CoeDutyPayDummySeeder
 * Remove:  php8.2 artisan tinker --execute="(new Database\Seeders\CoeDutyPayDummySeeder)->clean();"
 * Running it again removes the previous demo rows first. Every row is tagged "DEMO".
 */
class CoeDutyPayDummySeeder extends Seeder
{
    public const DRIVE = 'DEMO Duty Pay – Mid-Term Exam';

    public const HINDI = 'Hindi (DEMO)';

    public const TAG = 'DEMO';

    public function run(): void
    {
        $course = 41; // 24th Mid-Career Programme Phase-III 2026 (active on dev)
        $students = DB::table('student_master')->where('course_master_pk', $course)->orderBy('pk')->limit(6)->pluck('pk')->all();
        if (! DB::table('course_master')->where('pk', $course)->exists() || count($students) < 6) {
            $this->command?->error('Needs course 41 with 6 students (dev DB).');

            return;
        }

        $this->clean();
        $pay = app(DutyPayService::class);

        DB::transaction(function () use ($course, $students, $pay) {
            // 1. Duty Pay Settings: rates. Chief's second rate archives the first (history).
            foreach ([
                ['chief', 300, 'session_completed', '2026-04-01', 'DEMO O.O. 12/2026'],
                ['assistant', 200, 'session_completed', '2026-04-01', 'DEMO O.O. 12/2026'],
                ['mts', 100, 'session_completed', '2026-04-01', 'DEMO O.O. 12/2026'],
                ['evaluation', 15, 'script', '2026-04-01', 'DEMO O.O. 12/2026'],
                ['chief', 350, 'session_completed', '2026-12-15', 'DEMO O.O. 31/2026 (revised)'],
            ] as [$role, $rate, $basis, $from, $remarks]) {
                if (! isset(DutyPayService::roles()[$role])) {
                    continue; // evaluation pay is off (DutyPayService::WITH_EVALUATION)
                }
                $pay->saveRate(['duty_role' => $role, 'rate' => $rate, 'pay_basis' => $basis,
                    'effective_from' => $from, 'remarks' => $remarks], null);
            }

            // 2. Examination Drive with three components (exam dates).
            $drive = DB::table('examination_drives')->insertGetId([
                'drive_name' => self::DRIVE, 'course_master_pk' => $course, 'phase' => 2026, 'academic_session' => 2026,
                'start_date' => '2026-12-01', 'end_date' => '2027-01-02', 'status' => 1, 'cc_status' => 'approved',
                'created_date' => now(),
            ]);
            $hindi = DB::table('subject_master')->insertGetId(['subject_name' => self::HINDI, 'active_inactive' => 0]);
            $component = 17; // Report Writing
            $dcm = fn (int $subject, string $date) => DB::table('examination_drive_component_maps')->insertGetId([
                'examination_drive_id' => $drive, 'subject_master_pk' => $subject, 'component_master_pk' => $component,
                'max_marks' => 100, 'passing_marks' => 50, 'weightage' => 0, 'source' => 'Faculty',
                'exam_date' => $date, 'exam_end_date' => $date,
            ]);
            $pubAdmin = $dcm(1, '2026-12-10'); // Public Administration
            $economics = $dcm(2, '2026-12-22'); // Economics
            $law = $dcm(3, '2027-01-02');      // Law (still ahead → Upcoming)
            $dcm($hindi, '2026-12-11');

            // 3. Venue Allocation: frozen seating plans, invigilators per room (employee pks).
            //    Chief 10839 / 10066 = faculty in Group A (so they also evaluate), Assistant = LDCs, MTS.
            $plan = function (int $map, string $exam, string $date, ?string $frozenOn, array $rooms) use ($course) {
                $sp = DB::table('coe_seat_plans')->insertGetId([
                    'plan_name' => self::TAG.' '.$exam, 'course_master_pk' => $course, 'batch' => 2026,
                    'examination_drive_component_map_id' => $map, 'exam_name' => $exam, 'exam_date' => $date,
                    'status' => $frozenOn ? SeatPlan::STATUS_PUBLISHED : SeatPlan::STATUS_ALLOCATED,
                    'published_at' => $frozenOn,
                ]);
                foreach ($rooms as $venue => $people) {
                    $room = DB::table('coe_seat_plan_venues')->insertGetId(['seat_plan_pk' => $sp, 'venue_id' => $venue]);
                    foreach ($people as [$role, $emp]) {
                        DB::table('coe_seat_plan_venue_invigilator_members')->insert(
                            ['seat_plan_venue_pk' => $room, 'role' => $role, 'employee_pk' => $emp, 'faculty_pk' => null]);
                    }
                }
            };
            // a) 10 Dec, frozen 1 Dec → Chief at 300 (old rate), two rooms. Completed.
            $plan($pubAdmin, 'Public Administration – Report Writing', '2026-12-10', '2026-12-01 11:00:00', [
                1 => [['chief', 10839], ['assistant', 10005], ['mts', 10036]],
                2 => [['chief', 10066], ['assistant', 10296], ['mts', 10114]],
            ]);
            // b) 22 Dec, frozen 18 Dec → Chief at 350 (new rate). Completed.
            $plan($economics, 'Economics – Report Writing', '2026-12-22', '2026-12-18 16:30:00', [
                1 => [['chief', 10839], ['assistant', 10345], ['mts', 10036]],
            ]);
            // c) 2 Jan 2027, frozen 28 Dec → Upcoming, not paid yet (month 2027-01).
            $plan($law, 'Law – Report Writing', '2027-01-02', '2026-12-28 10:00:00', [
                2 => [['chief', 10066], ['assistant', 10005], ['mts', 10114]],
            ]);
            // d) Not frozen → never a duty (Romeo 10123 does not appear anywhere).
            $plan($economics, 'Economics – Report Writing (not frozen)', '2026-12-22', null, [
                3 => [['chief', 10123]],
            ]);

            // 4. Result Entry: approved marks with the evaluating faculty → answer scripts.
            //    Faculty 1 (Sriram) evaluates Public Administration: 4 approved, 1 absent, 1 draft → 4 scripts.
            foreach ($students as $i => $student) {
                DB::table('coe_evaluation_marks')->insert([
                    'examination_drive_id' => $drive, 'subject_master_pk' => 1, 'component_master_pk' => $component,
                    'student_master_pk' => $student,
                    'marks' => $i === 4 ? null : 60 + $i, 'is_absent' => $i === 4 ? 1 : 0,
                    'status' => $i === 5 ? EvaluationMark::STATUS_DRAFT : EvaluationMark::STATUS_APPROVED,
                    'evaluated_by_faculty_pk' => 1, 'approved_at' => $i === 5 ? null : '2026-12-12 15:00:00',
                ]);
            }
            //    Faculty 2 (Aswathi) evaluates Hindi (DEMO): 3 approved → 3 Hindi scripts.
            foreach (array_slice($students, 0, 3) as $student) {
                DB::table('coe_evaluation_marks')->insert([
                    'examination_drive_id' => $drive, 'subject_master_pk' => $hindi, 'component_master_pk' => $component,
                    'student_master_pk' => $student, 'marks' => 70, 'is_absent' => 0,
                    'status' => EvaluationMark::STATUS_APPROVED, 'evaluated_by_faculty_pk' => 2,
                    'approved_at' => '2026-12-13 12:00:00',
                ]);
            }
        });

        // 5. Payment status: COE marks one Assistant (Rohan, 10005) paid for December 2026.
        $pay->setPaymentStatus('2026-12', [10005], DutyPayService::PAY_PAID,
            ['paid_on' => '2026-12-29', 'payment_mode' => 'Bank transfer (NEFT)', 'reference' => 'DEMO/BILL/2026-12/001'], null);

        $this->command?->info('Duty Pay demo data added (drive "'.self::DRIVE.'").');
    }

    /** Removes every demo row this seeder made. */
    public function clean(): void
    {
        DB::transaction(function () {
            $drives = DB::table('examination_drives')->where('drive_name', self::DRIVE)->pluck('id')->all();
            $maps = DB::table('examination_drive_component_maps')->whereIn('examination_drive_id', $drives ?: [0])->pluck('id')->all();
            $plans = DB::table('coe_seat_plans')->whereIn('examination_drive_component_map_id', $maps ?: [0])
                ->where('plan_name', 'like', self::TAG.' %')->pluck('pk')->all();
            $rooms = DB::table('coe_seat_plan_venues')->whereIn('seat_plan_pk', $plans ?: [0])->pluck('pk')->all();

            DB::table('coe_seat_plan_venue_invigilator_members')->whereIn('seat_plan_venue_pk', $rooms ?: [0])->delete();
            DB::table('coe_seat_plan_venues')->whereIn('pk', $rooms ?: [0])->delete();
            DB::table('coe_seat_plans')->whereIn('pk', $plans ?: [0])->delete();
            DB::table('coe_evaluation_marks')->whereIn('examination_drive_id', $drives ?: [0])->delete();
            DB::table('examination_drive_component_maps')->whereIn('id', $maps ?: [0])->delete();
            DB::table('examination_drives')->whereIn('id', $drives ?: [0])->delete();
            DB::table('subject_master')->where('subject_name', self::HINDI)->delete();
            DB::table('coe_duty_payments')->where('bill_reference', 'like', self::TAG.'/%')->delete();
            DB::table('coe_duty_payment_logs')->where('details', 'like', '%'.self::TAG.'/%')->delete();
            // Rates: the demo's only (remarks start with DEMO); replaced_by links among them go too.
            DB::table('coe_duty_rates')->where('remarks', 'like', self::TAG.' %')->delete();
        });
    }
}
