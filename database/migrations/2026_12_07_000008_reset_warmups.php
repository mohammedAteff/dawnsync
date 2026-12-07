<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $t) {
            $t->boolean('auto_warmup')->default(false);
            $t->string('sync_issue')->nullable();
        });
        Schema::table('usage_snapshots', function (Blueprint $t) {
            $t->string('credits',64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('usage_snapshots', fn(Blueprint $t) => $t->dropColumn('credits'));
        Schema::table('accounts', fn(Blueprint $t) => $t->dropColumn(['auto_warmup','sync_issue']));
    }
};
