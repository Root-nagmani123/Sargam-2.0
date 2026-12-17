<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('question_papers', 'paper_sets')) {
            return;
        }

        Schema::table('question_papers', function (Blueprint $table) {
            // The paper's sets (A, B, C ...), NULL for a single paper. JSON: mode (shuffled =
            // one master paper, the other sets its questions in another order; independent =
            // every set its own questions, all in the stored document), count, shuffle,
            // keep_linked, and for shuffled the order of each set (App\Support\COE\PaperSets).
            $table->text('paper_sets')->nullable()->after('version');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('question_papers', 'paper_sets')) {
            return;
        }

        Schema::table('question_papers', function (Blueprint $table) {
            $table->dropColumn('paper_sets');
        });
    }
};
