<?php

namespace App\Http\Controllers;

use App\Http\Api;
use App\Models\LinkCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CollectionController
{
    public function index(Request $request)
    {
        $query = LinkCollection::cards();
        if ($request->user()->role === 'USER') {
            $query->where('owner_id', $request->user()->id);
        }
        $cards = $query->get();
        foreach ($cards as $card) {
            $card->clickSum = (int) $card->clickSum;
        }

        return Api::ok($cards);
    }

    public function show(string $collectionId)
    {
        $card = LinkCollection::cards()->find($collectionId) ?? Api::missing();
        Api::checkOwner($card->ownerId);
        $card->clickSum = (int) $card->clickSum;

        return Api::ok($card);
    }

    public function store(Request $request)
    {
        $id = (string) Str::uuid();
        LinkCollection::query()->insert($request->attributes->get('fields') + [
            'id' => $id, 'owner_id' => $request->user()->id,
        ]);

        return $this->show($id)->setStatusCode(201);
    }

    public function update(Request $request, string $collectionId)
    {
        Api::checkOwner(LinkCollection::ownerIdFor($collectionId));
        LinkCollection::query()->where('id', $collectionId)->update($request->attributes->get('fields'));

        return $this->show($collectionId);
    }

    public function destroy(Request $request, string $collectionId)
    {
        // Пока проверяем статусы, запрещаем параллельное изменение состава подборки.
        return DB::transaction(function () use ($request, $collectionId) {
            $row = LinkCollection::query()->lockForUpdate()->find($collectionId) ?? Api::missing();
            Api::checkOwner($row->owner_id);
            $statuses = $row->links()
                ->lockForUpdate()->pluck('status_code');
            if ($request->user()->role === 'USER' && $statuses->contains('BLOCKED')) {
                Api::fail(409, 'COLLECTION_HAS_BLOCKED_LINK', 'В подборке есть заблокированная ссылка');
            }
            // Связанные ссылки удалит сама БД по ON DELETE CASCADE.
            $row->delete();

            return Api::ok(['deleted' => true]);
        }, 3);
    }
}
