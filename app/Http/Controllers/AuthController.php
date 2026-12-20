<?php

namespace App\Http\Controllers;

use App\Http\Api;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuthController
{
    // Учебные записи используют обычный bcrypt. Для длинных паролей
    // сначала кодируем SHA-384 в 64 байта, иначе bcrypt обрежет хвост.
    public static function passwordHash(string $password): string
    {
        if (strlen($password) > 72) {
            $digest = base64_encode(hash('sha384', $password, true));

            return 'long:'.password_hash($digest, PASSWORD_BCRYPT, ['cost' => 10]);
        }

        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
    }

    private function matches(string $password, string $hash): bool
    {
        if (str_starts_with($hash, 'long:')) {
            return password_verify(base64_encode(hash('sha384', $password, true)), substr($hash, 5));
        }

        return strlen($password) <= 72 && ! str_contains($password, "\0") && password_verify($password, $hash);
    }

    // При регистрации роль выбирает сервер. Администратор создаёт только оператора.
    public static function createAccount(array $fields, string $role): object
    {
        $id = (string) Str::uuid();
        try {
            DB::table('accounts')->insert([
                'id' => $id, 'email' => $fields['email'],
                'password_hash' => self::passwordHash($fields['password']),
                'full_name' => $fields['fullName'], 'display_name' => $fields['fullName'],
                'role' => $role, 'email_confirmed' => $role === 'OPERATOR',
            ]);
        } catch (UniqueConstraintViolationException) {
            Api::fail(409, 'EMAIL_ALREADY_EXISTS', 'Этот email уже занят');
        }

        return DB::table('accounts')->find($id);
    }

    public function register(Request $request)
    {
        $user = self::createAccount($request->attributes->get('fields'), 'USER');

        return Api::ok(['accountId' => $user->id, 'email' => $user->email], 201);
    }

    // На время смены состояния блокируем строку, чтобы два запроса не мешали друг другу.
    private function find(string $email, bool $login = false): object
    {
        $user = DB::table('accounts')->where('email', $email)->lockForUpdate()->first();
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
            DB::table('accounts')->where('id', $user->id)->update(['email_confirmed' => true]);

            return Api::ok(['emailConfirmed' => true]);
        });
    }

    public function login(Request $request)
    {
        $data = $request->attributes->get('fields');

        return DB::transaction(function () use ($data) {
            $user = $this->find($data['email'], true);
            if (! $this->matches($data['password'], $user->password_hash)) {
                Api::fail(401, 'INVALID_CREDENTIALS', 'Неверный email или пароль');
            }
            if ($user->is_blocked) {
                Api::fail(403, 'ACCOUNT_BLOCKED', 'Учётная запись заблокирована');
            }
            if (! $user->email_confirmed) {
                Api::fail(403, 'EMAIL_NOT_CONFIRMED', 'Сначала подтвердите email');
            }
            DB::table('accounts')->where('id', $user->id)->update(['is_logged_in' => true]);

            return Api::ok(self::identity($user));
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
            DB::table('accounts')->where('id', $user->id)->update([
                'password_hash' => self::passwordHash($data['newPassword']), 'is_logged_in' => false,
            ]);

            return Api::ok(['passwordChanged' => true]);
        });
    }

    public function logout(Request $request)
    {
        DB::table('accounts')->where('id', $request->user()->id)->update(['is_logged_in' => false]);

        return Api::ok(['loggedOut' => true]);
    }

    // Возвращаем только поля контракта. Хэш и служебные флаги не передаём.
    public static function identity(object $user): array
    {
        return ['id' => $user->id, 'email' => $user->email, 'fullName' => $user->full_name, 'role' => $user->role];
    }

    public function profile(Request $request)
    {
        $user = $request->user();

        return Api::ok(self::identity($user) + [
            'displayName' => $user->display_name, 'emailConfirmed' => (bool) $user->email_confirmed,
        ]);
    }
}
