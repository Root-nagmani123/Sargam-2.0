<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('question_papers', 'answer_key_viewers')) {
            return;
        }

        Schema::table('question_papers', function (Blueprint $table) {
            // "Who can see your answer Key" on Add Question Paper (Figma, 2026-12-17): the groups the
            // faculty ticked (App\Support\COE\AnswerKeyAccess::VIEWERS keys), JSON list. NULL = an
            // objective paper saved before the choice (today's rule) or a paper with no key.
            $table->text('answer_key_viewers')->nullable()->after('answer_key');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('question_papers', 'answer_key_viewers')) {
            return;
        }

        Schema::table('question_papers', function (Blueprint $table) {
            $table->dropColumn('answer_key_viewers');
        });
    }
};
