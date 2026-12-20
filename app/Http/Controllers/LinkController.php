<?php

namespace App\Http\Controllers;

use App\Http\Api;
use App\Models\LinkCollection;
use App\Models\ShortLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LinkController
{
    // Просмотр карточки не считается переходом. Неактивный адрес скрываем.
    public function card(string $code)
    {
        $link = ShortLink::query()->where('code', $code)->first() ?? Api::missing();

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
            $link = ShortLink::query()->where('code', $code)->lockForUpdate()->first() ?? Api::missing();
            if ($link->status_code !== 'ACTIVE') {
                Api::fail(409, 'LINK_NOT_ACTIVE', 'Переход по этой ссылке запрещён');
            }
            $link->increment('click_count');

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

    public function index(Request $request)
    {
        $query = ShortLink::cards();
        if ($request->user()->role === 'USER') {
            $query->where('c.owner_id', $request->user()->id);
        }
        if ($id = $request->query('collectionId')) {
            Api::checkOwner(LinkCollection::ownerIdFor($id) ?? Api::missing());
            $query->where('l.collection_id', $id);
        }

        return Api::ok($query->get());
    }

    public function show(string $linkId)
    {
        $card = ShortLink::cards()->where('l.id', $linkId)->first() ?? Api::missing();
        Api::checkOwner($card->ownerId);

        return Api::ok($card);
    }

    public function store(Request $request)
    {
        $data = $request->attributes->get('fields');

        return DB::transaction(function () use ($data) {
            $collection = LinkCollection::query()->lockForUpdate()->find($data['collectionId']) ?? Api::missing();
            Api::checkOwner($collection->owner_id);
            $id = ShortLink::addTo($collection, $data);

            return $this->show($id)->setStatusCode(201);
        });
    }

    // Проверка и запись проходят под одной блокировкой строки.
    private function editable(string $id): void
    {
        $link = ShortLink::query()->lockForUpdate()->find($id) ?? Api::missing();
        Api::checkOwner(LinkCollection::ownerIdFor($link->collection_id) ?? Api::missing());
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
            ShortLink::query()->where('id', $linkId)->update($changes);

            return $this->show($linkId);
        });
    }

    public function destroy(string $linkId)
    {
        return DB::transaction(function () use ($linkId) {
            $this->editable($linkId);
            ShortLink::query()->where('id', $linkId)->delete();

            return Api::ok(['deleted' => true]);
        });
    }

    // Этот маршрут доступен только оператору. Разблокировка всегда даёт ACTIVE.
    public function block(Request $request, string $linkId)
    {
        $blocked = $request->attributes->get('fields')['blocked'];
        $status = $blocked ? 'BLOCKED' : 'ACTIVE';
        ShortLink::query()->where('id', $linkId)->where('status_code', '!=', $status)
            ->update(['status_code' => $status]);

        return $this->show($linkId);
    }
}
