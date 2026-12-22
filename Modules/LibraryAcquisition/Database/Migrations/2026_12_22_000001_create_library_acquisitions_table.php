<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_acquisitions', function (Blueprint $table) {
            $table->id();
            $table->string('book_name');
            $table->string('author');
            $table->unsignedSmallInteger('publish_year')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedInteger('user_id')->index();
            $table->string('status', 32)->default('in_progress');
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_acquisitions');
    }
};
