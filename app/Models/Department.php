<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Department extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    public const HIERARCHY_CACHE_KEY = 'departments:hierarchy_map';

    public const HIERARCHY_CACHE_TTL_SECONDS = 3600;

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Department $department) {
            if (empty($department->organization_id)) {
                $department->organization_id = Organization::first()?->id ?? Organization::create(['name' => 'Default Org', 'code' => 'ORG-DEFAULT'])->id;
            }
        });

        static::saved(static fn () => static::clearHierarchyCache());
        static::deleted(static fn () => static::clearHierarchyCache());
        static::restored(static fn () => static::clearHierarchyCache());
    }

    protected $fillable = [
        'organization_id',
        'name',
        'code',
        'parent_id',
        'head_id',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function accessGroups(): BelongsToMany
    {
        return $this->belongsToMany(AccessGroup::class, 'access_group_department');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Department::class, 'parent_id');
    }

    public static function clearHierarchyCache(): void
    {
        try {
            Cache::forget(self::HIERARCHY_CACHE_KEY);
        } catch (\Throwable) {
            // Ignore cache backend errors during invalidation
        }
    }

    /**
     * Load and cache the lightweight department adjacency map.
     * Works identically on both PostgreSQL and SQLite drivers.
     *
     * @return array{parents: array<int, ?int>, children: array<int, array<int, int>>}
     */
    public static function getHierarchyMap(): array
    {
        $loader = static function (): array {
            $parents = [];
            $children = [];

            $rows = static::query()->get(['id', 'parent_id']);
            foreach ($rows as $row) {
                $id = (int) $row->id;
                $parentId = $row->parent_id !== null ? (int) $row->parent_id : null;
                $parents[$id] = $parentId;
                if ($parentId !== null) {
                    $children[$parentId][] = $id;
                }
            }

            return [
                'parents' => $parents,
                'children' => $children,
            ];
        };

        try {
            $cached = Cache::remember(
                self::HIERARCHY_CACHE_KEY,
                self::HIERARCHY_CACHE_TTL_SECONDS,
                $loader
            );

            if (is_array($cached) && isset($cached['parents'], $cached['children'])) {
                return $cached;
            }
        } catch (\Throwable) {
            // Fall through to direct loader if cache store is unavailable
        }

        return $loader();
    }

    /**
     * Retrieve all descendant department IDs for a given department ID using the cached adjacency map.
     *
     * @return array<int, int>
     */
    public static function getDescendantIdsFor(int $departmentId): array
    {
        $childrenMap = static::getHierarchyMap()['children'];
        $descendants = [];
        $visited = [$departmentId => true];
        $queue = $childrenMap[$departmentId] ?? [];

        while (! empty($queue)) {
            $currentId = array_shift($queue);
            if (isset($visited[$currentId])) {
                continue;
            }
            $visited[$currentId] = true;
            $descendants[] = $currentId;

            if (! empty($childrenMap[$currentId])) {
                foreach ($childrenMap[$currentId] as $childId) {
                    if (! isset($visited[$childId])) {
                        $queue[] = $childId;
                    }
                }
            }
        }

        return $descendants;
    }

    /**
     * Retrieve all ancestor department IDs (immediate parent up to root) using the cached adjacency map.
     *
     * @return array<int, int>
     */
    public static function getAncestorIdsFor(int $departmentId): array
    {
        $parentsMap = static::getHierarchyMap()['parents'];
        $ancestorIds = [];
        $visited = [$departmentId => true];
        $curr = $parentsMap[$departmentId] ?? null;

        while ($curr !== null && ! isset($visited[$curr]) && array_key_exists($curr, $parentsMap)) {
            $visited[$curr] = true;
            $ancestorIds[] = $curr;
            $curr = $parentsMap[$curr];
        }

        return $ancestorIds;
    }

    /**
     * Recursively retrieve all descendant IDs (sub-departments).
     * Prevents circular parent-child loops during updates.
     */
    public function getDescendantIds(): array
    {
        if (! $this->id) {
            return [];
        }

        return static::getDescendantIdsFor((int) $this->id);
    }

    /**
     * Retrieve ancestral department IDs (immediate parent up to root).
     *
     * @return array<int, int>
     */
    public function getAncestorIds(): array
    {
        if (! $this->id) {
            return [];
        }

        return static::getAncestorIdsFor((int) $this->id);
    }

    /**
     * Retrieve ancestral chain up to the root department in a single batched query.
     */
    public function getAncestors(): Collection
    {
        $ancestorIds = $this->getAncestorIds();
        if (empty($ancestorIds)) {
            return new Collection();
        }

        $modelsById = static::whereIn('id', $ancestorIds)->get()->keyBy('id');
        $ordered = [];
        foreach ($ancestorIds as $ancestorId) {
            if ($modelsById->has($ancestorId)) {
                $ordered[] = $modelsById->get($ancestorId);
            }
        }

        return new Collection($ordered);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
