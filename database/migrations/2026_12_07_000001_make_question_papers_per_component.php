<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * COE question papers become component-wise: one paper per examination drive + subject +
 * component (examination_drive_component_maps.id), where it was one per drive + subject.
 *
 * Every existing paper (soft-deleted ones too) is kept as it is, files, status and history,
 * and becomes the paper of its subject's first component on that drive (lowest row id;
 * the Director Assessment's system row, source "Training Section", is never one). A paper
 * whose subject has no component left keeps NULL: COE's list still shows it.
 *
 * Idempotent: each step checks the schema first.
 */
return new class extends Migration
{
    private const COLUMN = 'examination_drive_component_map_id';

    /** Source of the Director Assessment's system row (ExaminationDriveComponentMap::DIRECTOR_SOURCE). */
    private const DIRECTOR_SOURCE = 'Training Section';

    public function up(): void
    {
        if (! Schema::hasTable('question_papers')) {
            return;
        }

        if (! Schema::hasColumn('question_papers', self::COLUMN)) {
            Schema::table('question_papers', function (Blueprint $table) {
                $table->unsignedBigInteger(self::COLUMN)->nullable()->after('subject_master_pk');
            });
        }

        $this->attachExistingPapers();

        // The foreign key on examination_drive_id leans on the old unique index: give it a
        // plain one first, then drop the old rule (several papers per drive + subject now).
        if (! $this->hasIndex('qp_drive_subject_index')) {
            Schema::table('question_papers', function (Blueprint $table) {
                $table->index(['examination_drive_id', 'subject_master_pk'], 'qp_drive_subject_index');
            });
        }
        if ($this->hasIndex('qp_drive_subject_unique')) {
            Schema::table('question_papers', function (Blueprint $table) {
                $table->dropUnique('qp_drive_subject_unique');
            });
        }
        // Some local databases carry an older experiment's rule (drive + subject + component_master_pk,
        // which this app leaves at 0): it would refuse a subject's second paper. Not on staging.
        if ($this->hasIndex('qp_drive_subject_component_unique')) {
            Schema::table('question_papers', function (Blueprint $table) {
                $table->dropUnique('qp_drive_subject_component_unique');
            });
        }
        // One paper per component (NULLs, papers without a component, may repeat).
        if (! $this->hasIndex('qp_drive_component_unique')) {
            Schema::table('question_papers', function (Blueprint $table) {
                $table->unique(self::COLUMN, 'qp_drive_component_unique');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('question_papers') || ! Schema::hasColumn('question_papers', self::COLUMN)) {
            return;
        }

        $twice = DB::table('question_papers')
            ->select('examination_drive_id', 'subject_master_pk')
            ->groupBy('examination_drive_id', 'subject_master_pk')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        if ($twice) {
            throw new RuntimeException('Some subjects have more than one question paper (one per component): '
                .'remove the extra papers before rolling back to one paper per subject.');
        }

        if ($this->hasIndex('qp_drive_component_unique')) {
            Schema::table('question_papers', function (Blueprint $table) {
                $table->dropUnique('qp_drive_component_unique');
            });
        }
        if (! $this->hasIndex('qp_drive_subject_unique')) {
            Schema::table('question_papers', function (Blueprint $table) {
                $table->unique(['examination_drive_id', 'subject_master_pk'], 'qp_drive_subject_unique');
            });
        }
        if ($this->hasIndex('qp_drive_subject_index')) {
            Schema::table('question_papers', function (Blueprint $table) {
                $table->dropIndex('qp_drive_subject_index');
            });
        }
        Schema::table('question_papers', function (Blueprint $table) {
            $table->dropColumn(self::COLUMN);
        });
    }

    /** Each paper without a component → its subject's first component on the drive, not one already taken. */
    private function attachExistingPapers(): void
    {
        $taken = DB::table('question_papers')->whereNotNull(self::COLUMN)->pluck(self::COLUMN)
            ->map(fn ($id) => (int) $id)->flip()->all();

        DB::table('question_papers')->whereNull(self::COLUMN)->orderBy('id')
            ->get(['id', 'examination_drive_id', 'subject_master_pk'])
            ->each(function ($paper) use (&$taken) {
                $componentId = DB::table('examination_drive_component_maps')
                    ->where('examination_drive_id', $paper->examination_drive_id)
                    ->where('subject_master_pk', $paper->subject_master_pk)
                    ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '<>', self::DIRECTOR_SOURCE))
                    ->when($taken !== [], fn ($q) => $q->whereNotIn('id', array_keys($taken)))
                    ->orderBy('id')
                    ->value('id');
                if ($componentId === null) {
                    return;
                }

                DB::table('question_papers')->where('id', $paper->id)->update([self::COLUMN => $componentId]);
                $taken[(int) $componentId] = true;
            });
    }

    private function hasIndex(string $name): bool
    {
        return DB::select('SHOW INDEX FROM question_papers WHERE Key_name = ?', [$name]) !== [];
    }
};
