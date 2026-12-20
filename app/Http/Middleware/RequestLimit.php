<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class RequestLimit
{
    // Собственный счётчик на IP. Окно начинается с первого запроса.
    public function handle(Request $request, Closure $next)
    {
        $key = 'links:'.$request->ip();
        $limit = (int) config('links.requests_per_minute');

        // Блокировка кэша не позволяет двум запросам одновременно занять одно место.
        $wait = Cache::lock($key.':lock', 5)->block(3, function () use ($key, $limit) {
            $now = time();
            $window = Cache::get($key);
            if (! $window || $window['end'] <= $now) {
                $window = ['count' => 0, 'end' => $now + 60];
            }
            $seconds = $window['end'] - $now;
            if ($window['count'] >= $limit) {
                return $seconds;
            }
            $window['count']++;
            Cache::put($key, $window, $seconds);

            return 0;
        });

        if ($wait > 0) {
            return response()->json(['error' => [
                'code' => 'TOO_MANY_REQUESTS',
                'message' => 'Слишком много запросов. Повторите позже.',
            ]], 429)->header('Retry-After', $wait);
        }

        return $next($request);
    }
}
