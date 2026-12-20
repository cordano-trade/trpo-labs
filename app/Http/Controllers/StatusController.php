<?php

namespace App\Http\Controllers;

use App\Http\Api;
use App\Models\LinkStatus;

class StatusController
{
    // Сайт получает подписи статусов в порядке, заданном справочником.
    public function __invoke()
    {
        return Api::ok(LinkStatus::ordered());
    }
}
