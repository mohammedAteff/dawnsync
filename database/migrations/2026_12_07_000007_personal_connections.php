<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $t) {
            $t->json('telegram_options')->nullable();
            $t->dateTime('usage_due')->nullable()->index();
            $t->string('usage_status')->nullable();
            $t->string('codex_identity')->nullable();
        });
        Schema::table('usage_snapshots', function (Blueprint $t) {
            $t->dateTime('short_reset')->nullable();
            $t->dateTime('weekly_reset')->nullable();
            $t->integer('short_minutes')->nullable();
            $t->integer('weekly_minutes')->nullable();
        });
        Schema::create('codex_signins', function (Blueprint $t) {
            $t->uuid('profile')->primary();
            $t->foreignId('account_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('state');
            $t->text('code')->nullable();
            $t->dateTime('expires_at');
        });
        Schema::create('personal_bots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('bot_id')->unique();
            $t->string('username');
            $t->text('token');
            $t->boolean('enabled')->default(true);
            $t->json('commands')->nullable();
        });
        Schema::create('bot_updates', function (Blueprint $t) {
            $t->foreignId('bot_id')->constrained('personal_bots')->cascadeOnDelete();
            $t->unsignedBigInteger('update_id');
            $t->dateTime('received_at')->index();
            $t->primary(['bot_id','update_id']);
        });
        Schema::table('telegram_bindings', function (Blueprint $t) {
            $t->unsignedBigInteger('bot_scope')->default(0);
            $t->unsignedBigInteger('selected_account')->nullable();
            $t->text('warm_intent')->nullable();
            $t->char('warm_digest',64)->nullable();
            $t->dateTime('warm_expires')->nullable();
            $t->unique(['bot_scope','sender']);
            $t->unique(['bot_scope','chat']);
            $t->dropUnique(['sender']);
            $t->dropUnique(['chat']);
        });
        Schema::table('outbox', function (Blueprint $t) {
            $t->foreignId('account_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('personal_bots')->exists() || DB::table('codex_signins')->exists()) {
            throw new RuntimeException('Restore a matching backup to preserve personal connections.');
        }
        Schema::table('outbox', fn(Blueprint $t) => $t->dropConstrainedForeignId('account_id'));
        Schema::table('telegram_bindings', function (Blueprint $t) {
            $t->unique('sender');
            $t->unique('chat');
            $t->dropUnique(['bot_scope','sender']);
            $t->dropUnique(['bot_scope','chat']);
            $t->dropColumn(['bot_scope','selected_account','warm_intent','warm_digest','warm_expires']);
        });
        Schema::dropIfExists('bot_updates');
        Schema::dropIfExists('personal_bots');
        Schema::dropIfExists('codex_signins');
        Schema::table('usage_snapshots', fn(Blueprint $t) => $t->dropColumn(['short_reset','weekly_reset','short_minutes','weekly_minutes']));
        Schema::table('accounts', function (Blueprint $t) {
            $t->dropIndex(['usage_due']);
            $t->dropColumn(['telegram_options','usage_due','usage_status','codex_identity']);
        });
    }
};
