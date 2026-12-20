<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class ShortLink extends Model
{
    protected $table = 'short_links';

    // Ключ — UUID. Даты, если они есть, выставляет MySQL.
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    public function collection()
    {
        return $this->belongsTo(LinkCollection::class, 'collection_id');
    }

    public function status()
    {
        return $this->belongsTo(LinkStatus::class, 'status_code', 'code');
    }

    // Вставляем запись в MySQL. Контроллер вернёт карточку по её UUID.
    public static function addTo(LinkCollection $collection, array $data): string
    {
        $id = (string) Str::uuid();
        // Код создаёт сервер. При совпадении уникальный индекс отклонит вставку.
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                self::query()->insert([
                    'id' => $id, 'collection_id' => $collection->id,
                    'code' => strtolower(Str::random(7)), 'original_url' => $data['originalUrl'],
                    'title' => $data['title'] ?? null,
                ]);

                return $id;
            } catch (UniqueConstraintViolationException $error) {
                if ($attempt === 5) {
                    throw $error;
                }
            }
        }
    }

    // Сумму берём по всей подборке, даже если запрошена одна карточка.
    // MySQL для точных чисел округляет 0,5 вверх. NULLIF защищает от деления на ноль.
    public static function cards()
    {
        return self::query()->from('short_links as l')->toBase()->join('collections as c', 'c.id', '=', 'l.collection_id')
            ->select('l.id', 'l.collection_id as collectionId', 'l.original_url as originalUrl',
                'l.code', 'l.title', 'l.status_code as statusCode', 'l.click_count as clickCount', 'c.owner_id as ownerId')
            ->selectRaw("DATE_FORMAT(l.created_at, '%Y-%m-%dT%H:%i:%sZ') AS createdAt")
            ->selectRaw('CAST(ROUND(CAST(l.click_count AS DECIMAL(38,20)) * 100 / NULLIF(
                (SELECT SUM(s.click_count) FROM short_links s WHERE s.collection_id = l.collection_id), 0
            )) AS UNSIGNED) AS share')
            ->orderBy('l.created_at')->orderBy('l.id');
    }
}
