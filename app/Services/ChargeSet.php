<?php

namespace App\Services;

/**
 * What a generated bill consists of, before it becomes an invoice.
 *
 * Carries the unpriced list alongside the lines rather than folding it away,
 * because "the EMR recorded something the price list has never heard of" is a
 * fact the reviewer needs, not an error to swallow.
 */
final class ChargeSet
{
    /**
     * @param  array<int, array{description: string, amount: float, quantity: float, unit_price: float, source_type: string, source_id: int|null, catalog_item_id: int|null}>  $items
     * @param  array<int, array{source_type: string, source_id: int, label: string}>  $unpriced
     */
    public function __construct(
        public readonly array $items = [],
        public readonly array $unpriced = [],
    ) {}

    public function subtotal(): float
    {
        return round(array_sum(array_column($this->items, 'amount')), 2);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function hasUnpriced(): bool
    {
        return $this->unpriced !== [];
    }

    /** Cheap fingerprint, used to tell whether a draft is still current. */
    public function fingerprint(): string
    {
        $parts = array_map(
            fn (array $i) => ($i['source_type'] ?? '?').':'.($i['source_id'] ?? '-').':'.number_format((float) $i['amount'], 2, '.', ''),
            $this->items
        );
        sort($parts);

        return md5(implode('|', $parts).'#'.count($this->unpriced));
    }
}
