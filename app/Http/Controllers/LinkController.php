<?php

namespace App\Http\Controllers;

use App\Http\Api;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LinkController
{
    // Просмотр карточки не считается переходом. Неактивный адрес скрываем.
    public function card(string $code)
    {
        $link = DB::table('short_links')->where('code', $code)->first() ?? Api::missing();

        return Api::ok([
            'code' => $link->code, 'title' => $link->title, 'statusCode' => $link->status_code,
            'createdAt' => str_replace(' ', 'T', $link->created_at).'Z',
            'clickCount' => $link->click_count,
            'originalUrl' => $link->status_code === 'ACTIVE' ? $link->original_url : null,
        ]);
    }

    // API и короткий адрес в браузере используют один счётчик.
    private function destination(string $code): string
    {
        return DB::transaction(function () use ($code) {
            $link = DB::table('short_links')->where('code', $code)->lockForUpdate()->first() ?? Api::missing();
            if ($link->status_code !== 'ACTIVE') {
                Api::fail(409, 'LINK_NOT_ACTIVE', 'Переход по этой ссылке запрещён');
            }
            DB::table('short_links')->where('id', $link->id)->increment('click_count');

            return $link->original_url;
        });
    }

    public function visit(string $code)
    {
        return Api::ok(['originalUrl' => $this->destination($code)]);
    }

    public function redirectToSite(Request $request, string $code)
    {
        if ($request->isMethod('HEAD')) {
            return response('', 405, ['Allow' => 'GET']);
        }

        return redirect()->away($this->destination($code))->header('Cache-Control', 'no-store');
    }

    // Сумму берём по всей подборке, даже если запрошена одна карточка.
    // MySQL для точных чисел округляет 0,5 вверх. NULLIF защищает от деления на ноль.
    private function cards()
    {
        return DB::table('short_links as l')->join('collections as c', 'c.id', '=', 'l.collection_id')
            ->select('l.id', 'l.collection_id as collectionId', 'l.original_url as originalUrl',
                'l.code', 'l.title', 'l.status_code as statusCode', 'l.click_count as clickCount', 'c.owner_id as ownerId')
            ->selectRaw(DB::getDriverName() === 'sqlite'
                ? "strftime('%Y-%m-%dT%H:%M:%SZ', l.created_at) AS createdAt"
                : "DATE_FORMAT(l.created_at, '%Y-%m-%dT%H:%i:%sZ') AS createdAt")
            ->selectRaw('CAST(ROUND(CAST(l.click_count AS DECIMAL(38,20)) * 100.0 / NULLIF(
                (SELECT SUM(s.click_count) FROM short_links s WHERE s.collection_id = l.collection_id), 0
            )) AS UNSIGNED) AS share')
            ->orderBy('l.created_at')->orderBy('l.id');
    }

    public function index(Request $request)
    {
        $query = $this->cards();
        if ($request->user()->role === 'USER') {
            $query->where('c.owner_id', $request->user()->id);
        }
        if ($id = $request->query('collectionId')) {
            CollectionController::check($id);
            $query->where('l.collection_id', $id);
        }

        return Api::ok($query->get());
    }

    public function show(string $linkId)
    {
        $card = $this->cards()->where('l.id', $linkId)->first() ?? Api::missing();
        Api::checkOwner($card->ownerId);

        return Api::ok($card);
    }

    public function store(Request $request)
    {
        $data = $request->attributes->get('fields');

        return DB::transaction(function () use ($data) {
            $collection = DB::table('collections')->lockForUpdate()->find($data['collectionId']) ?? Api::missing();
            Api::checkOwner($collection->owner_id);
            $id = (string) Str::uuid();
            // Код создаёт сервер. При совпадении уникальный индекс отклонит вставку.
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                try {
                    DB::table('short_links')->insert([
                        'id' => $id, 'collection_id' => $collection->id,
                        'code' => strtolower(Str::random(7)), 'original_url' => $data['originalUrl'],
                        'title' => $data['title'] ?? null,
                    ]);

                    return $this->show($id)->setStatusCode(201);
                } catch (UniqueConstraintViolationException $error) {
                    if ($attempt === 5) {
                        throw $error;
                    }
                }
            }
        });
    }

    // Проверка и запись проходят под одной блокировкой строки.
    private function editable(string $id): void
    {
        $link = DB::table('short_links')->lockForUpdate()->find($id) ?? Api::missing();
        CollectionController::check($link->collection_id);
        if (request()->user()->role === 'USER' && $link->status_code === 'BLOCKED') {
            Api::fail(409, 'LINK_BLOCKED', 'Ссылка заблокирована');
        }
    }

    public function update(Request $request, string $linkId)
    {
        return DB::transaction(function () use ($request, $linkId) {
            $this->editable($linkId);
            $data = $request->attributes->get('fields');
            if ($request->user()->role === 'USER' && ($data['statusCode'] ?? null) === 'BLOCKED') {
                Api::forbidden();
            }
            $changes = [];
            foreach ($data as $key => $value) {
                $changes[Str::snake($key)] = $value;
            }
            DB::table('short_links')->where('id', $linkId)->update($changes);

            return $this->show($linkId);
        });
    }

    public function destroy(string $linkId)
    {
        return DB::transaction(function () use ($linkId) {
            $this->editable($linkId);
            DB::table('short_links')->where('id', $linkId)->delete();

            return Api::ok(['deleted' => true]);
        });
    }

    // Этот маршрут доступен только оператору. Разблокировка всегда даёт ACTIVE.
    public function block(Request $request, string $linkId)
    {
        $blocked = $request->attributes->get('fields')['blocked'];
        $status = $blocked ? 'BLOCKED' : 'ACTIVE';
        DB::table('short_links')->where('id', $linkId)->where('status_code', '!=', $status)
            ->update(['status_code' => $status]);

        return $this->show($linkId);
    }
}
