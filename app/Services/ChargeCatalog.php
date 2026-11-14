<?php

namespace App\Services;

use App\Models\ServiceCatalog;
use Illuminate\Support\Collection;

/**
 * Answers "what does this cost" in exactly one place.
 *
 * Before this existed, nothing in the application could price anything. The
 * only rates in the repository were a hardcoded array inside the seeder, so the
 * create-invoice form asked a human to remember a number, and there was no way
 * to look one up.
 *
 * Resolution order for a department-specific rate is deliberate: the named
 * department's row wins, and the catch-all row (department = '') is the
 * fallback. That lets a hospital charge Internal Medicine differently from
 * Surgery without needing a row for every department on earth.
 *
 * A miss returns null rather than 0.00. That distinction is the whole point: a
 * charge nobody priced must surface as "this needs a price", never as a
 * silently free line item.
 */
class ChargeCatalog
{
    /**
     * Memoised per request only. Deliberately not cached across requests: the
     * table is small, one indexed query per request is nothing, and a
     * cross-request cache would let a price edit go unnoticed.
     *
     * @var Collection<int, ServiceCatalog>|null
     */
    private static ?Collection $memo = null;

    /**
     * Resolve a catalog row.
     *
     * @param  string  $category  one of ServiceCatalog::CATEGORIES
     * @param  string|null  $code  exact item code, when the caller has one
     * @param  string|null  $department  department name, or null for catch-all only
     */
    public function find(string $category, ?string $code = null, ?string $department = null): ?ServiceCatalog
    {
        $candidates = $this->rows()
            ->where('category', $category)
            ->when(
                $code !== null,
                fn (Collection $q) => $q->filter(fn (ServiceCatalog $row) => strcasecmp((string) $row->code, $code) === 0)
            )
            ->values();

        if ($candidates->isEmpty()) {
            return null;
        }

        if ($department !== null && $department !== '') {
            $exact = $candidates->first(fn (ServiceCatalog $row) => $row->department === $department);

            if ($exact) {
                return $exact;
            }
        }

        return $candidates->first(
            fn (ServiceCatalog $row) => $row->department === ServiceCatalog::GENERIC_DEPARTMENT
        );
    }

    /** Price for a department-scoped item, or null when nothing is priced. */
    public function priceFor(string $category, ?string $code = null, ?string $department = null): ?float
    {
        $row = $this->find($category, $code, $department);

        return $row ? (float) $row->price : null;
    }

    public function dailyRoomRate(?string $department = null): ?ServiceCatalog
    {
        return $this->find(ServiceCatalog::CATEGORY_ROOM, null, $department);
    }

    public function professionalFee(?string $department = null): ?ServiceCatalog
    {
        return $this->find(ServiceCatalog::CATEGORY_PROFESSIONAL, null, $department);
    }

    /**
     * Price an item by its free-text name, as the EMR records it.
     *
     * Lab `test_type` and prescription `medication` are free-text strings with
     * no foreign key to anything, so matching is by name. Shorter names are
     * tried first so "CBC" cannot be shadowed by "CBC with differential".
     */
    public function findByName(string $category, string $name): ?ServiceCatalog
    {
        $needle = trim((string) preg_replace('/\s+/', ' ', $name));

        if ($needle === '') {
            return null;
        }

        $candidates = $this->rows()
            ->where('category', $category)
            ->sortBy(fn (ServiceCatalog $row) => strlen((string) $row->name));

        foreach ($candidates as $row) {
            if (strcasecmp(trim((string) $row->name), $needle) === 0) {
                return $row;
            }
        }

        // "Losartan 50mg" against "Losartan 50 mg": tolerate spacing.
        $loose = fn (string $value) => strtolower((string) preg_replace('/[^a-z0-9]/', '', $value));

        foreach ($candidates as $row) {
            if ($loose((string) $row->name) === $loose($needle)) {
                return $row;
            }
        }

        return null;
    }

    /** @return Collection<int, ServiceCatalog> */
    public function rows(): Collection
    {
        if (self::$memo === null) {
            self::$memo = ServiceCatalog::query()
                ->active()
                ->orderBy('category')
                ->orderByDesc('sort')
                ->orderBy('id')
                ->get();
        }

        return self::$memo;
    }

    /** Forget the memoised price list. Call after anything writes the catalog. */
    public static function flush(): void
    {
        self::$memo = null;
    }
}
