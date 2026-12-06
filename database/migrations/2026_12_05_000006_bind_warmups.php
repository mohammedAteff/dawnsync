<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        foreach (['schedules','approvals','jobs'] as $table) {
            Schema::table($table,fn(Blueprint $t)=>$t->uuid('enrollment')->nullable());
        }
        Schema::table('jobs', function (Blueprint $t) {
            $t->dateTime('cli_started_at')->nullable();
            $t->dateTime('dispatch_target')->nullable();
            $t->unique(['enrollment','dispatch_target']);
        });
        Schema::table('service_state',fn(Blueprint $t)=>$t->uuid('tick_token')->nullable());
        Schema::table('service_state',fn(Blueprint $t)=>$t->dateTime('tick_started_at')->nullable());
        Schema::table('schedules',fn(Blueprint $t)=>$t->unsignedBigInteger('change_number')->default(0));
        Schema::table('outbox',fn(Blueprint $t)=>$t->unsignedBigInteger('change_number')->nullable());
        DB::transaction(function () {
            DB::table('schedules')->where('rule->operation','codex')->whereNotIn('status',['finished','cancelled'])
                ->update(['approved_version'=>null,'approved_at'=>null,'status'=>'pending approval','version'=>DB::raw('version + 1')]);
            DB::table('jobs')->where(['operation'=>'codex','status'=>'queued'])->update([
                'status'=>'blocked','finished_at'=>now(),'result'=>'Enrollment requires fresh review in Accounts.']);
            DB::table('outbox')->where(['category'=>'schedule','status'=>'queued'])->update(['status'=>'cancelled','finished_at'=>now()]);
            DB::table('service_state')->update(['tick_started_at'=>DB::raw('heartbeat'),'heartbeat'=>null]);
        });
    }

    public function down(): void
    {
        Schema::table('jobs',fn(Blueprint $t)=>$t->dropUnique(['enrollment','dispatch_target']));
        Schema::table('jobs',fn(Blueprint $t)=>$t->dropColumn(['dispatch_target','cli_started_at']));
        foreach (['jobs','approvals','schedules'] as $table) {
            Schema::table($table,fn(Blueprint $t)=>$t->dropColumn('enrollment'));
        }
        foreach (['schedules','outbox'] as $table) {
            Schema::table($table,fn(Blueprint $t)=>$t->dropColumn('change_number'));
        }
        Schema::table('service_state',fn(Blueprint $t)=>$t->dropColumn(['tick_started_at','tick_token']));
    }
};
