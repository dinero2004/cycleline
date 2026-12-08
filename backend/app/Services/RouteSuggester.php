<?php

namespace App\Services;

use App\Models\Route;
use App\Models\User;

class RouteSuggester
{
    private const LEVEL_TARGETS = ['beginner' => 18, 'intermediate' => 38, 'advanced' => 68];

    private const LIMIT = 3;

    /** @return array{profile: array, suggestions: array<int, array>} */
    public function suggest(User $user): array
    {
        $user->loadMissing('bikes');
        $routes = $user->routes()->get();
        $defaultBike = $user->bikes->firstWhere('is_default', true) ?? $user->bikes->first();
        $averageDistance = (float) ($routes->avg('distance_km') ?: $user->preferred_distance);
        $target = max(self::LEVEL_TARGETS[$user->fitness_level], (int) round($averageDistance));

        $ranked = $routes
            ->map(fn (Route $route) => $this->score($route, $target, $defaultBike?->type))
            ->filter(fn (array $scored) => $scored['points'] > 0)
            ->sort(fn (array $a, array $b) => [$b['points'], $b['route']->updated_at, $a['route']->id]
                <=> [$a['points'], $a['route']->updated_at, $b['route']->id])
            ->take(self::LIMIT)
            ->map(fn (array $scored) => $this->fromRoute($scored['route'], $scored['reason']))
            ->values()
            ->all();

        return [
            'profile' => [
                'fitness_level' => $user->fitness_level,
                'target_distance_km' => $target,
                'bike' => $defaultBike,
            ],
            'suggestions' => [...$ranked, ...$this->examples($user->fitness_level, $target, self::LIMIT - count($ranked))],
        ];
    }

    /** @return array{route: Route, points: int, reason: string} */
    private function score(Route $route, int $target, ?string $bikeType): array
    {
        $deviation = abs((float) $route->distance_km - $target) / max($target, 1);
        $rules = [];

        if ($route->is_favorite) {
            $rules[] = [40, 'Favourite'];
        }
        if ($deviation <= 0.2) {
            $rules[] = [30, 'Close to your target'];
        } elseif ($deviation <= 0.4) {
            $rules[] = [15, 'Close to your target'];
        }
        if ($bikeType !== null && $route->profile === $bikeType) {
            $rules[] = [20, "Matches your {$bikeType} bike"];
        }
        if ($route->updated_at->lt(now()->subDays(14))) {
            $rules[] = [10, 'Ride it again'];
        }

        $best = collect($rules)->sortByDesc(fn (array $rule) => $rule[0])->first();

        return [
            'route' => $route,
            'points' => (int) collect($rules)->sum(fn (array $rule) => $rule[0]),
            'reason' => $best[1] ?? '',
        ];
    }

    private function fromRoute(Route $route, string $reason): array
    {
        return [
            'id' => (string) $route->id,
            'title' => $route->name,
            'start_name' => $route->start_name,
            'end_name' => $route->end_name,
            'start' => [$route->start_lat, $route->start_lng],
            'end' => [$route->end_lat, $route->end_lng],
            'distance_km' => round((float) $route->distance_km, 1),
            'difficulty' => $route->difficulty,
            'surface' => 'Saved '.$route->profile.' route',
            'reason' => $reason,
            'example' => false,
        ];
    }

    private function examples(string $fitness, int $target, int $count): array
    {
        return collect(config('suggestions.examples'))
            ->take(max($count, 0))
            ->map(function (array $example) use ($fitness, $target) {
                [$min, $max, $offset] = $example['distance'];

                return [
                    'id' => $example['id'],
                    'title' => $example['title'],
                    'start_name' => $example['start_name'],
                    'end_name' => $example['end_name'],
                    'start' => $example['start'],
                    'end' => $example['end'],
                    'distance_km' => max($min, min($max, $target + $offset)),
                    'difficulty' => $example['difficulty'][$fitness],
                    'surface' => $example['surface'],
                    'reason' => 'Example route to get you started',
                    'example' => true,
                ];
            })
            ->values()
            ->all();
    }
}
