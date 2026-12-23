<?php

use App\Models\User;

it('requires a valid scoped token', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $user = User::factory()->create();
    $token = $user->createToken('test', ['profile'], now()->addHour());
    $this->withToken($token->plainTextToken)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id)
        ->assertJsonMissingPath('data.password');
    $this->getJson('/api/v1/files')->assertForbidden();
    $this->deleteJson('/api/v1/tokens/current')->assertNoContent();
    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('rejects expired tokens', function () {
    $expired = User::factory()->create()->createToken('old', ['profile'], now()->subDay());
    $this->withToken($expired->plainTextToken)->getJson('/api/v1/me')->assertUnauthorized();
});

it('limits token attempts separately', function () {
    for ($i = 0; $i < config('starter.limits.token'); $i++) {
        $this->postJson('/api/v1/tokens')->assertUnprocessable();
    }
    $this->postJson('/api/v1/tokens')->assertTooManyRequests()->assertHeader('Retry-After');
    $this->getJson('/api/v1/me')->assertUnauthorized();
});
