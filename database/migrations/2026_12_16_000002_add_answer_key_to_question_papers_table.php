<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('question_papers', 'answer_key')) {
            return;
        }

        Schema::table('question_papers', function (Blueprint $table) {
            // An objective paper's answer key (Online / Offline Objective), NULL otherwise. JSON:
            // per set letter, the correct option (A-D) of each numbered question in order; a
            // single or shuffled paper keeps Set A only (App\Support\COE\AnswerKey).
            $table->text('answer_key')->nullable()->after('paper_sets');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('question_papers', 'answer_key')) {
            return;
        }

        Schema::table('question_papers', function (Blueprint $table) {
            $table->dropColumn('answer_key');
        });
    }
};
