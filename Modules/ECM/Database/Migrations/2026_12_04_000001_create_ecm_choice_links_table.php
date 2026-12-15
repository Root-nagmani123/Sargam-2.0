<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\ECM\Entities\EcmChoiceLink;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecm_choice_links', function (Blueprint $table) {
            $table->id();
            // The URL segment: /ecm/choose-ecm/{slug}
            $table->string('slug', 150)->unique();
            // course_group_type_master.pk the slug resolves to (legacy table, no FK).
            $table->unsignedBigInteger('group_type_pk')->index();
            $table->unsignedTinyInteger('status')->default(EcmChoiceLink::STATUS_ACTIVE)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecm_choice_links');
    }
};
