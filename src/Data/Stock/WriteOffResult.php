<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Stock;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;

/**
 * What writing stock off did: the batch as it now stands, and the movement
 * that took the stock out of it.
 *
 * The log is the point of the pair. It carries the reason the stock was lost
 * and what it had cost the business, which is the figure a write-off is
 * actually about — the batch alone only says there is less of it.
 */
final readonly class WriteOffResult
{
    use HasRawPayload;

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        /** The batch after the write-off. */
        public readonly ?Inventory $inventory,
        /** The movement it was written off by: the reason, and what it cost. */
        public readonly ?InventoryLog $log,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            inventory: Cast::object($data, 'inventory', Inventory::from(...)),
            log: Cast::object($data, 'log', InventoryLog::from(...)),
            raw: $data,
        );
    }

    /**
     * What the stock written off had cost, where anybody costed it. Null means
     * nobody did — never that it was free.
     */
    public function cost(): ?string
    {
        return $this->log?->cost;
    }
}
