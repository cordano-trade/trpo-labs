<?php

namespace App\Http;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

// Все контроллеры используют одинаковую оболочку JSON из ТЗ.
class Api
{
    public static function ok(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status);
    }

    // Исключение прерывает обработку, а внутри транзакции отменяет изменения.
    public static function fail(int $status, string $code, string $message, array $details = []): never
    {
        $error = compact('code', 'message');
        if ($details) {
            $error['details'] = $details;
        }
        throw new HttpResponseException(response()->json(['error' => $error], $status));
    }

    public static function invalid(string $field, string $message): never
    {
        self::fail(400, 'VALIDATION_ERROR', 'Проверьте данные запроса', [compact('field', 'message')]);
    }

    public static function forbidden(): never
    {
        self::fail(403, 'FORBIDDEN', 'Нет прав на это действие');
    }

    public static function missing(): never
    {
        self::fail(404, 'NOT_FOUND', 'Запись не найдена');
    }

    // Ограничение по владельцу применяется только к обычному пользователю.
    public static function checkOwner(string $ownerId): void
    {
        $actor = request()->user();
        if ($actor->role === 'USER' && $actor->id !== $ownerId) {
            self::forbidden();
        }
    }
}
