<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\ECM\Entities\EcmMaster;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecm_masters', function (Blueprint $table) {
            $table->id();
            $table->string('ecm_name', 150)->unique();
            $table->unsignedTinyInteger('status')->default(EcmMaster::STATUS_ACTIVE)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecm_masters');
    }
};
