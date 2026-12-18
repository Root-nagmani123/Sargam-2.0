<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The overall feedback rating is the mean of the content and presentation stars, so it can be
 * x.5, but topic_feedback and supporting_faculty_feedback store it in integer columns: stars of
 * 4 and 5 were saved as 5. DECIMAL(2,1) holds 1.0-5.0 exactly, and rows that were rounded are
 * recomputed from their stars.
 *
 * Neither table has a create migration and live databases drift, so the live column is read
 * first and its nullability and comment are kept; each step is skipped once done.
 *
 * down() converts back to the old integer type. MySQL rounds x.5 away from zero there, which is
 * what the original inserts did, so the old values come back exactly.
 */
return new class extends Migration
{
    /** table => the integer type rating had before this migration */
    private const TABLES = [
        'topic_feedback' => 'INT',
        'supporting_faculty_feedback' => 'TINYINT UNSIGNED',
    ];

    public function up(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            $column = $this->ratingColumn($table);
            if ($column === null) {
                continue;
            }

            if (! str_starts_with($column->Type, 'decimal')) {
                $this->modify($table, 'DECIMAL(2,1)', $column);
            }

            // Only the rows the integer column rounded: two stars with an odd total, saved as the
            // half rounded up. Early rows whose rating does not follow their stars at all are left
            // as they are. Both timestamp columns are assigned to themselves: topic_feedback
            // declares created_date ON UPDATE CURRENT_TIMESTAMP too, and a bare UPDATE would
            // rewrite every touched row's submission date.
            DB::statement("
                UPDATE {$table}
                SET rating = (content + presentation) / 2,
                    created_date = created_date,
                    modified_date = modified_date
                WHERE content REGEXP '^[1-5]$'
                  AND presentation REGEXP '^[1-5]$'
                  AND (content + presentation) % 2 = 1
                  AND rating = (content + presentation + 1) / 2
            ");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => $type) {
            $column = $this->ratingColumn($table);
            if ($column === null || ! str_starts_with($column->Type, 'decimal')) {
                continue;
            }

            $this->modify($table, $type, $column);
        }
    }

    private function ratingColumn(string $table): ?object
    {
        return DB::selectOne("SHOW FULL COLUMNS FROM {$table} WHERE Field = 'rating'");
    }

    private function modify(string $table, string $type, object $column): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s MODIFY rating %s %s COMMENT %s',
            $table,
            $type,
            $column->Null === 'YES' ? 'NULL DEFAULT NULL' : 'NOT NULL',
            DB::getPdo()->quote($column->Comment)
        ));
    }
};
