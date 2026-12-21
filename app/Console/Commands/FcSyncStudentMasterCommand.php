<?php

namespace App\Console\Commands;

use App\Services\FC\StudentMasterSyncService;
use Illuminate\Console\Command;

/**
 * Command-line twin of the "Sync Student Master" page.
 *
 * Without --apply it only reports what would be written (dry run).
 *
 *   php artisan fc:sync-student-master                       # dry run, all migrated trainees
 *   php artisan fc:sync-student-master --course=12           # dry run, one course
 *   php artisan fc:sync-student-master --pk=43223 --detail   # one trainee, every column
 *   php artisan fc:sync-student-master --apply               # write (only empty columns)
 *   php artisan fc:sync-student-master --undo=7              # revert run 7
 */
class FcSyncStudentMasterCommand extends Command
{
    protected $signature = 'fc:sync-student-master
        {--apply : Write the changes (default is a dry run)}
        {--course= : Only this course_master.pk}
        {--pk=* : Only these student_master.pk values}
        {--groups= : Comma-separated field groups (default: all)}
        {--detail : List every column decision per trainee}
        {--undo= : Revert the given sync run id}';

    protected $description = 'Fill empty student_master columns of migrated FC trainees from their FC registration forms';

    public function handle(StudentMasterSyncService $sync): int
    {
        if ($this->option('undo')) {
            $r = $sync->undo((int) $this->option('undo'), null);
            $this->info("Run {$this->option('undo')} undone: {$r['reverted']} value(s) reverted, {$r['skipped']} left (changed since).");

            return self::SUCCESS;
        }

        $groups = $this->option('groups')
            ? $sync->normaliseGroups(array_map('trim', explode(',', (string) $this->option('groups'))))
            : array_keys(StudentMasterSyncService::GROUPS);

        $rows = $sync->loadRows([
            'course' => $this->option('course'),
            'pks' => $this->option('pk'),
        ]);
        $plans = $sync->plan($rows, $groups);

        $byStatus = ['needs' => 0, 'synced' => 0, 'blocked' => 0, 'no_form' => 0];
        $byColumn = [];
        foreach ($plans as $p) {
            $byStatus[$p['status']]++;
            foreach ($p['changes'] as $c) {
                $byColumn[$c['column']][$c['action']] = ($byColumn[$c['column']][$c['action']] ?? 0) + 1;
            }
        }

        $this->line('Trainees: '.count($plans)
            ." | needs sync: {$byStatus['needs']} | nothing to fill: {$byStatus['synced']}"
            ." | blocked (identity): {$byStatus['blocked']} | no form: {$byStatus['no_form']}");

        $actions = ['fill', 'has_value', 'too_long', 'invalid', 'unmapped', 'lookup_unknown', 'file_missing', 'name_taken', 'group_off'];
        $table = [];
        foreach ($byColumn as $col => $counts) {
            $table[] = array_merge([$col], array_map(fn ($a) => $counts[$a] ?? '', $actions));
        }
        $this->table(array_merge(['column'], $actions), $table);

        foreach ($plans as $p) {
            if ($p['status'] === 'blocked') {
                $this->warn("BLOCKED sm.pk={$p['pk']} {$p['login']}: {$p['reason']}");
            }
            if ($this->option('detail')) {
                $this->line("— sm.pk={$p['pk']} {$p['login']} [{$p['status']}]");
                foreach ($p['changes'] as $c) {
                    $this->line(sprintf('   %-24s %-14s %s → %s', $c['column'], $c['action'],
                        json_encode($c['current'], JSON_UNESCAPED_UNICODE), json_encode($c['new'], JSON_UNESCAPED_UNICODE)));
                }
            }
        }

        if (! $this->option('apply')) {
            $this->comment('Dry run — nothing written. Re-run with --apply to write.');

            return self::SUCCESS;
        }

        $pks = array_column(array_filter($plans, fn ($p) => $p['status'] === 'needs'), 'pk');
        $summary = $sync->apply($pks, $groups, null, 'command');
        $this->info("Run {$summary['run_id']}: {$summary['students_updated']} trainee(s), {$summary['fields_filled']} field(s), {$summary['photos_copied']} photo(s).");

        return self::SUCCESS;
    }
}
