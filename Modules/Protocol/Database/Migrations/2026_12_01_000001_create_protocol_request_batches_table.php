<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_request_batches');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_request_batches', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id')->nullable();
            $table->unsignedBigInteger('employee_id')->index();
            $table->string('employee_department')->nullable();
            $table->string('course_team_to_notify')->nullable();
            $table->string('purpose')->nullable();
            $table->text('other_purpose')->nullable();
            $table->boolean('escort_required')->default(false);
            $table->boolean('is_faculty')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_request_batches');
    }
};
