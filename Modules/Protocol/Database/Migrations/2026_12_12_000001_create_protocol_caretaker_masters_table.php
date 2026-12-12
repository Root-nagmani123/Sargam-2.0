<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('protocol_caretaker_masters', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('mobile', 30);
            $table->unsignedBigInteger('guest_house_id')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('protocol_guest_houses', function (Blueprint $table) {
            $table->unsignedBigInteger('caretaker_id')->nullable()->index();
            $table->foreign('caretaker_id', 'protocol_guest_houses_caretaker_fk')
                ->references('id')
                ->on('protocol_caretaker_masters')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('protocol_guest_houses', function (Blueprint $table) {
            $table->dropForeign('protocol_guest_houses_caretaker_fk');
            $table->dropColumn('caretaker_id');
        });

        Schema::dropIfExists('protocol_caretaker_masters');
    }
};
