<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('username',64)->unique(); $t->string('display_name')->nullable();
            $t->string('email')->nullable(); $t->string('password'); $t->string('timezone')->default('UTC');
            $t->json('preferences')->nullable(); $t->boolean('suspended')->default(false);
            $t->boolean('admin')->default(false); $t->text('totp_secret')->nullable(); $t->bigInteger('last_totp')->default(0);
            $t->unsignedInteger('epoch')->default(1); $t->unsignedInteger('schedule_limit')->nullable(); $t->timestamps();
        });
        Schema::create('recovery_codes', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('purpose'); $t->char('digest',64)->unique();
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('nickname',80); $t->string('plan',80)->nullable(); $t->boolean('paused')->default(false);
            $t->unique(['id','user_id']); $t->timestamps();
        });
        Schema::create('usage_snapshots', function (Blueprint $t) {
            $t->id(); $t->foreignId('account_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('short_remaining')->nullable(); $t->unsignedTinyInteger('weekly_remaining')->nullable();
            $t->dateTime('observed_at'); $t->string('source')->default('manual'); $t->index(['account_id','observed_at']);
        });
        Schema::create('schedules', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('account_id');
            $t->foreign(['account_id','user_id'])->references(['id','user_id'])->on('accounts')->cascadeOnDelete();
            $t->json('rule'); $t->unsignedInteger('version')->default(1); $t->unsignedInteger('approved_version')->nullable();
            $t->dateTime('approved_at')->nullable(); $t->string('status')->default('pending approval');
            $t->dateTime('next_at')->nullable(); $t->timestamps(); $t->index(['status','next_at']); $t->index('user_id');
        });
        Schema::create('approvals', function (Blueprint $t) {
            $t->id(); $t->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version'); $t->json('rule'); $t->dateTime('approved_at'); $t->unique(['schedule_id','version']);
        });
        Schema::create('jobs', function (Blueprint $t) {
            $t->id(); $t->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version'); $t->string('occurrence',120)->unique(); $t->dateTime('scheduled_at');
            $t->dateTime('started_at')->nullable(); $t->dateTime('finished_at')->nullable();
            $t->unsignedInteger('attempts')->default(0); $t->string('status'); $t->string('result');
            $t->index(['schedule_id','scheduled_at']); $t->index(['status','scheduled_at']);
        });
        Schema::create('telegram_bindings', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->char('code_hash',64)->nullable()->unique(); $t->dateTime('expires_at')->nullable();
            $t->bigInteger('sender')->nullable()->unique(); $t->bigInteger('chat')->nullable()->unique();
            $t->dateTime('confirmed_at')->nullable();
        });
        Schema::create('telegram_updates', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary(); $t->dateTime('received_at')->index();
        });
        Schema::create('confirmations', function (Blueprint $t) {
            $t->char('digest',64)->primary(); $t->foreignId('binding_id')->constrained('telegram_bindings')->cascadeOnDelete();
            $t->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $t->string('action'); $t->unsignedInteger('version'); $t->dateTime('expires_at');
        });
        Schema::create('outbox', function (Blueprint $t) {
            $t->id(); $t->foreignId('binding_id')->constrained('telegram_bindings')->cascadeOnDelete();
            $t->foreignId('schedule_id')->nullable()->constrained()->cascadeOnDelete(); $t->unsignedInteger('version')->nullable();
            $t->string('event_key',160)->unique(); $t->string('category'); $t->text('message');
            $t->string('status')->default('queued'); $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('available_at'); $t->dateTime('finished_at')->nullable(); $t->index(['status','available_at']);
        });
        Schema::create('service_state', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary(); $t->dateTime('heartbeat')->nullable(); $t->dateTime('recovered_at')->nullable();
            $t->boolean('claims_paused')->default(false); $t->boolean('maintenance')->default(false);
            $t->boolean('registration')->default(true); $t->unsignedInteger('schedule_limit')->default(20);
            $t->unsignedInteger('retention_days')->default(30);
        });
        DB::table('service_state')->insert(['id'=>1]);
        Schema::create('audit', function (Blueprint $t) {
            $t->id(); $t->foreignId('actor')->nullable()->constrained('users')->nullOnDelete();
            $t->string('event'); $t->unsignedBigInteger('subject')->nullable(); $t->dateTime('at')->index();
        });
    }
    public function down(): void
    {
        foreach (['audit','service_state','outbox','confirmations','telegram_updates','telegram_bindings','jobs','approvals','schedules','usage_snapshots','accounts','recovery_codes','users'] as $table) Schema::dropIfExists($table);
    }
};
