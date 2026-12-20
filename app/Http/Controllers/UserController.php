<?php

namespace App\Http\Controllers;

use App\Http\Api;
use App\Models\Account;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

class UserController
{
    private function card(object $user): array
    {
        return $user->identity() + [
            'displayName' => $user->display_name,
            'emailConfirmed' => (bool) $user->email_confirmed,
            'isBlocked' => (bool) $user->is_blocked,
        ];
    }

    // У пользователей и операторов единый список с тремя необязательными фильтрами.
    public function index(Request $request)
    {
        $users = Account::query()->orderBy('id');
        if ($request->has('role')) {
            $users->where('role', $request->query('role'));
        }
        if ($request->has('isBlocked')) {
            $users->where('is_blocked', $request->query('isBlocked') === 'true');
        }
        if ($request->has('ids')) {
            $users->whereIn('id', explode(',', $request->query('ids')));
        }

        return Api::ok($users->get()->map(fn ($user) => $this->card($user)));
    }

    public function show(string $userId)
    {
        $user = Account::query()->find($userId) ?? Api::missing();
        Api::checkOwner($user->id);

        return Api::ok($this->card($user));
    }

    public function store(Request $request)
    {
        $operator = Account::createAccount($request->attributes->get('fields'), 'OPERATOR')
            ?? Api::fail(409, 'EMAIL_ALREADY_EXISTS', 'Этот email уже занят');

        return Api::ok($this->card($operator), 201);
    }

    public function update(Request $request, string $userId)
    {
        $user = Account::query()->find($userId) ?? Api::missing();
        $data = $request->attributes->get('fields');

        // Набор разрешённых полей зависит от обеих ролей. Роль нельзя изменить.
        $allowed = match ($user->role) {
            'USER' => ['displayName' => 'display_name'],
            'OPERATOR' => $request->user()->role === 'ADMIN' ? [
                'email' => 'email', 'password' => 'password_hash', 'fullName' => 'full_name',
                'displayName' => 'display_name', 'isBlocked' => 'is_blocked',
            ] : [],
            default => [],
        };
        if (array_diff_key($data, $allowed)) {
            Api::forbidden();
        }
        $changes = [];
        foreach ($data as $field => $value) {
            $changes[$allowed[$field]] = $field === 'password' ? Account::passwordHash($value) : $value;
        }
        if (($data['isBlocked'] ?? false) || isset($data['password'])) {
            $changes['is_logged_in'] = false;
        }
        try {
            Account::query()->where('id', $userId)->update($changes);
        } catch (UniqueConstraintViolationException) {
            Api::fail(409, 'EMAIL_ALREADY_EXISTS', 'Этот email уже занят');
        }

        return $this->show($userId);
    }
}
