<?php

it('throttles repeated login attempts for the same account', function () {
    foreach (range(1, 10) as $attempt) {
        $this->postJson('/api/auth/login', ['login' => 'Admin', 'password' => 'wrong'])
            ->assertStatus(422);
    }

    $this->postJson('/api/auth/login', ['login' => 'admin', 'password' => 'wrong'])
        ->assertStatus(429);
});

it('does not throttle other accounts when one account is locked', function () {
    foreach (range(1, 11) as $attempt) {
        $this->postJson('/api/auth/login', ['login' => 'victim', 'password' => 'wrong']);
    }

    $this->postJson('/api/auth/login', ['login' => 'someone-else', 'password' => 'wrong'])
        ->assertStatus(422);
});

it('caps total auth requests with a global bucket', function () {
    foreach (range(1, 120) as $attempt) {
        $this->postJson('/api/auth/login', ['login' => "user{$attempt}", 'password' => 'wrong']);
    }

    $this->postJson('/api/auth/login', ['login' => 'user-final', 'password' => 'wrong'])
        ->assertStatus(429);
});

it('throttles registration by email', function () {
    foreach (range(1, 10) as $attempt) {
        $this->postJson('/api/auth/register', ['email' => 'spam@cycleline.test'])
            ->assertStatus(422);
    }

    $this->postJson('/api/auth/register', ['email' => 'spam@cycleline.test'])
        ->assertStatus(429);
});

it('buckets per forwarded client IP when the internal secret matches', function () {
    config(['services.internal.secret' => 'shared-secret']);
    $headers = fn (string $ip, string $key = 'shared-secret') => ['X-Internal-Key' => $key, 'X-Client-IP' => $ip];

    foreach (range(1, 30) as $attempt) {
        $this->postJson('/api/auth/login', ['login' => "user{$attempt}", 'password' => 'wrong'], $headers('203.0.113.9'));
    }

    $this->postJson('/api/auth/login', ['login' => 'next', 'password' => 'wrong'], $headers('203.0.113.9'))
        ->assertStatus(429);
    $this->postJson('/api/auth/login', ['login' => 'other', 'password' => 'wrong'], $headers('198.51.100.4'))
        ->assertStatus(422);
});

it('ignores a forwarded client IP without the matching secret', function () {
    config(['services.internal.secret' => 'shared-secret']);

    foreach (range(1, 31) as $attempt) {
        $this->postJson('/api/auth/login', ['login' => "user{$attempt}", 'password' => 'wrong'], [
            'X-Internal-Key' => 'wrong',
            'X-Client-IP' => '203.0.113.9',
        ])->assertStatus(422);
    }
});
