<?php

namespace App\Http\Controllers;

use App\Http\Api;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuthController
{
    public function register(Request $request)
    {
        $user = Account::createAccount($request->attributes->get('fields'), 'USER')
            ?? Api::fail(409, 'EMAIL_ALREADY_EXISTS', 'Этот email уже занят');

        return Api::ok(['accountId' => $user->id, 'email' => $user->email], 201);
    }

    // На время смены состояния блокируем строку, чтобы два запроса не мешали друг другу.
    private function find(string $email, bool $login = false): object
    {
        $user = Account::query()->where('email', $email)->lockForUpdate()->first();
        if (! $user && $login) {
            Api::fail(401, 'INVALID_CREDENTIALS', 'Неверный email или пароль');
        }

        return $user ?? Api::fail(404, 'ACCOUNT_NOT_FOUND', 'Учётная запись не найдена');
    }

    public function confirm(Request $request)
    {
        return DB::transaction(function () use ($request) {
            $user = $this->find($request->attributes->get('fields')['email']);
            if ($user->email_confirmed) {
                Api::fail(409, 'EMAIL_ALREADY_CONFIRMED', 'Адрес уже подтверждён');
            }
            Account::query()->where('id', $user->id)->update(['email_confirmed' => true]);

            return Api::ok(['emailConfirmed' => true]);
        });
    }

    public function login(Request $request)
    {
        $data = $request->attributes->get('fields');

        return DB::transaction(function () use ($data) {
            $user = $this->find($data['email'], true);
            if (! Account::matches($data['password'], $user->password_hash)) {
                Api::fail(401, 'INVALID_CREDENTIALS', 'Неверный email или пароль');
            }
            if ($user->is_blocked) {
                Api::fail(403, 'ACCOUNT_BLOCKED', 'Учётная запись заблокирована');
            }
            if (! $user->email_confirmed) {
                Api::fail(403, 'EMAIL_NOT_CONFIRMED', 'Сначала подтвердите email');
            }
            Account::query()->where('id', $user->id)->update(['is_logged_in' => true]);

            return Api::ok($user->identity());
        });
    }

    // По учебному ТЗ сброс выполняется без письма и завершает вход.
    public function resetPassword(Request $request)
    {
        $data = $request->attributes->get('fields');

        return DB::transaction(function () use ($data) {
            $user = $this->find($data['email']);
            if (! $user->email_confirmed) {
                Api::fail(403, 'EMAIL_NOT_CONFIRMED', 'Сначала подтвердите email');
            }
            Account::query()->where('id', $user->id)->update([
                'password_hash' => Account::passwordHash($data['newPassword']), 'is_logged_in' => false,
            ]);

            return Api::ok(['passwordChanged' => true]);
        });
    }

    public function logout(Request $request)
    {
        Account::query()->where('id', $request->user()->id)->update(['is_logged_in' => false]);

        return Api::ok(['loggedOut' => true]);
    }

    public function profile(Request $request)
    {
        $user = $request->user();

        return Api::ok($user->identity() + [
            'displayName' => $user->display_name, 'emailConfirmed' => (bool) $user->email_confirmed,
        ]);
    }
}
