<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class Account extends Model
{
    protected $table = 'accounts';

    // Ключ — UUID. Даты, если они есть, выставляет MySQL.
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $hidden = ['password_hash'];

    public function collections()
    {
        return $this->hasMany(LinkCollection::class, 'owner_id');
    }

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

    public static function matches(string $password, string $hash): bool
    {
        if (str_starts_with($hash, 'long:')) {
            return password_verify(base64_encode(hash('sha384', $password, true)), substr($hash, 5));
        }

        return strlen($password) <= 72 && ! str_contains($password, "\0") && password_verify($password, $hash);
    }

    // При регистрации роль выбирает сервер. Администратор создаёт только оператора.
    public static function createAccount(array $fields, string $role): ?self
    {
        $id = (string) Str::uuid();
        try {
            self::query()->insert([
                'id' => $id, 'email' => $fields['email'],
                'password_hash' => self::passwordHash($fields['password']),
                'full_name' => $fields['fullName'], 'display_name' => $fields['fullName'],
                'role' => $role, 'email_confirmed' => $role === 'OPERATOR',
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        return self::query()->find($id);
    }

    // Возвращаем только поля контракта. Хэш и служебные флаги не передаём.
    public function identity(): array
    {
        return ['id' => $this->id, 'email' => $this->email, 'fullName' => $this->full_name, 'role' => $this->role];
    }
}
