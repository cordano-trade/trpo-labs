<?php

namespace App\Http\Middleware;

use App\Http\Api;
use App\Http\LinkInput;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CheckAccess
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        // Переход по коду не требует входа и не раскрывает статистику.
        if ($roles === ['PUBLIC']) {
            LinkInput::check($request);

            return $next($request);
        }

        // UUID и флаг входа — учебная модель из ТЗ, не токен безопасности.
        $id = $request->header('X-User-Id');
        $actor = Str::isUuid($id ?? '') ? DB::table('accounts')->find($id) : null;

        if ($roles === ['GUEST']) {
            if ($actor?->is_logged_in) {
                Api::fail(403, 'ALREADY_AUTHENTICATED', 'Сначала выйдите из учётной записи');
            }
        } else {
            if (! $actor?->is_logged_in) {
                Api::fail(401, 'UNAUTHORIZED', 'Требуется вход');
            }
            if ($actor->is_blocked) {
                Api::fail(403, 'ACCOUNT_BLOCKED', 'Учётная запись заблокирована');
            }
        }

        // По ТЗ сначала проверяем формат, затем право на метод.
        LinkInput::check($request);
        if ($roles && $roles !== ['GUEST'] && ! in_array($actor->role, $roles, true)) {
            Api::forbidden();
        }

        // Контроллер получает проверенную запись через $request->user().
        $request->setUserResolver(fn () => $actor);

        return $next($request);
    }
}
