<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

function suggestionRider(array $attributes = []): User
{
    return User::create([
        'email' => ($attributes['username'] ?? 'sugg').'@cycleline.test',
        'username' => 'sugg',
        'password' => Hash::make('SecureRide!9'),
        ...$attributes,
    ])->fresh();
}

function suggestionRoute(User $user, array $attributes = [])
{
    return $user->routes()->create([
        'name' => 'Saved route',
        'start_name' => 'A',
        'end_name' => 'B',
        'start_lat' => 47.37,
        'start_lng' => 8.54,
        'end_lat' => 47.47,
        'end_lng' => 8.30,
        'distance_km' => 38,
        'duration_minutes' => 90,
        'difficulty' => 'intermediate',
        'route_type' => 'one-way',
        'profile' => 'road',
        'coordinates' => [[47.37, 8.54], [47.47, 8.30]],
        ...$attributes,
    ]);
}

function ageRoute($route, int $days): void
{
    DB::table('routes')->where('id', $route->id)->update(['updated_at' => now()->subDays($days)]);
}

it('returns three labelled examples when the rider has no routes', function () {
    $rider = suggestionRider();

    $response = $this->actingAs($rider)->getJson('/api/routes/suggestions')->assertOk();

    expect($response->json('suggestions'))->toHaveCount(3);
    expect(collect($response->json('suggestions'))->pluck('example')->all())->toBe([true, true, true]);
    $response->assertJsonPath('profile.fitness_level', 'beginner')
        ->assertJsonPath('profile.target_distance_km', 25);
});

it('ranks a favourite above a plain route', function () {
    $rider = suggestionRider();
    $plain = suggestionRoute($rider, ['name' => 'Plain', 'distance_km' => 38]);
    $favourite = suggestionRoute($rider, ['name' => 'Fav', 'distance_km' => 38, 'is_favorite' => true]);

    $suggestions = $this->actingAs($rider)->getJson('/api/routes/suggestions')->json('suggestions');

    expect($suggestions[0]['id'])->toBe((string) $favourite->id);
    expect($suggestions[0]['reason'])->toBe('Favourite');
    expect($suggestions[0]['example'])->toBeFalse();
    expect(collect($suggestions)->pluck('id')->all())->toContain((string) $plain->id);
});

it('ranks a route close to the target distance above a far one', function () {
    $rider = suggestionRider(['fitness_level' => 'intermediate']);
    // Average distance (60 + 60 + 120) / 3 = 80 becomes the target: Close is 25% away, Far is 50% away.
    $close = suggestionRoute($rider, ['name' => 'Close', 'distance_km' => 60]);
    suggestionRoute($rider, ['name' => 'Mid', 'distance_km' => 60]);
    suggestionRoute($rider, ['name' => 'Far', 'distance_km' => 120]);

    $suggestions = $this->actingAs($rider)->getJson('/api/routes/suggestions')->json('suggestions');

    expect($suggestions[0]['id'])->toBe((string) $close->id);
    expect($suggestions[0]['reason'])->toBe('Close to your target');
});

it('boosts routes that match the default bike', function () {
    $rider = suggestionRider(['fitness_level' => 'intermediate']);
    $rider->bikes()->create(['name' => 'Gravel', 'type' => 'gravel', 'is_default' => true]);
    // Average (20 + 20 + 140) / 3 = 60: only distance-neutral rules apply, so only the gravel route scores.
    suggestionRoute($rider, ['name' => 'Road', 'distance_km' => 20, 'profile' => 'road']);
    $gravel = suggestionRoute($rider, ['name' => 'Gravel', 'distance_km' => 20, 'profile' => 'gravel']);
    suggestionRoute($rider, ['name' => 'Filler', 'distance_km' => 140, 'profile' => 'road']);

    $suggestions = $this->actingAs($rider)->getJson('/api/routes/suggestions')->json('suggestions');

    expect($suggestions[0]['id'])->toBe((string) $gravel->id);
    expect($suggestions[0]['reason'])->toBe('Matches your gravel bike');
});

it('suggests older routes to ride again and excludes routes with no points', function () {
    $rider = suggestionRider(['fitness_level' => 'intermediate']);
    // Average (20 + 20 + 140) / 3 = 60: none is near the target, so only age can score.
    $old = suggestionRoute($rider, ['name' => 'Old', 'distance_km' => 20]);
    suggestionRoute($rider, ['name' => 'New', 'distance_km' => 20]);
    suggestionRoute($rider, ['name' => 'Filler', 'distance_km' => 140]);
    ageRoute($old, 30);

    $suggestions = $this->actingAs($rider)->getJson('/api/routes/suggestions')->json('suggestions');

    expect($suggestions[0]['id'])->toBe((string) $old->id);
    expect($suggestions[0]['reason'])->toBe('Ride it again');
    expect(collect($suggestions)->where('example', false))->toHaveCount(1);
    expect($suggestions)->toHaveCount(3);
});

it('fills remaining slots with examples without duplicating ids', function () {
    $rider = suggestionRider(['fitness_level' => 'intermediate']);
    suggestionRoute($rider, ['is_favorite' => true]);

    $suggestions = $this->actingAs($rider)->getJson('/api/routes/suggestions')->json('suggestions');

    expect($suggestions)->toHaveCount(3);
    expect(collect($suggestions)->pluck('id')->unique())->toHaveCount(3);
    expect(collect($suggestions)->pluck('example')->all())->toBe([false, true, true]);
});

it('breaks ties by newest update then lowest id and never shows another rider routes', function () {
    $rider = suggestionRider(['fitness_level' => 'intermediate']);
    $other = suggestionRider(['username' => 'other', 'email' => 'other@cycleline.test']);
    suggestionRoute($other, ['name' => 'Not mine', 'is_favorite' => true]);
    $first = suggestionRoute($rider, ['name' => 'First', 'is_favorite' => true]);
    $second = suggestionRoute($rider, ['name' => 'Second', 'is_favorite' => true]);
    DB::table('routes')->whereIn('id', [$first->id, $second->id])->update(['updated_at' => now()->subDay()]);

    $suggestions = $this->actingAs($rider)->getJson('/api/routes/suggestions')->json('suggestions');

    expect(collect($suggestions)->pluck('title')->all())->not->toContain('Not mine');
    expect($suggestions[0]['id'])->toBe((string) $first->id);
    expect($suggestions[1]['id'])->toBe((string) $second->id);
});
