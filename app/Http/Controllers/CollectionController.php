<?php

namespace App\Http\Controllers;

use App\Http\Api;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CollectionController
{
    // Подзапрос считает переходы по всем ссылкам, в том числе заблокированным.
    private function cards()
    {
        $sum = DB::table('short_links')->whereColumn('collection_id', 'collections.id')
            ->selectRaw('COALESCE(SUM(click_count), 0)');

        return DB::table('collections')->select('id', 'title', 'description', 'owner_id as ownerId')
            ->selectRaw(DB::getDriverName() === 'sqlite'
                ? "strftime('%Y-%m-%dT%H:%M:%SZ', created_at) AS createdAt"
                : "DATE_FORMAT(created_at, '%Y-%m-%dT%H:%i:%sZ') AS createdAt")
            ->selectSub($sum, 'clickSum')->orderBy('created_at')->orderBy('id');
    }

    public function index(Request $request)
    {
        $query = $this->cards();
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
        $card = $this->cards()->find($collectionId) ?? Api::missing();
        Api::checkOwner($card->ownerId);
        $card->clickSum = (int) $card->clickSum;

        return Api::ok($card);
    }

    // Используем и при создании ссылки, чтобы она не попала в чужую подборку.
    public static function check(string $id): void
    {
        $row = DB::table('collections')->find($id) ?? Api::missing();
        Api::checkOwner($row->owner_id);
    }

    public function store(Request $request)
    {
        $id = (string) Str::uuid();
        DB::table('collections')->insert($request->attributes->get('fields') + [
            'id' => $id, 'owner_id' => $request->user()->id,
        ]);

        return $this->show($id)->setStatusCode(201);
    }

    public function update(Request $request, string $collectionId)
    {
        self::check($collectionId);
        DB::table('collections')->where('id', $collectionId)->update($request->attributes->get('fields'));

        return $this->show($collectionId);
    }

    public function destroy(Request $request, string $collectionId)
    {
        // Пока проверяем статусы, запрещаем параллельное изменение состава подборки.
        return DB::transaction(function () use ($request, $collectionId) {
            $row = DB::table('collections')->lockForUpdate()->find($collectionId) ?? Api::missing();
            Api::checkOwner($row->owner_id);
            $statuses = DB::table('short_links')->where('collection_id', $collectionId)
                ->lockForUpdate()->pluck('status_code');
            if ($request->user()->role === 'USER' && $statuses->contains('BLOCKED')) {
                Api::fail(409, 'COLLECTION_HAS_BLOCKED_LINK', 'В подборке есть заблокированная ссылка');
            }
            // Связанные ссылки удалит сама БД по ON DELETE CASCADE.
            DB::table('collections')->where('id', $collectionId)->delete();

            return Api::ok(['deleted' => true]);
        }, 3);
    }
}
