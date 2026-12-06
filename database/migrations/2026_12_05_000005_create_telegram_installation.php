<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('telegram_installation', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('bot_id')->nullable();
            $table->string('username')->nullable();
            $table->text('token')->nullable();
            $table->string('transport')->nullable();
            $table->unsignedBigInteger('next_update')->default(0);
            $table->timestamp('last_poll')->nullable();
        });
        DB::table('telegram_installation')->insert(['id'=>1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_installation');
    }
};
