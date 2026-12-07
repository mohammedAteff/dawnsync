<?php
use App\Http\{Admin,Identity,Workspace};
use App\Domains\Notifications\Bot;
use Illuminate\Support\Facades\Route;
Route::post('/telegram/webhook',Bot::class);
Route::post('/telegram/webhook/{botId}',Bot::class)->whereNumber('botId');
Route::middleware('guest')->group(function () {
    foreach (['login','register','recover'] as $page) {
        Route::view('/'.$page,'identity',['page'=>$page])->name($page);
        Route::post('/'.$page,[Identity::class,$page])->middleware('throttle:6,1');
    }
});
Route::middleware(['auth','current'])->group(function () {
    Route::get('/',[Workspace::class,'page'])->name('dashboard');
    Route::get('/{page}',[Workspace::class,'page'])->whereIn('page',['accounts','scheduler','activity','settings','help']);
    Route::get('/telegram',[App\Http\PersonalTelegram::class,'page']);
    Route::post('/telegram/connect',[App\Http\PersonalTelegram::class,'connect'])->middleware('throttle:5,1');
    Route::post('/telegram/{action}',[App\Http\PersonalTelegram::class,'manage'])
        ->whereIn('action',['test','commands','menu','switch','remove'])->middleware('throttle:12,1');
    Route::post('/logout',[Identity::class,'logout']);
    Route::post('/accounts',[Workspace::class,'account']);
    Route::post('/accounts/bulk/{action}',[App\Http\AccountCards::class,'bulk'])
        ->whereIn('action',['refresh','warm'])->middleware('throttle:4,1');
    Route::get('/accounts/{id}/subscription',[App\Http\Subscription::class,'progress'])->whereNumber('id');
    Route::post('/accounts/{id}/subscription/{action}',[App\Http\Subscription::class,'change'])
        ->whereNumber('id')->whereIn('action',['connect','cancel','refresh','automatic'])->middleware('throttle:10,1');
    Route::post('/accounts/{id}/warm-up',[Workspace::class,'warm'])->whereNumber('id')->middleware('throttle:6,1');
    Route::post('/accounts/{id}/{action}',[Workspace::class,'updateAccount'])->whereNumber('id');
    Route::post('/scheduler',[Workspace::class,'draft']);
    Route::post('/scheduler/window/preview',[App\Http\WindowPlan::class,'preview']);
    Route::post('/scheduler/window/approve',[App\Http\WindowPlan::class,'approve']);
    Route::post('/scheduler/{id}/{action}',[Workspace::class,'schedule'])->whereNumber('id')->middleware('throttle:40,1');
    Route::post('/settings',[Identity::class,'settings']);
    Route::post('/settings/theme',[Identity::class,'theme']);
    Route::post('/settings/security/{action}',[Identity::class,'sensitive'])->middleware('throttle:6,1');
    Route::post('/settings/telegram/connect',[App\Http\TelegramSetup::class,'connect'])->middleware('throttle:6,1');
    Route::get('/settings/telegram/link-status',[App\Http\TelegramSetup::class,'linkStatus'])->middleware('throttle:45,1');
    Route::get('/settings/telegram/link',[App\Http\TelegramSetup::class,'linkPage']);
    Route::post('/settings/telegram/{action}',[Workspace::class,'link'])->whereIn('action',['start','confirm','unlink'])->middleware('throttle:10,1');
    Route::get('/operator/verify',function () { abort_unless(auth()->user()->admin,403); return view('identity',['page'=>'verify']); });
    Route::post('/operator/verify',[Identity::class,'verify'])->middleware('throttle:5,1');
    Route::get('/admin',[Admin::class,'index'])->middleware('operator');
    Route::post('/admin',[Admin::class,'update'])->middleware('operator');
});
