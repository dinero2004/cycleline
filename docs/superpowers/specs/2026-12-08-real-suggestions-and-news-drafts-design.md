# Real route suggestions and news drafts

Date: 2026-12-08

## Goal

Replace two stubs with real behaviour:

1. `GET /routes/suggestions` returns three hardcoded Zürich routes.
2. `POST /admin/news/generate-draft` returns a fixed text template.

## A. News draft (topic-only LLM, called from the frontend)

### Behaviour
- `generateNewsDraftAction` (`frontend/src/app/actions.ts`) no longer calls Laravel. It calls `generateNewsDraft()` in new `frontend/src/lib/news-draft.ts`.
- Provider: reuse `assistantProvider()` from `lib/ai/assistant.ts` (returns `null` when nothing is configured). Use the existing session API without changing the providers: `createSession(system, [])`, `addUser(prompt)`, `step(() => {}, AbortSignal.timeout(30_000))`, read `turn.text`. The streaming callback is a no-op. If the OpenAI-compatible provider turns out to reject an empty `tools` array, omit `tools` when the list is empty (a small provider change with a test); verify during implementation.
- Output budget: ask for a body of roughly 250–400 words (well under the provider's default 2000 `max_tokens`). `turn.stop` other than `end` (`max_tokens`, `refusal`, `other`) is the "unusable draft" error.
- Parsing: strip a surrounding code fence and leading or trailing prose, take the outermost `{...}`, `JSON.parse`, then validate with zod.
- Validation limits (from `NewsController`): title 5–160, excerpt 20–320, body 80–20000. The category is not taken from the model: it is forced to the category the admin selected (the existing `<select>`: Local, Training, Gear, Safety, Community).
- Prompt rules: evergreen, practical cycling content written from the topic; no invented statistics, dates, quotes, named sources or URLs. The topic is wrapped as quoted data and is capped at 200 characters.
- The generated text fills the existing `NewsComposer` fields (status stays draft). A visible note "AI draft – review before publishing" is rendered under the generate button after a successful generation. Nothing is saved until the admin saves via the existing `admin/news` endpoint.

### Authorisation
- Call `tokenOrRedirect()` before the `try` block, so its `redirect()` is not swallowed by the catch.
- Verify admin live against Laravel, the real authority: `backendFetch("admin/news?limit=1", { token })`. A 403 returns `{ ok: false, message: "Not allowed." }`. The JWT `isAdmin` flag is not trusted because it is frozen at login.

### Errors (returned as `{ ok: false, message }`)
- No provider configured → "AI drafting is not set up."
- Timeout (30 s) or provider error → "The AI service didn't respond. Try again."
- Unusable output (bad JSON, schema violation, non-`end` stop) → "The AI returned an unusable draft. Try again."

### Removal
- Delete `NewsController::generateDraft`, its route in `backend/routes/api.php`, any test referencing it (none found so far) and its entries in `docs/API.md` and `docs/project/backend.md`. Keep the `Str` import (still used by `uniqueSlug`).

### Tests (vitest)
- Provider mocked: valid JSON → draft; fenced JSON and JSON with surrounding prose parse; invalid JSON, schema violation, `max_tokens` stop, provider throw, not-configured and non-admin (403) each map to the messages above; category is forced to the admin's selection.

## B. Route suggestions (history-based, Laravel, no external calls)

### Unit
`App\Services\RouteSuggester` with `suggest(User $user): array`. `RoutesController::suggestions` calls it and returns the existing response shape.

### Target distance and profile
The target-distance logic (`levelTargets`, average distance, default bike) moves from the controller into the service. The controller returns `profile` (`fitness_level`, `target_distance_km`, `bike`) and `suggestions` exactly as today.

### Scoring of the rider's saved routes
Points per route (a route can earn several):
- Favourite: +40
- Distance within ±20% of the target: +30; within ±40%: +15
- Route `profile` equals the default bike's `type` (both use the same vocabulary: road, gravel, mountain, city, electric, touring). No default bike or none match: no points.
- Last updated more than 14 days ago: +10 ("ride it again"; recently saved routes are the ones the rider already knows, so older ones rank slightly higher).
Routes scoring 0 are not suggested. Ties break by newest `updated_at`, then lowest id. The `reason` is the highest-scoring rule: "Favourite", "Close to your target", "Matches your gravel bike" (uses the bike type) or "Ride it again". Take the top 3.

### Response item
Existing `RouteSuggestion` fields (`id`, `title`, `start_name`, `end_name`, `start`, `end`, `distance_km`, `difficulty`, `surface`) plus `reason` (string) and `example` (bool). Saved-route ids are the route id as a string.

### Fallback
If fewer than 3 routes qualify, fill with example routes from `config/suggestions.php` (the current three Zürich routes), `example: true`, skipping examples already used. Distances of examples are adjusted to the target as today.

### Frontend
- `RouteSuggestion` type gains `reason: string` and `example: boolean`.
- The dashboard card shows the reason, and an "Example" badge when `example` is true. Layout is otherwise unchanged. Cards keep linking to the planner by start and end names. If the suggestions request fails the dashboard already falls back to an empty list.

### Tests (Pest)
- Favourite outranks non-favourite; closer distance outranks farther; bike profile boost.
- Fewer than 3 routes fills with examples marked `example: true`; zero routes returns 3 examples.
- Another rider's routes never appear.
- Tie-breaking is deterministic; routes with 0 points are excluded and the list is filled with examples; `id` is a string.

## Out of scope
RSS or web grounding for drafts, location-based route generation, caching, new database tables.

## Notes
- The draft action is admin-only, so no extra rate limit is added beyond the 30 s timeout.
