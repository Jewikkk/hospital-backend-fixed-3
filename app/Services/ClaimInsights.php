<?php

namespace App\Services;

use App\Models\Claim;
use App\Models\ClaimDocument;

/**
 * Real aggregates for the claims list pages.
 *
 * The analytics cards on the pending, approved and rejected pages were
 * hardcoded markup: fixed counts, fixed peso totals, fixed percentages and a
 * fixed "12.6 days" average, none of it connected to the claims table. They
 * showed the same plausible-looking numbers whatever the database contained.
 *
 * These helpers read the claims that are actually in the matched status set,
 * so the cards are either true or empty.
 */
class ClaimInsights
{
    /**
     * Statuses that represent a claim still working its way through.
     */
    public const PENDING_STATUSES = ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'];

    /**
     * How long each claim has been sitting in its current bucket.
     *
     * @return array<int, array{label: string, count: int, pct: float, width: float, danger: bool}>
     */
    public static function agingBuckets(array $statuses = self::PENDING_STATUSES): array
    {
        $buckets = [
            ['label' => '0 - 7 Days', 'min' => 0, 'max' => 7, 'danger' => false],
            ['label' => '8 - 15 Days', 'min' => 8, 'max' => 15, 'danger' => false],
            ['label' => '16 - 30 Days', 'min' => 16, 'max' => 30, 'danger' => false],
            ['label' => '31 - 60 Days', 'min' => 31, 'max' => 60, 'danger' => false],
            ['label' => 'Over 60 Days', 'min' => 61, 'max' => PHP_INT_MAX, 'danger' => true],
        ];

        $ages = self::claims($statuses)->get()->map(fn (Claim $c) => $c->pendingDays())->all();
        $total = count($ages);

        $counts = array_map(
            fn (array $b) => count(array_filter($ages, fn ($age) => $age >= $b['min'] && $age <= $b['max'])),
            $buckets
        );
        // Bars are scaled against the fullest bucket, not the total, so the
        // distribution stays readable when one bucket dominates.
        $largest = max([1, ...$counts]);

        return array_map(function (array $bucket, int $count) use ($total, $largest) {
            return [
                'label' => $bucket['label'],
                'count' => $count,
                'pct' => $total > 0 ? round($count / $total * 100, 1) : 0.0,
                'width' => round($count / $largest * 100, 1),
                'danger' => $bucket['danger'],
            ];
        }, $buckets, $counts);
    }

    /**
     * Mean time a claim has been pending, in one decimal place.
     */
    public static function averageDaysPending(array $statuses = self::PENDING_STATUSES): ?float
    {
        $claims = self::claims($statuses)->get();

        return $claims->isEmpty()
            ? null
            : round($claims->avg(fn (Claim $c) => $c->pendingDays()), 1);
    }

    /**
     * Claims grouped by one column, largest first, with a percentage share.
     *
     * Everything past the first five groups is folded into "Others" so the
     * card keeps a fixed height. A group with no claims is left out entirely
     * rather than rendered as a zero-width bar.
     *
     * @return array<int, array{label: string, count: int, total: float, pct: float, width: float}>
     */
    public static function groupTotals(string $column, array $statuses, string $sumColumn = 'amount_claimed', int $take = 5): array
    {
        $rows = self::claims($statuses)
            ->get([$column, $sumColumn]);

        $grouped = $rows
            ->groupBy(fn (Claim $c) => trim((string) ($c->{$column})) ?: 'Unspecified')
            ->map(fn ($group, $label) => [
                'label' => (string) $label,
                'count' => $group->count(),
                'total' => round((float) $group->sum($sumColumn), 2),
            ])
            // Label is the tie-break so two groups with the same total always
            // come back in the same order.
            ->sortBy([['total', 'desc'], ['label', 'asc']])
            ->values();

        $head = $grouped->take($take)->all();
        $tail = $grouped->slice($take);

        if ($tail->isNotEmpty()) {
            $head[] = [
                'label' => 'Others ('.$tail->count().')',
                'count' => $tail->sum('count'),
                'total' => round((float) $tail->sum('total'), 2),
            ];
        }

        if ($head === []) {
            return [];
        }

        $largest = max(array_column($head, 'total')) ?: 1;
        $grand = array_sum(array_column($head, 'total')) ?: 1;

        return array_map(fn (array $row) => $row + [
            'pct' => round($row['total'] / $grand * 100, 1),
            'width' => round($row['total'] / $largest * 100, 1),
        ], $head);
    }

    /**
     * Claims grouped by a column, counted rather than summed.
     *
     * @return array<int, array{label: string, count: int, pct: float}>
     */
    public static function groupCounts(string $column, array $statuses, int $take = 5): array
    {
        $rows = self::claims($statuses)
            ->get([$column]);

        $grouped = $rows
            ->groupBy(fn (Claim $c) => trim((string) ($c->{$column})) ?: 'Unspecified')
            ->map(fn ($group, $label) => [
                'label' => (string) $label,
                'count' => $group->count(),
            ])
            ->sortBy([['count', 'desc'], ['label', 'asc']])
            ->values();

        $head = $grouped->take($take)->all();
        $tail = $grouped->slice($take);

        if ($tail->isNotEmpty()) {
            $head[] = ['label' => 'Others ('.$tail->count().')', 'count' => $tail->sum('count')];
        }

        $total = array_sum(array_column($head, 'count'));

        return array_map(fn (array $row) => $row + [
            'pct' => $total > 0 ? round($row['count'] / $total * 100, 1) : 0.0,
        ], $head);
    }

    private static function claims(array $statuses)
    {
        return Claim::whereIn('status', $statuses);
    }

    /**
     * How many claims in this set are still waiting on a document.
     *
     * Replaces a hardcoded per-document checklist that claimed the same
     * documents were Submitted on one page and Missing on another, for every
     * claim on the page, regardless of what was actually uploaded.
     *
     * @return array{with_unverified: int, total: int, verified_documents: int, missing_documents: int}
     */
    public static function documentHealth(array $statuses): array
    {
        $claimIds = self::claims($statuses)->pluck('id');
        $total = $claimIds->count();

        if ($total === 0) {
            return ['with_unverified' => 0, 'total' => 0, 'verified_documents' => 0, 'missing_documents' => 0];
        }

        $unverifiedPerClaim = ClaimDocument::whereIn('claim_id', $claimIds)
            ->where('status', '!=', 'Verified')
            ->select('claim_id')
            ->distinct()
            ->count('claim_id');

        return [
            'with_unverified' => $unverifiedPerClaim,
            'total' => $total,
            'verified_documents' => ClaimDocument::whereIn('claim_id', $claimIds)->where('status', 'Verified')->count(),
            // A claim with nothing on file is as much of a blocker as one
            // with a document still in review.
            'missing_documents' => $total - $unverifiedPerClaim,
        ];
    }
}
