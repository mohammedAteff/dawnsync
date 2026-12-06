<?php

namespace App\Http;

use App\Models\User;
use App\Scheduling\Calendar;
use App\Scheduling\Planner;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class WindowPlan
{
    public function preview(Request $request)
    {
        $data=$request->validate([
            'accounts'=>'required|array|min:1|max:50','accounts.*'=>'required|integer|distinct',
            'wake'=>'required|date_format:H:i','timezone'=>'required|timezone:all',
            'window_minutes'=>'required|integer|between:1,1440',
            'remaining_minutes'=>'required|integer|min:0|lte:window_minutes',
            'recurrence'=>'required|in:daily,once','date'=>'nullable|required_if:recurrence,once|date_format:Y-m-d',
            'operation'=>'required|in:codex,notification','schedule_id'=>'nullable|integer','version'=>'required|integer|min:0',
        ]);
        $ids=array_map('intval',$data['accounts']);
        $user=$request->user();
        $edit=$data['schedule_id']??null;
        if ($edit) {
            abort_unless(count($ids)===1,422);
            abort_unless(DB::table('schedules')->where(['id'=>$edit,'user_id'=>$user->id,'version'=>$data['version']])->exists(),409);
        }
        $accounts=$this->accounts($user,$ids,$data['operation']);
        $rule=\Illuminate\Support\Arr::only($data,['wake','timezone','window_minutes','remaining_minutes','recurrence','date','operation']);
        $occurrence=Calendar::next($rule,now()->toDateTimeImmutable());
        if (!$occurrence) throw ValidationException::withMessages(['date'=>'Choose a wake-up date with a future warm-up time.']);
        $plan=['user'=>$user->id,'accounts'=>$ids,'enrollments'=>$accounts->pluck('codex_profile','id')->all(),'rule'=>$rule,'edit'=>$edit,'version'=>(int)$data['version'],
            'at'=>$occurrence['at']->format('Y-m-d H:i:s'),'expires'=>now()->addMinutes(15)->timestamp,'id'=>(string)Str::uuid()];
        $ticket=Crypt::encrypt($plan);
        $conflicts=[];
        foreach ($accounts as $account) {
            $conflicts[$account->id]=Planner::conflicts($user->id,$account->id,$account->codex_profile,$rule,$edit);
        }
        return response()->view('window-preview',compact('accounts','rule','occurrence','ticket','conflicts'));
    }

    public function approve(Request $request)
    {
        $request->validate(['ticket'=>'required|string|max:16000']);
        try { $plan=Crypt::decrypt($request->string('ticket')->toString()); }
        catch (DecryptException) { abort(422,'Invalid preview.'); }
        $user=$request->user();
        abort_unless($plan['user']===$user->id,403);
        $editor='/scheduler'.($plan['edit']?'?edit='.$plan['edit']:'').'#window-plan';
        $input=$plan['rule']+['accounts'=>$plan['accounts']];
        if ($request->boolean('edit')) return redirect($editor)->withInput($input);
        abort_if($plan['expires']<=now()->timestamp,409,'Preview expired. Preview again.');
        $notes=[];
        try { DB::transaction(function () use ($plan,$user,&$notes) {
            $notes=[];
            $owner=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($owner->suspended,403);
            if (DB::table('plan_receipts')->where(['id'=>$plan['id'],'user_id'=>$owner->id])->exists()) return;
            $next=Calendar::next($plan['rule'],now()->toDateTimeImmutable());
            abort_unless($next && $next['at']->format('Y-m-d H:i:s')===$plan['at'],409,'Preview expired. Preview again.');
            $accounts=$this->accounts($owner,$plan['accounts'],$plan['rule']['operation'],true);
            if ($plan['rule']['operation']==='codex') {
                foreach ($accounts as $account) {
                    if (($plan['enrollments'][$account->id]??null)!==$account->codex_profile) {
                        throw ValidationException::withMessages(['accounts'=>"$account->nickname changed enrollment. Review it in Accounts and preview again."]);
                    }
                }
            }
            foreach ($accounts as $record) {
                $account=$record->id;
                if (!$plan['edit']) {
                    $matches=Planner::conflicts($owner->id,$account,$record->codex_profile,$plan['rule']);
                    $same=collect($matches)->firstWhere('identical',true);
                    if ($same) {
                        $notes[]="$record->nickname · ".\App\Support\Clock::show($same['at'],$plan['rule']['timezone']).' · Using existing identical schedule #'.$same['id'].'.';
                        continue;
                    }
                }
                $id=Planner::save($owner,$account,$plan['rule'],$plan['edit'],$plan['version']);
                $notes[]=Planner::change($owner,$id,$plan['version']+1,'approve',$plan['at']);
            }
            DB::table('plan_receipts')->insert(['id'=>$plan['id'],'user_id'=>$owner->id,'expires_at'=>now()->addDay()]);
        },3); } catch (ValidationException $e) {
            return redirect($editor)->withErrors($e->validator)->withInput($input);
        }
        return redirect('/scheduler')->with('status',trim('Warm-up plan approved. '.implode(' ',array_filter($notes))));
    }

    private function accounts(User $user,array $ids,string $operation,bool $lock=false)
    {
        $query=DB::table('accounts')->where('user_id',$user->id)->whereIn('id',$ids)->orderBy('id');
        $rows=($lock?$query->lockForUpdate():$query)->get();
        abort_unless($rows->count()===count($ids),404);
        if ($rows->contains('paused',true)) throw ValidationException::withMessages(['accounts'=>'Resume paused accounts before planning a warm-up.']);
        if ($lock && $operation==='codex' && $rows->contains(fn($a)=>!$a->codex_profile)) {
            throw ValidationException::withMessages(['accounts'=>'Connect each selected ChatGPT subscription in Accounts before scheduling a Codex request.']);
        }
        return $rows;
    }
}
