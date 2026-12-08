<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FibonacciTest extends TestCase
{
    #[DataProvider('validInputs')]
    public function test_it_returns_and_logs_the_exact_value(string $input, int $n, string $value): void
    {
        Log::spy();

        $this->get('/api/v1/fibonacci?n='.$input)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['n' => $n, 'value' => $value]);

        Log::shouldHaveReceived('info')
            ->once()
            ->with('Fibonacci calculated', ['n' => $n, 'value' => (int) $value]);
    }

    public static function validInputs(): array
    {
        return [
            'lower bound' => ['0', 0, '1'],
            'second initial value' => ['1', 1, '1'],
            'example' => ['10', 10, '89'],
            'leading zeros' => ['0010', 10, '89'],
            'upper bound' => ['91', 91, '7540113804746346429'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_it_returns_a_json_validation_error(string $query): void
    {
        $this->get('/api/v1/fibonacci'.$query)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['error' => 'n must be an integer from 0 to 91.']);
    }

    public static function invalidInputs(): array
    {
        return [
            'missing' => [''],
            'empty' => ['?n='],
            'negative' => ['?n=-1'],
            'above upper bound' => ['?n=92'],
            'fraction' => ['?n=2.5'],
            'exponent' => ['?n=1e1'],
            'text' => ['?n=abc'],
            'array' => ['?n%5B%5D=10'],
            'oversized' => ['?n=999999999999999999999999999999'],
        ];
    }
}
