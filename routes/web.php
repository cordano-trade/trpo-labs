<?php

use App\Http\Controllers\LinkController;
use App\Http\Middleware\RequestLimit;
use Illuminate\Support\Facades\Route;

Route::view('/', 'links');

// Обычный браузер переходит через GET, а API из ТЗ возвращает адрес в JSON.
Route::get('/s/{code}', [LinkController::class, 'redirectToSite'])
    ->where('code', '[a-z0-9]{4,16}')->middleware(RequestLimit::class);

// Swagger UI строит документацию по локальной спецификации.
Route::view('/docs', 'docs');
Route::get('/openapi.yaml', fn () => response()->file(base_path('openapi.yaml'), ['Content-Type' => 'application/yaml']));
Route::get('/docs/{file}', fn (string $file) => response()->file(
    base_path('node_modules/swagger-ui-dist/'.$file),
    ['Content-Type' => str_ends_with($file, '.css') ? 'text/css' : 'application/javascript']
))->whereIn('file', ['swagger-ui.css', 'swagger-ui-bundle.js']);
