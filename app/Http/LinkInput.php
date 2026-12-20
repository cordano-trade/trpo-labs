<?php

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

// Проверяем все источники данных отдельно: путь, фильтры и тело JSON.
class LinkInput
{
    public static function check(Request $request): void
    {
        foreach ($request->route()->parameters() as $field => $value) {
            $valid = $field === 'code' ? preg_match('/\A[a-z0-9]{4,16}\z/', $value) : Str::isUuid($value);
            if (! $valid) {
                Api::invalid($field, 'Неверный формат параметра пути');
            }
        }

        $path = $request->route()->uri();
        $queryRules = match ($path) {
            'api/v1/links' => ['collectionId' => 'sometimes|required|uuid'],
            'api/v1/users' => ['role' => 'sometimes|required|in:USER,OPERATOR,ADMIN',
                'isBlocked' => 'sometimes|required|in:true,false', 'ids' => 'sometimes|required|string'],
            default => [],
        };
        self::validate($request->query(), $request->isMethod('GET') ? $queryRules : []);
        if ($request->query->has('ids')) {
            foreach (explode(',', $request->query('ids')) as $id) {
                if (! Str::isUuid($id)) {
                    Api::invalid('ids', 'Передайте UUID через запятую');
                }
            }
        }

        $rules = self::bodyRules($request->method().' '.$path);
        if (! $rules) {
            // Клиенты Laravel могут кодировать отсутствие параметров как [] или {}.
            if (! in_array(trim($request->getContent()), ['', '[]', '{}'], true)) {
                Api::invalid('body', 'У этого запроса нет тела');
            }

            return;
        }
        $body = json_decode($request->getContent());
        if (! $request->isJson() || ! is_object($body) || ! (array) $body) {
            Api::invalid('body', 'Нужен непустой объект JSON');
        }

        // Пароль сохраняет пробелы. Необязательные поля можно очистить через null.
        $data = (array) $body;
        foreach ($data as $name => $value) {
            if (is_string($value) && ! in_array($name, ['password', 'newPassword'])) {
                $data[$name] = trim($value);
            }
            if (in_array($name, ['isBlocked', 'blocked']) && ! is_bool($value)) {
                Api::invalid($name, 'Допустимы только true и false');
            }
        }
        self::validate($data, $rules);
        if (isset($data['email'])) {
            $data['email'] = mb_strtolower($data['email']);
        }
        $request->attributes->set('fields', $data);
    }

    private static function validate(array $data, array $rules): void
    {
        foreach (array_diff_key($data, $rules) as $key => $value) {
            Api::invalid((string) $key, 'Неизвестное поле');
        }
        $check = Validator::make($data, $rules);
        if ($check->fails()) {
            $field = $check->errors()->keys()[0];
            Api::invalid($field, 'Поле отсутствует или нарушает ограничения формата');
        }
    }

    private static function bodyRules(string $route): array
    {
        $email = 'required|string|email:rfc|max:320';
        $password = ['required', 'string', 'min:8', 'max:128', 'regex:/\pL/u', 'regex:/\pN/u', 'not_regex:/\x00/'];
        $name = 'required|string|max:200';
        $user = ['email' => $email, 'password' => $password, 'fullName' => $name];
        $url = 'required|string|max:2048|url:http,https';
        $description = 'nullable|string|max:500';
        $title = 'nullable|string|max:200';

        // sometimes — проверять только переданное поле частичного изменения.
        return match ($route) {
            'POST api/v1/auth/register' => $user,
            'POST api/v1/auth/confirm-email' => ['email' => $email],
            'POST api/v1/auth/login' => ['email' => $email, 'password' => 'required|string|max:128'],
            'POST api/v1/auth/password-reset' => ['email' => $email, 'newPassword' => $password],
            'POST api/v1/collections' => ['title' => $name, 'description' => $description],
            'PATCH api/v1/collections/{collectionId}' => ['title' => 'sometimes|'.$name, 'description' => $description],
            'POST api/v1/links' => ['collectionId' => 'required|uuid', 'originalUrl' => $url, 'title' => $title],
            'PATCH api/v1/links/{linkId}' => ['originalUrl' => 'sometimes|'.$url, 'title' => $title,
                'statusCode' => 'sometimes|required|in:ACTIVE,DISABLED,BLOCKED'],
            'POST api/v1/links/{linkId}/block' => ['blocked' => 'required|boolean'],
            'POST api/v1/users' => $user + ['role' => 'required|in:OPERATOR'],
            'PATCH api/v1/users/{userId}' => [
                'email' => 'sometimes|'.$email, 'password' => ['sometimes', ...$password],
                'fullName' => 'sometimes|'.$name, 'displayName' => 'sometimes|'.$name, 'isBlocked' => 'boolean',
            ],
            default => [],
        };
    }
}
