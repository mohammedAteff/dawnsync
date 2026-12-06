<?php
namespace App\Scheduling;
use App\Domains\Notifications\Outbox;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Planner
{
    public static function summary($s): array { return json_decode($s->rule, true, flags: JSON_THROW_ON_ERROR); }

    /** Find identical rules and visible upcoming overlaps. Dispatch also checks every UTC instant. */
    public static function conflicts(int $user, int $account, ?string $enrollment, array $rule, ?int $exclude=null): array
    {
        if (($rule['operation']??'')!=='codex' || !$enrollment) return [];
        $existing=DB::table('schedules')->where(['user_id'=>$user,'account_id'=>$account,'enrollment'=>$enrollment,'status'=>'active'])
            ->when($exclude,fn($q)=>$q->where('id','<>',$exclude))->orderBy('id')->get();
        $matches=[];
        foreach ($existing as $plan) {
            $other=self::summary($plan);
            $identical=self::canonical($rule)===self::canonical($other);
            $cursor=now()->toDateTimeImmutable();
            // A one-night rule can be months away. Test its exact instant against the recurring rule.
            [$probe,$against]=$other['recurrence']==='once'?[$other,$rule]:[$rule,$other];
            for ($i=0;$i<8;$i++) {
                $occ=Calendar::next($probe,$cursor);
                if (!$occ) break;
                $cursor=$occ['at'];
                if ($identical || (Calendar::next($against,$cursor->modify('-1 second'))['at']??null)==$cursor) {
                    $matches[]=['id'=>$plan->id,'identical'=>$identical,'at'=>$cursor->format('Y-m-d H:i:s')];
                    break;
                }
            }
        }
        return $matches;
    }

    private static function canonical(array $rule): array
    {
        if ($rule['recurrence']!=='once') unset($rule['date']);
        if (!in_array($rule['recurrence'],['selected','split'],true)) unset($rule['days']);
        if (isset($rule['days'])) sort($rule['days']);
        if ($rule['recurrence']!=='split') unset($rule['weekend_time'],$rule['weekend_wake']);
        foreach (['remaining_minutes','window_minutes'] as $field) {
            if (isset($rule[$field])) $rule[$field]=(int)$rule[$field];
        }
        ksort($rule);
        return $rule;
    }

    public static function save(User $u, int $account, array $rule, ?int $id, int $version): int
    {
        return DB::transaction(function () use ($u,$account,$rule,$id,$version) {
            $owner = User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            abort_if($owner->suspended,403);
            $record=DB::table('accounts')->where(['id'=>$account,'user_id'=>$u->id])->lockForUpdate()->firstOrFail();
            $at = Calendar::next($rule, now()->toDateTimeImmutable());
            if (!$at) throw ValidationException::withMessages(['time'=>'No future occurrence for this rule. Check the local dates and daylight-saving time.']);
            $values = ['enrollment'=>($rule['operation']??'')==='codex'?$record->codex_profile:null,'account_id'=>$account,'rule'=>json_encode($rule),'version'=>$version+1,'approved_version'=>null,
                'approved_at'=>null,'status'=>'pending approval','next_at'=>$at['at']->format('Y-m-d H:i:s'),'updated_at'=>now()];
            if ($id) {
                $row = self::owned($u,$id);
                abort_if(in_array($row->status,['finished','cancelled'],true),409,'Create a new schedule.');
                abort_if(isset(self::summary($row)['window_minutes']) && !isset($rule['window_minutes']),409,'Use the estimated-window editor.');
                abort_if($row->version !== $version,409,'This schedule changed. Reopen the preview.');
                DB::table('schedules')->where('id',$id)->update($values);
                return $id;
            }
            abort_unless($version===0,409,'New schedules start at version one.');
            $limit = $owner->schedule_limit ?? DB::table('service_state')->value('schedule_limit');
            abort_if(DB::table('schedules')->where('user_id',$u->id)->whereNotIn('status',['finished','cancelled'])->count() >= $limit,422,'Schedule limit reached.');
            return DB::table('schedules')->insertGetId($values+['user_id'=>$u->id,'created_at'=>now()]);
        }, 3);
    }
    public static function owned(User $user, int $id): object
    {
        return DB::table('schedules')->where(['id'=>$id,'user_id'=>$user->id])->lockForUpdate()->firstOrFail();
    }
    public static function change(User $u, int $id, int $version, string $action, ?string $preview = null): ?string
    {
        return DB::transaction(function () use ($u,$id,$version,$action,$preview) {
            $owner=User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            abort_if($owner->suspended,403);
            $notice=null;
            $s = self::owned($u,$id);
            abort_if($s->version !== $version,409,'Schedule changed. Review the new version.');
            $values = match($action) {
                'approve' => ['status'=>'active','approved_at'=>now(),'approved_version'=>$version],
                'pause' => ['status'=>'paused'],
                'resume' => ['status'=>'active'],
                'cancel' => ['status'=>'cancelled','next_at'=>null,'approved_version'=>null],
                default => abort(422)
            };
            if ($action === 'pause') abort_unless($s->status==='active',409);
            if ($action === 'resume') abort_unless($s->status==='paused' && $s->approved_version===$version,409);
            if (in_array($action,['approve','resume'],true)) {
                $account=DB::table('accounts')->where(['id'=>$s->account_id,'user_id'=>$u->id])->lockForUpdate()->firstOrFail();
                abort_if($account->paused,409,'Account paused.');
                abort_if((self::summary($s)['operation']??'')==='codex' && (!$s->enrollment || $s->enrollment!==$account->codex_profile),409,'Subscription changed. Review Accounts, then edit and preview again.');
                $next = Calendar::next(self::summary($s),now()->toDateTimeImmutable());
                abort_unless($next,409,'The occurrence has passed.');
                $values['next_at'] = $next['at']->format('Y-m-d H:i:s');
                if ($action==='approve') {
                    abort_unless($s->status==='pending approval' && $preview===$values['next_at'] && $preview===$s->next_at,409,'Preview expired. Edit and preview again.');
                    foreach (self::conflicts($u->id,$s->account_id,$s->enrollment,self::summary($s),$id) as $match) {
                        $when=\App\Support\Clock::show($match['at'],self::summary($s)['timezone']);
                        $notice="$account->nickname · $when · Shares this occurrence with schedule #".$match['id'].'.';
                        if ($match['identical']) {
                            DB::table('schedules')->where('id',$id)->update(['status'=>'cancelled','next_at'=>null,'updated_at'=>now()]);
                            return "$account->nickname · $when · Using existing identical schedule #".$match['id'].'.';
                        }
                    }
                    DB::table('approvals')->insert(['schedule_id'=>$id,'enrollment'=>$s->enrollment,'account_id'=>$s->account_id,'version'=>$version,'rule'=>$s->rule,'approved_at'=>now()]);
                }
            }
            DB::table('schedules')->where('id',$id)->update($values+['updated_at'=>now(),'change_number'=>$s->change_number+1]);
            $nickname = DB::table('accounts')->where('id',$s->account_id)->value('nickname');
            Outbox::event($u,'schedule',"$nickname · Schedule ".$values['status'].'.','schedule-'.\Illuminate\Support\Str::uuid(),self::owned($u,$id));
            return $notice;
        },3);
    }
}
