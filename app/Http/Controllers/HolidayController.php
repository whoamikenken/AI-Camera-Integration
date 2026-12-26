<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class HolidayController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        $query = Holiday::with('organization');

        $this->scopeQueryToTenantOrGlobal($query, $request);

        if ($request->filled('year')) {
            $year = (int) $request->query('year');
            $query->where(function ($q) use ($year) {
                $q->whereYear('date', $year)
                  ->orWhere('is_recurring', true);
            });
        }

        if ($request->filled('month')) {
            $month = (int) $request->query('month');
            $query->where(function ($q) use ($month) {
                $q->whereMonth('date', $month);
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }

        if ($request->filled('search')) {
            $search = $request->query('search');
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('name', $like, "%{$search}%");
        }

        return response()->json($query->orderBy('date')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => 'nullable|exists:organizations,id',
            'name' => 'required|string|max:128',
            'date' => 'required|date',
            'type' => 'nullable|string|in:public,company,optional',
            'is_recurring' => 'nullable|boolean',
            'applies_to' => 'nullable|array',
        ]);

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (! empty($validated['organization_id']) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json(['message' => 'Unauthorized to create holidays in another organization.'], 403);
            }
            $validated['organization_id'] = (int) $user->organization_id;
        }

        if (empty($validated['type'])) {
            $validated['type'] = 'public';
        }

        $holiday = Holiday::create($validated);

        $year = \Carbon\Carbon::parse($holiday->date)->year;
        $this->forgetHolidayCache($year, (bool) $holiday->is_recurring);

        return response()->json([
            'message' => 'Holiday created successfully.',
            'data' => $holiday,
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $holiday = Holiday::with('organization')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $holiday->organization_id, true)) {
            return response()->json(['message' => 'Unauthorized access to holiday outside your organization.'], 403);
        }

        return response()->json(['data' => $holiday]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $holiday = Holiday::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $holiday->organization_id)) {
            return response()->json(['message' => 'Unauthorized to update holiday outside your organization.'], 403);
        }

        $validated = $request->validate([
            'organization_id' => 'nullable|exists:organizations,id',
            'name' => 'sometimes|required|string|max:128',
            'date' => 'sometimes|required|date',
            'type' => 'nullable|string|in:public,company,optional',
            'is_recurring' => 'nullable|boolean',
            'applies_to' => 'nullable|array',
        ]);

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (array_key_exists('organization_id', $validated) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json(['message' => 'Unauthorized to move holiday to another organization.'], 403);
            }
            unset($validated['organization_id']);
        }

        $year = \Carbon\Carbon::parse($holiday->date)->year;
        $wasRecurring = (bool) $holiday->is_recurring;
        $holiday->update($validated);
        $newYear = \Carbon\Carbon::parse($holiday->date)->year;
        $isRecurring = $wasRecurring || (bool) $holiday->is_recurring;
        $this->forgetHolidayCache($year, $isRecurring);
        if ($newYear !== $year) {
            $this->forgetHolidayCache($newYear, $isRecurring);
        }

        return response()->json([
            'message' => 'Holiday updated successfully.',
            'data' => $holiday,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $holiday = Holiday::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $holiday->organization_id)) {
            return response()->json(['message' => 'Unauthorized to delete holiday outside your organization.'], 403);
        }

        $year = \Carbon\Carbon::parse($holiday->date)->year;
        $isRecurring = (bool) $holiday->is_recurring;
        $holiday->delete();
        $this->forgetHolidayCache($year, $isRecurring);

        return response()->json([
            'message' => 'Holiday deleted successfully.',
        ]);
    }

    public function syncPublic(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => 'nullable|integer|min:2000|max:2100',
            'organization_id' => 'nullable|exists:organizations,id',
        ]);

        $year = (int) ($validated['year'] ?? now()->year);
        $country = 'PH';
        $user = $request->user();
        $organizationId = $validated['organization_id'] ?? $user?->organization_id;
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            $organizationId = (int) $user->organization_id;
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->get("https://date.nager.at/api/v3/PublicHolidays/{$year}/{$country}");
        } catch (\Throwable $e) {
            Log::warning('Failed to reach public holiday API', [
                'year' => $year,
                'country' => $country,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Unable to reach the Philippine public holiday service. Please try again later.',
            ], 502);
        }

        if (!$response->successful() || !is_array($response->json())) {
            Log::warning('Public holiday API returned invalid response', [
                'year' => $year,
                'country' => $country,
                'status' => $response->status(),
            ]);

            return response()->json([
                'message' => "Failed to retrieve Philippine public holidays for {$year} (HTTP {$response->status()}).",
            ], 502);
        }

        $items = $response->json();

        // Build lookup sets of existing dates for this organization (or global NULL), excluding other tenants
        $existingQuery = Holiday::query();
        if ($organizationId !== null) {
            $existingQuery->where(function ($q) use ($organizationId) {
                $q->where('organization_id', $organizationId)
                  ->orWhereNull('organization_id');
            });
        } else {
            $existingQuery->whereNull('organization_id');
        }

        $existingHolidays = $existingQuery->get(['id', 'date', 'is_recurring']);
        $existingDates = [];
        $existingRecurringMonthDays = [];

        foreach ($existingHolidays as $existing) {
            $rawDate = $existing->date instanceof Carbon
                ? $existing->date->copy()->timezone(config('app.timezone'))->format('Y-m-d')
                : Carbon::parse($existing->date)->format('Y-m-d');

            $existingDates[$rawDate] = true;
            if ($existing->is_recurring) {
                $existingRecurringMonthDays[substr($rawDate, 5)] = true;
            }
        }

        $added = [];
        $skipped = 0;

        foreach ($items as $item) {
            $rawDate = $item['date'] ?? null;
            $name = trim((string) ($item['name'] ?? $item['localName'] ?? ''));

            if (empty($rawDate) || $name === '') {
                $skipped++;
                continue;
            }

            try {
                $dateStr = Carbon::createFromFormat('Y-m-d', substr($rawDate, 0, 10))->format('Y-m-d');
            } catch (\Throwable $e) {
                $skipped++;
                continue;
            }

            $monthDay = substr($dateStr, 5);
            if (isset($existingDates[$dateStr]) || isset($existingRecurringMonthDays[$monthDay])) {
                $skipped++;
                continue;
            }

            $holiday = Holiday::create([
                'organization_id' => $organizationId,
                'name' => Str::limit($name, 128, ''),
                'date' => $dateStr,
                'type' => 'public',
                'is_recurring' => (bool) ($item['fixed'] ?? false),
            ]);

            $existingDates[$dateStr] = true;
            if ($holiday->is_recurring) {
                $existingRecurringMonthDays[$monthDay] = true;
            }

            $added[] = $holiday;
        }

        $this->forgetHolidayCache($year, collect($added)->contains(fn ($h) => (bool) $h->is_recurring));

        $addedCount = count($added);
        $message = $addedCount > 0
            ? "Added {$addedCount} Philippine public holiday(s) for {$year}" . ($skipped > 0 ? " ({$skipped} skipped as existing)." : '.')
            : "No new Philippine public holidays to add for {$year} ({$skipped} already exist).";

        return response()->json([
            'message' => $message,
            'year' => $year,
            'country' => $country,
            'added' => $addedCount,
            'skipped' => $skipped,
            'holidays' => $added,
        ]);
    }

    private function forgetHolidayCache(int $year, bool $isRecurring = false): void
    {
        $years = [$year];
        if ($isRecurring) {
            $years[] = now()->year;
            $years[] = now()->year + 1;
        }
        foreach (array_unique($years) as $y) {
            Cache::forget("holidays_{$y}");
            Cache::forget("holiday_ids_{$y}");
        }
    }
}
