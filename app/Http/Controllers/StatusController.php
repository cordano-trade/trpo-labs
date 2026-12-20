<?php

namespace App\Http\Controllers;

use App\Http\Api;
use Illuminate\Support\Facades\DB;

class StatusController
{
    // Сайт получает подписи статусов в порядке, заданном справочником.
    public function __invoke()
    {
        return Api::ok(DB::table('link_statuses')->orderBy('sort_order')
            ->get(['id', 'code', 'title', 'sort_order as sortOrder']));
    }
}
