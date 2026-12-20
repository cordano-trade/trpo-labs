<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LinkCollection extends Model
{
    protected $table = 'collections';

    // Ключ — UUID. Даты, если они есть, выставляет MySQL.
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    public function links()
    {
        return $this->hasMany(ShortLink::class, 'collection_id');
    }

    public static function ownerIdFor(string $id): ?string
    {
        return self::query()->whereKey($id)->value('owner_id');
    }

    // Подзапрос считает переходы по всем ссылкам, в том числе заблокированным.
    public static function cards()
    {
        $sum = ShortLink::query()->whereColumn('collection_id', 'collections.id')
            ->selectRaw('COALESCE(SUM(click_count), 0)');

        return self::query()->toBase()->select('id', 'title', 'description', 'owner_id as ownerId')
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m-%dT%H:%i:%sZ') AS createdAt")
            ->selectSub($sum, 'clickSum')->orderBy('created_at')->orderBy('id');
    }
}
