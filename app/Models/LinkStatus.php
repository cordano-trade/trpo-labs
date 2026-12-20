<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LinkStatus extends Model
{
    protected $table = 'link_statuses';

    // Ключ — UUID. Даты, если они есть, выставляет MySQL.
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    public static function ordered()
    {
        return self::query()->orderBy('sort_order')
            ->get(['id', 'code', 'title', 'sort_order as sortOrder']);
    }
}
