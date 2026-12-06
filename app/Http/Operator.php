<?php
namespace App\Http;
use Closure;
use Illuminate\Http\Request;
class Operator
{
    public function handle(Request $r, Closure $next)
    {
        abort_unless($r->user()->admin, 403);
        if ($r->session()->get('mfa_until', 0) < time()) return redirect('/operator/verify');
        return $next($r);
    }
}
