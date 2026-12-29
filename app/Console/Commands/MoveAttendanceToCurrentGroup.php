<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Move a session's saved attendance to the group the session has now.
 *
 * Changing the group of a session after attendance was marked leaves the saved rows
 * under the old group, where the attendance pages no longer look. Only rows of OTs who
 * are in the current group move; the rest stay where they are. Statuses are not changed.
 * A "Not Marked" row in the current group does not count as saved: it swaps places with
 * the marked row under the old group, so no row is deleted.
 *
 * Reports only, unless --apply is given. Safe to re-run: moved rows are not found again.
 */
class MoveAttendanceToCurrentGroup extends Command
{
    protected $signature = 'attendance:move-to-current-group
        {timetable* : Session (timetable) pk, one or more}
        {--apply : Move the rows; without it nothing is changed}';

    protected $description = 'Move saved attendance to the group a session was changed to after marking';

    private const STATUS = [
        '0' => 'Not Marked', '1' => 'Present', '2' => 'Late', '3' => 'Absent',
        '4' => 'MDO', '5' => 'Escort', '6' => 'Medical', '7' => 'Other',
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $failed = false;

        $this->info('Database: ' . DB::connection()->getDatabaseName() . ($apply ? '' : ' (report only, nothing is changed)'));

        foreach (array_unique($this->argument('timetable')) as $timetablePk) {
            if (! ctype_digit((string) $timetablePk)) {
                $this->error("Not a session pk: {$timetablePk}");
                $failed = true;

                continue;
            }

            $done = DB::transaction(fn () => $this->moveSession((int) $timetablePk, $apply));
            $failed = $failed || ! $done;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function moveSession(int $timetablePk, bool $apply): bool
    {
        $this->newLine();

        $session = DB::table('timetable')->where('pk', $timetablePk)->first(['subject_topic', 'START_DATE', 'class_session']);
        $mappings = DB::table('course_group_timetable_mapping')
            ->where('timetable_pk', $timetablePk)
            ->get(['group_pk', 'Programme_pk']);

        if (! $session || $mappings->count() !== 1) {
            $this->error("Session {$timetablePk}: skipped, needs exactly one current group (found {$mappings->count()}).");

            return false;
        }

        $group = (int) $mappings[0]->group_pk;
        $course = (int) $mappings[0]->Programme_pk;
        $this->line("Session {$timetablePk}: {$session->subject_topic}, {$session->START_DATE}, {$session->class_session}");

        $members = DB::table('student_course_group_map')
            ->where('group_type_master_course_master_map_pk', $group)
            ->distinct()
            ->pluck('student_master_pk')
            ->flip();

        $rows = DB::table('course_student_attendance')
            ->where('timetable_pk', $timetablePk)
            ->where('course_master_pk', $course)
            ->when($apply, fn ($q) => $q->lockForUpdate())
            ->get();

        [$current, $old] = $rows->partition(fn ($r) => (int) $r->group_type_master_course_master_map_pk === $group);
        $isMarked = fn ($r) => ! in_array($r->status, [null, '0'], true);
        [$saved, $notMarked] = $current->partition($isMarked);
        $alreadySaved = $saved->pluck('Student_master_pk')->flip();
        $notMarked = $notMarked->reject(fn ($r) => $alreadySaved->has($r->Student_master_pk))->groupBy('Student_master_pk');

        [$ofMembers, $staying] = $old->partition(fn ($r) => $members->has($r->Student_master_pk));
        [$conflicts, $free] = $ofMembers->partition(fn ($r) => $alreadySaved->has($r->Student_master_pk)
            || ($notMarked->has($r->Student_master_pk) && ! $isMarked($r)));

        // Two old rows for one OT: which one is right is not for a script to decide.
        $repeated = $free->groupBy('Student_master_pk')->filter(fn ($g) => $g->count() > 1);
        $move = $free->reject(fn ($r) => $repeated->has($r->Student_master_pk));

        // Not Marked rows of the OTs who move: they take the old group in exchange.
        $swap = $move->keyBy('Student_master_pk')->intersectByKeys($notMarked);

        $covered = $current->pluck('Student_master_pk')->flip()->union($move->pluck('Student_master_pk')->flip());
        $withoutRow = $members->diffKeys($covered);

        $this->table(['', 'OTs'], [
            ["In the current group ({$group})", $members->count()],
            ['To move from group ' . ($move->pluck('group_type_master_course_master_map_pk')->unique()->implode(', ') ?: '-'), $move->count()],
            ['  of these, replacing a Not Marked row', $swap->count()],
            ['Left alone: not in the current group', $staying->count()],
            ['Left alone: already saved in the current group', $conflicts->count()],
            ['Left alone: more than one old row', $repeated->count()],
            ['In the current group with no saved row', $withoutRow->count()],
        ]);
        foreach ($move->countBy('status') as $status => $count) {
            $this->line('  to move as ' . (self::STATUS[$status] ?? 'no status') . ": {$count}");
        }
        if ($withoutRow->isNotEmpty()) {
            $names = DB::table('student_master')->whereIn('pk', $withoutRow->keys()->take(20))->get(['generated_OT_code', 'display_name']);
            $this->line('  no saved row: ' . $names->map(fn ($s) => "{$s->display_name} ({$s->generated_OT_code})")->implode(', ')
                . ($withoutRow->count() > 20 ? ', ...' : ''));
        }

        if (! $apply || $move->isEmpty()) {
            return true;
        }

        // The rows as they were, so the move can be undone.
        $backup = 'attendance-group-moves/' . $timetablePk . '-' . now()->format('Ymd-His-u') . '.json';
        if (! Storage::disk('local')->put($backup, $move->concat($swap->keys()->flatMap(fn ($ot) => $notMarked[$ot]))->values()->toJson(JSON_PRETTY_PRINT))) {
            throw new RuntimeException("Could not write the backup {$backup}; nothing was moved.");
        }

        $moved = DB::table('course_student_attendance')
            ->whereIn('pk', $move->pluck('pk'))
            ->update(['group_type_master_course_master_map_pk' => $group]);
        if ($moved !== $move->count()) {
            throw new RuntimeException("Expected to move {$move->count()} rows, moved {$moved}; session {$timetablePk} rolled back.");
        }

        foreach ($swap as $ot => $oldRow) {
            DB::table('course_student_attendance')
                ->whereIn('pk', $notMarked[$ot]->pluck('pk'))
                ->update(['group_type_master_course_master_map_pk' => $oldRow->group_type_master_course_master_map_pk]);
        }

        $this->info("Moved {$moved} rows. Previous rows: " . Storage::disk('local')->path($backup));

        return true;
    }
}
