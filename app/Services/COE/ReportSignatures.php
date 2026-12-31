<?php

namespace App\Services\COE;

use App\Models\COE\SignatureMaster;
use App\Models\ExaminationDrive;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The signatories a COE report prints, from Signature Master (Active rows, newest first). An
 * AAO is told apart by their employee's department: the Training (Induction) one signs the
 * Director's Assessment, the COE section's (or, failing that, another section's) the rest.
 *
 * Each: as (what the page calls them), role (printed), name, path (image on disk; null: no row,
 * or its image is gone, so the line is left blank).
 */
class ReportSignatures
{
    private const AAO = ['AAO', 'ASSISTANT ADMINISTRATIVE OFFICER'];

    private const UDC = ['UDC', 'UPPER DIVISION CLERK'];

    private const TRAINING_INDUCTION = '/training\s*\(?\s*induction/i';

    public function __construct(private CourseCoordinatorService $coordinators)
    {
    }

    /** AAO (Training – Induction), the course's Course Coordinator, COE. */
    public function directorAssessment(ExaminationDrive $drive): array
    {
        [$rows, $departments] = $this->rows();
        $aao = $rows->first(fn ($s) => self::is($s, self::AAO) && preg_match(self::TRAINING_INDUCTION, $departments($s)));

        $coursePk = (int) $drive->course_master_pk;
        $cc = $rows->first(fn ($s) => $this->isCoordinator($s, $coursePk));
        $ccName = DB::table('faculty_master')->whereIn('pk', $this->coordinators->coordinatorFacultyPks($coursePk))->value('full_name');
        $course = CourseParticipants::plainName($drive->course?->couse_short_name) ?: CourseParticipants::plainName($drive->course?->course_name);

        return [
            self::sign('AAO (Training – Induction)', 'AAO (Training – Induction)', $aao),
            self::sign('Course Coordinator', 'Course Coordinator, '.$course, $cc, $ccName),
            self::sign('Controller of Examinations', 'Controller of Examinations', $this->coe($rows, $coursePk)),
        ];
    }

    /** UDC, AAO (COE section), COE. */
    public function results(ExaminationDrive $drive): array
    {
        [$rows, $departments] = $this->rows();
        // Not the Training (Induction) one; the COE department's own first.
        $pick = fn (array $names) => $rows
            ->filter(fn ($s) => self::is($s, $names) && ! preg_match(self::TRAINING_INDUCTION, $departments($s)))
            ->sortBy(fn ($s) => strcasecmp(trim($departments($s)), 'COE') === 0 ? 0 : 1)->first();

        return [
            self::sign('UDC', 'Upper Division Clerk (UDC)', $pick(self::UDC)),
            self::sign('AAO', 'Asst. Administrative Officer (AAO)', $pick(self::AAO)),
            self::sign('Controller of Examinations', 'Controller of Examinations', $this->coe($rows, (int) $drive->course_master_pk)),
        ];
    }

    /** @return array{0: Collection, 1: callable(SignatureMaster): string} the Active rows, and a row's employee's department */
    private function rows(): array
    {
        $rows = SignatureMaster::query()->where('active_inactive', 1)->orderByDesc('pk')->get();
        $names = DB::table('employee_master as e')
            ->join('department_master as d', 'd.pk', '=', 'e.department_master_pk')
            ->whereIn('e.pk', $rows->pluck('employee_master_pk')->filter()->unique()->all())
            ->pluck('d.department_name', 'e.pk');

        return [$rows, fn ($s) => (string) ($names[$s->employee_master_pk] ?? '')];
    }

    /** COE / COE-Incharge; else an HR alias of it (Deputy Director), unless that is the course's CC. */
    private function coe(Collection $rows, int $coursePk): ?SignatureMaster
    {
        return $rows->first(fn ($s) => self::is($s, ['COE', 'COE-INCHARGE']))
            ?? $rows->first(fn ($s) => MarksheetService::signatoryOf($s->designation_name) === 'COE' && ! $this->isCoordinator($s, $coursePk));
    }

    private function isCoordinator(SignatureMaster $s, int $coursePk): bool
    {
        return $s->employee_master_pk && in_array((int) $s->employee_master_pk, $this->coordinators->coordinatorUserIds($coursePk), true);
    }

    private static function is(SignatureMaster $s, array $designations): bool
    {
        return in_array(strtoupper(trim((string) $s->designation_name)), $designations, true);
    }

    private static function sign(string $as, string $role, ?SignatureMaster $s, ?string $name = null): array
    {
        $file = (string) $s?->signature_path;
        $disk = Storage::disk(SignatureMaster::DISK);

        return [
            'as' => $as,
            'role' => $role,
            'name' => CourseParticipants::plainName($s->person_name ?? $name),
            'path' => $file !== '' && $disk->exists($file) ? $disk->path($file) : null,
        ];
    }
}
