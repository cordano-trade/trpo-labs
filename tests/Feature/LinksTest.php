<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LinksTest extends TestCase
{
    private const ROOT = '/api/v1';

    private const SET = '/collections/aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1';

    private const LINK = '/links/bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1';

    private const BLOCKED = '/links/bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb3';

    private const OWNER = '/users/44444444-4444-4444-8444-444444444403';

    protected function setUp(): void
    {
        parent::setUp();
        // Запускаем только в отдельной учебной БД. Laravel откатит изменения после теста.
        if (config('database.default') !== 'mysql' || DB::connection()->getDatabaseName() !== 'trpo_test') {
            $this->markTestSkipped('Для интеграционных тестов подготовьте trpo_test по README.');
        }
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        // Временный пароль существует только внутри тестовой транзакции.
        DB::table('accounts')->update(['password_hash' => password_hash('TestPass123', PASSWORD_BCRYPT, ['cost' => 4])]);
    }

    private function login(string $name = 'ivanov', string $password = 'TestPass123'): array
    {
        $response = $this->postJson(self::ROOT.'/auth/login', ['email' => $name.'@links.example', 'password' => $password]);

        return ['X-User-Id' => $response->assertOk()->json('data.id')];
    }

    public function test_registration_confirmation_and_password_reset(): void
    {
        $url = self::ROOT.'/auth/';
        $email = 'test@links.example';
        $password = str_repeat('я', 70).'10';
        $input = compact('email', 'password');
        $this->postJson($url.'register', $input + ['fullName' => 'Тест'])->assertCreated();
        $this->postJson($url.'login', $input)->assertForbidden()->assertJsonPath('error.code', 'EMAIL_NOT_CONFIRMED');
        $this->postJson($url.'confirm-email', compact('email'))->assertOk();
        $this->postJson($url.'confirm-email', compact('email'))->assertConflict();
        $actor = $this->login('test', $password);
        $this->getJson(self::ROOT.'/account', $actor)->assertJsonPath('data.displayName', 'Тест');
        $this->postJson($url.'login', $input, $actor)->assertForbidden();
        $this->postJson($url.'password-reset', ['email' => $email, 'newPassword' => 'Example2026'])->assertOk();
        $this->getJson(self::ROOT.'/account', $actor)->assertUnauthorized();
        $this->postJson($url.'logout', [], $this->login('test', 'Example2026'))->assertOk();
    }

    public function test_stats_and_public_visit(): void
    {
        $owner = $this->login();
        $url = self::ROOT.'/links/by-code/';
        $this->getJson($url.'spring')->assertUnauthorized();
        $this->getJson($url.'spring', $owner)->assertJsonPath('data.clickCount', 10)->assertJsonMissingPath('data.share');
        $this->getJson($url.'spam', $owner)->assertJsonPath('data.originalUrl', null);
        $this->getJson(self::ROOT.self::SET, $owner)->assertJsonPath('data.clickSum', 21);
        $this->getJson(self::ROOT.'/links?collectionId='.basename(self::SET), $owner)
            ->assertJsonPath('data.0.share', 48)->assertJsonPath('data.2.share', 5);
        $this->postJson($url.'spring/visit')->assertExactJson(['data' => ['originalUrl' => 'https://shop.example/spring']]);
        $this->getJson(self::ROOT.self::LINK, $owner)->assertJsonPath('data.clickCount', 11);
        $this->postJson($url.'spam/visit')->assertConflict();
        $this->postJson($url.'catalog/visit')->assertConflict();
        $this->getJson(self::ROOT.self::BLOCKED, $owner)->assertJsonPath('data.clickCount', 1);
        $this->getJson(self::ROOT.'/link-statuses', $owner)->assertJsonCount(3, 'data');
    }

    public function test_ownership_and_new_links(): void
    {
        $owner = $this->login();
        $foreign = $this->login('petrova');
        $this->getJson(self::ROOT.self::LINK, $foreign)->assertForbidden();
        $this->getJson(self::ROOT.self::SET, $foreign)->assertForbidden();
        $this->getJson(self::ROOT.'/collections', $foreign)->assertJsonCount(1, 'data');
        $id = $this->postJson(self::ROOT.'/collections', ['title' => 'Новая'], $owner)->assertCreated()->json('data.id');
        $url = self::ROOT.'/collections/'.$id;
        $this->patchJson($url, ['description' => 'Тест'], $owner)->assertOk();
        $data = ['collectionId' => $id, 'originalUrl' => 'https://example.org'];
        $this->postJson(self::ROOT.'/links', $data, $foreign)->assertForbidden();
        $link = $this->postJson(self::ROOT.'/links', $data, $owner)->assertCreated()->assertJsonPath('data.share', null)->json('data');
        $this->assertMatchesRegularExpression('/^[a-z0-9]{7}$/', $link['code']);
        $this->get('/s/'.$link['code'])->assertRedirect('https://example.org');
        $path = self::ROOT.'/links/'.$link['id'];
        $this->patchJson($path, ['statusCode' => 'DISABLED'], $owner)->assertJsonPath('data.share', 100);
        $this->deleteJson($path, [], $owner)->assertOk();
        $this->deleteJson($url, [], $owner)->assertOk();
    }

    // Сверяем ответы API с таблицами MySQL. Тестовая транзакция откатит изменения.
    public function test_link_is_saved_read_counted_and_deleted_in_mysql(): void
    {
        $owner = $this->login();
        $set = $this->postJson(self::ROOT.'/collections', ['title' => 'Проверка БД'], $owner)
            ->assertCreated()->json('data.id');
        $this->assertDatabaseHas('collections', ['id' => $set, 'owner_id' => $owner['X-User-Id']]);

        $link = $this->postJson(self::ROOT.'/links', [
            'collectionId' => $set, 'originalUrl' => 'https://example.org/demo',
        ], $owner)->assertCreated()->json('data');
        $this->assertDatabaseHas('short_links', [
            'id' => $link['id'], 'collection_id' => $set, 'code' => $link['code'],
            'original_url' => 'https://example.org/demo', 'click_count' => 0,
        ]);

        // Правка напрямую в БД доказывает, что GET заново читает запись.
        DB::table('short_links')->where('id', $link['id'])->update(['title' => 'Из MySQL']);
        $this->getJson(self::ROOT.'/links/'.$link['id'], $owner)->assertOk()->assertJsonPath('data.title', 'Из MySQL');
        $this->postJson(self::ROOT.'/links/by-code/'.$link['code'].'/visit')->assertOk();
        $this->assertDatabaseHas('short_links', ['id' => $link['id'], 'click_count' => 1]);

        $this->deleteJson(self::ROOT.'/collections/'.$set, [], $owner)->assertOk();
        $this->assertDatabaseMissing('collections', ['id' => $set]);
        $this->assertDatabaseMissing('short_links', ['id' => $link['id']]);
    }

    public function test_moderation_and_cascade(): void
    {
        $owner = $this->login();
        $op = $this->login('operator');
        $admin = $this->login('admin');
        $url = self::ROOT.self::BLOCKED;
        $this->patchJson($url, ['title' => 'X'], $owner)->assertConflict();
        $this->deleteJson($url, [], $owner)->assertConflict();
        $this->deleteJson(self::ROOT.self::SET, [], $owner)->assertConflict();
        $this->postJson($url.'/block', ['blocked' => false], $admin)->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
        $this->postJson($url.'/block', ['blocked' => false], $op)->assertJsonPath('data.statusCode', 'ACTIVE');
        $this->patchJson($url, ['statusCode' => 'BLOCKED'], $owner)->assertForbidden();
        $this->patchJson($url, ['statusCode' => 'BLOCKED'], $admin)->assertOk();
        $this->deleteJson(self::ROOT.self::SET, [], $admin)->assertOk();
        $this->getJson($url, $admin)->assertNotFound();
    }

    public function test_accounts_permissions(): void
    {
        $op = $this->login('operator');
        $admin = $this->login('admin');
        $url = self::ROOT.'/users';
        $this->getJson($url.'?role=OPERATOR&isBlocked=false', $op)->assertJsonCount(1, 'data');
        $this->patchJson(self::ROOT.self::OWNER, ['displayName' => 'Иван'], $op)->assertJsonPath('data.displayName', 'Иван');
        $this->patchJson(self::ROOT.self::OWNER, ['fullName' => 'Иван'], $op)->assertForbidden();
        $data = ['fullName' => 'Новый оператор', 'email' => 'new@links.example', 'role' => 'OPERATOR', 'password' => 'NewUser123'];
        $this->postJson($url, $data, $op)->assertForbidden();
        $id = $this->postJson($url, $data, $admin)->assertCreated()->assertJsonPath('data.emailConfirmed', true)->json('data.id');
        $this->patchJson($url.'/'.$id, ['isBlocked' => true], $admin)->assertOk();
        $this->getJson($url.'/'.$id, $admin)->assertJsonPath('data.isBlocked', true);
        $this->postJson(self::ROOT.'/auth/login', ['email' => $data['email'], 'password' => $data['password']])->assertForbidden();
    }

    public function test_filters_and_role_boundaries(): void
    {
        $op = $this->login('operator');
        $owner = $this->login();
        $admin = $this->login('admin');
        $this->getJson(self::ROOT.'/users?isBlocked=true', $admin)->assertJsonCount(1, 'data');
        $this->getJson(self::ROOT.'/users?ids='.basename(self::OWNER), $op)->assertJsonCount(1, 'data');
        $this->getJson(self::ROOT.'/users', $owner)->assertForbidden();
        $this->getJson(self::ROOT.self::OWNER, $owner)->assertOk();
        $this->getJson(self::ROOT.'/users/'.$op['X-User-Id'], $owner)->assertForbidden();
        $this->postJson(self::ROOT.'/collections', ['title' => 'Тест'], $admin)->assertForbidden();
        $this->patchJson(self::ROOT.self::LINK, ['title' => 'Тест'], $op)->assertForbidden();
        $this->getJson(self::ROOT.'/links?collectionId=bad', $op)->assertBadRequest();
        $this->getJson(self::ROOT.'/links/by-code/none', $owner)->assertNotFound();
    }

    public function test_invalid_fields(): void
    {
        $owner = $this->login();
        $this->getJson(self::ROOT.'/links/bad', $owner)->assertBadRequest();
        $this->patchJson(self::ROOT.self::LINK, ['originalUrl' => 'ftp://example.org'], $owner)
            ->assertBadRequest()->assertJsonPath('error.details.0.field', 'originalUrl');
        $this->patchJson(self::ROOT.self::LINK, [], $owner)->assertBadRequest();
    }

    public function test_request_limit(): void
    {
        config(['links.requests_per_minute' => 2]);
        $owner = $this->login();
        $this->getJson(self::ROOT.'/account', $owner)->assertOk();
        $this->getJson(self::ROOT.'/account', $owner)->assertStatus(429)->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS');
    }
}
