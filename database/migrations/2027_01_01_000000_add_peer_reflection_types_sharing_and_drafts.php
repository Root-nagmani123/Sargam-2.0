<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peer Evaluation: reflection response types, sharing results with OTs, drafts.
 *
 * Additive only, and every default keeps existing rows as they are, except that
 * is_shared starts at 0: an OT sees the ratings they received only once an admin
 * shares them.
 */
return new class extends Migration
{
    /** @return array<string, array<string, callable(Blueprint): mixed>> table => column => definition */
    private function columns(): array
    {
        return [
            'peer_reflection_fields' => [
                'response_type' => fn (Blueprint $t) => $t->string('response_type', 20)->default('text'),
                'options' => fn (Blueprint $t) => $t->json('options')->nullable(),
                'is_required' => fn (Blueprint $t) => $t->boolean('is_required')->default(false),
                'allow_other' => fn (Blueprint $t) => $t->boolean('allow_other')->default(false),
                'min_select' => fn (Blueprint $t) => $t->unsignedTinyInteger('min_select')->nullable(),
                'max_select' => fn (Blueprint $t) => $t->unsignedTinyInteger('max_select')->nullable(),
                'placeholder' => fn (Blueprint $t) => $t->string('placeholder')->nullable(),
                'max_chars' => fn (Blueprint $t) => $t->unsignedSmallInteger('max_chars')->nullable(),
            ],
            'peer_group_members' => [
                'is_shared' => fn (Blueprint $t) => $t->boolean('is_shared')->default(false),
                'show_evaluators' => fn (Blueprint $t) => $t->boolean('show_evaluators')->default(false),
                'show_remarks' => fn (Blueprint $t) => $t->boolean('show_remarks')->default(true),
                'show_reflections' => fn (Blueprint $t) => $t->boolean('show_reflections')->default(true),
                'shared_at' => fn (Blueprint $t) => $t->dateTime('shared_at')->nullable(),
                // user_credentials.pk of the admin who shared it.
                'shared_by' => fn (Blueprint $t) => $t->unsignedBigInteger('shared_by')->nullable(),
            ],
        ];
    }

    public function up(): void
    {
        foreach ($this->columns() as $table => $columns) {
            foreach ($columns as $name => $define) {
                if (! Schema::hasColumn($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $define($t));
                }
            }
        }

        // Kept out of peer_scores on purpose: a row there means "submitted" to
        // every report.
        if (! Schema::hasTable('peer_evaluation_drafts')) {
            Schema::create('peer_evaluation_drafts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('group_id');
                $table->unsignedBigInteger('evaluator_id'); // user_credentials.pk
                $table->json('payload');
                $table->timestamps();
                $table->unique(['group_id', 'evaluator_id'], 'peer_drafts_group_evaluator_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('peer_evaluation_drafts');

        foreach ($this->columns() as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(
                array_values(array_filter(array_keys($columns), fn ($name) => Schema::hasColumn($table, $name)))
            ));
        }
    }
};
