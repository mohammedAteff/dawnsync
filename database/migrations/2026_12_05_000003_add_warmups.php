<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->uuid('codex_profile')->nullable()->unique();
        });
        Schema::table('jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('schedule_id')->nullable()->change();
            $table->foreignId('account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('operation')->default('notification');
            $table->text('brief')->nullable();
            $table->dateTime('wake_at')->nullable();
        });
        DB::statement('UPDATE jobs SET account_id = (SELECT account_id FROM schedules WHERE schedules.id = jobs.schedule_id)');
        Schema::table('approvals', function (Blueprint $table) {
            $table->unsignedBigInteger('account_id')->nullable();
        });
        // The original account of old approvals cannot be inferred after a schedule move.
        Schema::create('plan_receipts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->dateTime('expires_at')->index();
        });
        Schema::table('outbox', function (Blueprint $table) {
            $table->json('keyboard')->nullable();
            $table->char('confirmation_digest',64)->nullable();
        });
        Schema::table('confirmations', fn(Blueprint $t) => $t->dateTime('activated_at')->nullable());
    }

    public function down(): void
    {
        if (DB::table('jobs')->whereNull('schedule_id')->exists()) {
            throw new RuntimeException('Standalone warm-up history requires this schema. Restore a matching backup for rollback.');
        }
        Schema::table('confirmations', fn(Blueprint $t) => $t->dropColumn('activated_at'));
        Schema::table('outbox', fn(Blueprint $t) => $t->dropColumn(['keyboard','confirmation_digest']));
        Schema::dropIfExists('plan_receipts');
        Schema::table('approvals', fn(Blueprint $t) => $t->dropColumn('account_id'));
        Schema::table('jobs', function(Blueprint $t) {
            $t->dropConstrainedForeignId('account_id');
            $t->dropColumn(['operation','brief','wake_at']);
            $t->unsignedBigInteger('schedule_id')->nullable(false)->change();
        });
        Schema::table('accounts', function(Blueprint $t) {
            $t->dropUnique(['codex_profile']);
            $t->dropColumn('codex_profile');
        });
    }
};
