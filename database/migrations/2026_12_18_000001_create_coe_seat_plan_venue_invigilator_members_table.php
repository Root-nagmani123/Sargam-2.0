<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * COE → Venue Allocation → Add / Edit Invigilators: several people per role per room
 * (decided 2026-12-18). Chief Invigilator, Invigilator and Assistant Invigilator may each be
 * several faculty members; MTS stays one per room (enforced in VenueAllocationController).
 *
 * One row per person: room (coe_seat_plan_venues) + role + the person, a faculty member
 * (faculty_master) for chief / invigilator / assistant, an employee (employee_master,
 * Multi Tasking Staff) for mts. A faculty member holds one role in a room, an employee too.
 *
 * Replaces coe_seat_plan_venue_invigilators (one column per role, so one person each). Its
 * assignments are copied here; the old table is left in place but no longer read or written.
 *
 * Type mapping, checked against the live schema:
 *   coe_seat_plan_venues.pk  bigint UNSIGNED
 *   faculty_master.pk        bigint UNSIGNED
 *   employee_master.pk       bigint UNSIGNED
 *
 * Deployment: migration first, then code (the old code keeps working on the old table until
 * then). Rollback drops this table; the old table still holds what it held at copy time.
 */
return new class extends Migration
{
    private const TABLE = 'coe_seat_plan_venue_invigilator_members';

    private const OLD = 'coe_seat_plan_venue_invigilators';

    /** Old column => [role, column here]. */
    private const COPY = [
        'chief_faculty_pk' => ['chief', 'faculty_pk'],
        'invigilator_faculty_pk' => ['invigilator', 'faculty_pk'],
        'assistant_faculty_pk' => ['assistant', 'faculty_pk'],
        'mts_employee_pk' => ['mts', 'employee_pk'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $table) {
                $table->id('pk');
                $table->unsignedBigInteger('seat_plan_venue_pk');
                $table->string('role', 20)->comment('chief | invigilator | assistant | mts');
                $table->unsignedBigInteger('faculty_pk')->nullable()->comment('chief / invigilator / assistant (faculty_master)');
                $table->unsignedBigInteger('employee_pk')->nullable()->comment('mts (employee_master, Multi Tasking Staff)');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_date')->useCurrent();

                $table->index(['seat_plan_venue_pk', 'role'], 'coe_spvim_room_role_index');
                // One role per person in a room (MySQL lets the NULL side repeat).
                $table->unique(['seat_plan_venue_pk', 'faculty_pk'], 'coe_spvim_room_faculty_unique');
                $table->unique(['seat_plan_venue_pk', 'employee_pk'], 'coe_spvim_room_employee_unique');

                // Removing the room from the plan takes its invigilators with it; so does
                // deleting the person from their master (the role simply loses them).
                $table->foreign('seat_plan_venue_pk', 'coe_spvim_room_foreign')
                    ->references('pk')->on('coe_seat_plan_venues')->cascadeOnDelete();
                $table->foreign('faculty_pk', 'coe_spvim_faculty_foreign')
                    ->references('pk')->on('faculty_master')->cascadeOnDelete();
                $table->foreign('employee_pk', 'coe_spvim_employee_foreign')
                    ->references('pk')->on('employee_master')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable(self::OLD) || DB::table(self::TABLE)->exists()) {
            return;
        }

        DB::table(self::OLD)->orderBy('pk')->chunk(500, function ($rows) {
            $insert = [];
            foreach ($rows as $r) {
                $seen = [];
                foreach (self::COPY as $old => [$role, $column]) {
                    $pk = $r->{$old};
                    // A faculty member saved in two roles of one room (never allowed) keeps the first.
                    if (! $pk || isset($seen[$column . $pk])) {
                        continue;
                    }
                    $seen[$column . $pk] = true;
                    $insert[] = [
                        'seat_plan_venue_pk' => $r->seat_plan_venue_pk,
                        'role' => $role,
                        'faculty_pk' => $column === 'faculty_pk' ? $pk : null,
                        'employee_pk' => $column === 'employee_pk' ? $pk : null,
                        'created_by' => $r->modified_by ?? $r->created_by,
                        'created_date' => $r->modified_date ?? $r->created_date,
                    ];
                }
            }
            if ($insert !== []) {
                DB::table(self::TABLE)->insert($insert);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
