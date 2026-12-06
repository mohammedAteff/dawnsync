<?php
namespace App\Http;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class CurrentSession
{
    public function handle(Request $r, Closure $next)
    {
        if ($r->user()->suspended || $r->user()->epoch !== $r->session()->get('epoch')) {
            Auth::logout();
            $r->session()->invalidate();
            $r->session()->regenerateToken();
            return redirect('/login');
        }
        if (!$r->user()->admin && !$r->isMethodSafe() && $r->is('accounts','accounts/*','scheduler','scheduler/*') &&
            \Illuminate\Support\Facades\DB::table('service_state')->value('maintenance')) {
            abort(503,'Maintenance in progress. Try again after the operator finishes.');
        }
        $response = $next($r);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
