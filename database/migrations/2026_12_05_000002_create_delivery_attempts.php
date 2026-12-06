<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outbox_id')->constrained('outbox')->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->string('outcome')->default('sending');
            $table->unique(['outbox_id','number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_attempts');
    }
};
