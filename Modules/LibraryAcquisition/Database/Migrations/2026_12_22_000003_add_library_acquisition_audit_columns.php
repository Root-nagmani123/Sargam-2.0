<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('library_acquisitions', function (Blueprint $table) {
            if (! Schema::hasColumn('library_acquisitions', 'status_remark')) {
                $table->text('status_remark')->nullable();
            }
            if (! Schema::hasColumn('library_acquisitions', 'created_by_user_id')) {
                $table->unsignedInteger('created_by_user_id')->nullable();
            }
            if (! Schema::hasColumn('library_acquisitions', 'updated_by_user_id')) {
                $table->unsignedInteger('updated_by_user_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('library_acquisitions', function (Blueprint $table) {
            $columns = [];
            foreach (['status_remark', 'created_by_user_id', 'updated_by_user_id'] as $column) {
                if (Schema::hasColumn('library_acquisitions', $column)) {
                    $columns[] = $column;
                }
            }

            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
};
