<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

// В учебном API восстановление по email не подтверждает владение почтой.
// Поэтому за пределами локальной сети вход на стенд ограничен отдельно.
class DemoAccess
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->is('up') && ($request->getUser() !== 'lab' ||
            ! password_verify((string) $request->getPassword(), trim(file_get_contents(base_path('deploy/access.hash')))))) {
            return response('Lab 05', 401, ['WWW-Authenticate' => 'Basic realm="TRPO Lab 05"']);
        }
        return $next($request);
    }
}
