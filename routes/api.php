<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

Route::get('/v1/fibonacci', function (Request $request): JsonResponse {
    $input = $request->query('n');

    if (! is_string($input) || ! preg_match('/\A[0-9]+\z/', $input)) {
        return response()->json(['error' => 'n must be an integer from 0 to 91.'], 422);
    }

    $digits = ltrim($input, '0');

    if (strlen($digits) > 2 || (int) $digits > 91) {
        return response()->json(['error' => 'n must be an integer from 0 to 91.'], 422);
    }

    $n = (int) $digits;
    $previous = 1;
    $current = 1;

    for ($i = 2; $i <= $n; $i++) {
        [$previous, $current] = [$current, $previous + $current];
    }

    Log::info('Fibonacci calculated', ['n' => $n, 'value' => $current]);

    return response()->json(['n' => $n, 'value' => (string) $current]);
});
