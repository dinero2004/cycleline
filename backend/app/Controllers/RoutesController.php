<?php

namespace App\Controllers;

use App\Models\Route;
use App\Services\RouteSuggester;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class RoutesController
{
    public function index(Request $request)
    {
        $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $page = $request->user()
            ->routes()
            ->with('bike:id,name,type')
            ->latest()
            ->paginate(min($request->integer('limit', 100), 200));

        return response()->json([
            'routes' => $page->items(),
            'meta' => $this->pageMeta($page),
        ]);
    }

    public function show(Request $request, Route $route)
    {
        $this->authorizeOwner($request, $route);

        return response()->json(['route' => $route->load('bike:id,name,type')]);
    }

    public function store(Request $request)
    {
        $payload = $this->validateRoute($request);
        $this->validateBikeOwnership($request, $payload['bike_id'] ?? null);
        $route = $request->user()->routes()->create($payload);

        return response()->json(['route' => $route->load('bike:id,name,type')], 201);
    }

    public function update(Request $request, Route $route)
    {
        $this->authorizeOwner($request, $route);
        $payload = $this->validateRoute($request, true);
        $this->validateBikeOwnership($request, $payload['bike_id'] ?? null);
        $route->update($payload);

        return response()->json(['route' => $route->fresh()->load('bike:id,name,type')]);
    }

    public function destroy(Request $request, Route $route)
    {
        $this->authorizeOwner($request, $route);
        $route->delete();

        return response()->json(['message' => 'Route deleted.']);
    }

    public function suggestions(Request $request, RouteSuggester $suggester)
    {
        return response()->json($suggester->suggest($request->user()));
    }

    private function pageMeta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }

    private function validateRoute(Request $request, bool $partial = false): array
    {
        $prefix = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'bike_id' => ['nullable', 'integer', 'exists:bikes,id'],
            'name' => [$prefix, 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'start_name' => [$prefix, 'string', 'max:255'],
            'end_name' => [$prefix, 'string', 'max:255'],
            'start_lat' => [$prefix, 'numeric', 'between:-90,90'],
            'start_lng' => [$prefix, 'numeric', 'between:-180,180'],
            'end_lat' => [$prefix, 'numeric', 'between:-90,90'],
            'end_lng' => [$prefix, 'numeric', 'between:-180,180'],
            'distance_km' => [$prefix, 'numeric', 'min:0.1', 'max:1000'],
            'duration_minutes' => [$prefix, 'integer', 'min:1', 'max:10000'],
            'elevation_gain_m' => ['sometimes', 'integer', 'min:0', 'max:30000'],
            'difficulty' => [$prefix, Rule::in(['beginner', 'intermediate', 'advanced'])],
            'route_type' => [$prefix, Rule::in(['one-way', 'round-trip'])],
            'profile' => [$prefix, Rule::in(['road', 'gravel', 'mountain', 'city', 'electric', 'touring'])],
            'coordinates' => [$prefix, 'array', 'min:2'],
            'coordinates.*' => ['array', 'size:2'],
            'coordinates.*.0' => ['numeric', 'between:-90,90'],
            'coordinates.*.1' => ['numeric', 'between:-180,180'],
            'is_favorite' => ['sometimes', 'boolean'],
            'details' => ['sometimes', 'nullable', 'array:ride_profile,provider,waypoints,elevation,surface_mix,inferred_surface_m,descent_m,max_grade_pct,avg_grade_pct,warnings'],
            'details.ride_profile' => ['sometimes', Rule::in(['road', 'gravel', 'mtb', 'ebike', 'commuter'])],
            'details.provider' => ['sometimes', 'string', 'max:30'],
            'details.waypoints' => ['sometimes', 'array', 'max:25'],
            'details.waypoints.*' => ['array', 'size:2'],
            'details.waypoints.*.*' => ['numeric', 'between:-180,180'],
            'details.elevation' => ['sometimes', 'array', 'max:400'],
            'details.elevation.*.d' => ['required_with:details.elevation', 'numeric', 'min:0'],
            'details.elevation.*.e' => ['required_with:details.elevation', 'numeric', 'between:-500,9000'],
            'details.surface_mix' => ['sometimes', 'array:paved,gravel,trail,unknown'],
            'details.surface_mix.*' => ['numeric', 'min:0'],
            'details.inferred_surface_m' => ['sometimes', 'numeric', 'min:0'],
            'details.descent_m' => ['sometimes', 'integer', 'min:0', 'max:30000'],
            'details.max_grade_pct' => ['sometimes', 'numeric', 'between:-100,100'],
            'details.avg_grade_pct' => ['sometimes', 'numeric', 'between:-100,100'],
            'details.warnings' => ['sometimes', 'array', 'max:40'],
            'details.warnings.*' => ['string', 'max:160'],
        ]);
    }

    private function validateBikeOwnership(Request $request, ?int $bikeId): void
    {
        if ($bikeId !== null) {
            abort_unless(
                $request->user()->bikes()->whereKey($bikeId)->exists(),
                422,
                'That bike does not belong to this account.',
            );
        }
    }

    private function authorizeOwner(Request $request, Route $route): void
    {
        abort_unless($route->user_id === $request->user()->id, 404);
    }
}
