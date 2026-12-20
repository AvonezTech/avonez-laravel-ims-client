<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Stock;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Stock\Inventory;
use AvonezImsClient\AvonezImsClient\Data\Stock\InventoryLog;
use AvonezImsClient\AvonezImsClient\Data\Stock\RelocationResult;
use AvonezImsClient\AvonezImsClient\Data\Stock\WriteOffResult;
use AvonezImsClient\AvonezImsClient\Enums\InventoryAction;
use AvonezImsClient\AvonezImsClient\Enums\WastageReason;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Batches: where stock actually lives.
 *
 * A batch is a quantity of one product that arrived together, at one cost,
 * from one supplier, going off on one date. Every batch the branch in scope
 * holds reads here, the empty ones included — a batch that has been sold out
 * of is history worth reading, not a row to hide.
 *
 * Four different things can happen to a batch, and which you want matters:
 *
 * - `adjust()` records a **count**: `quantity` is what is actually there, and
 *   the difference is logged as an adjustment.
 * - `writeOff()` records stock that has **gone**, with the reason and what it
 *   was worth, so the loss reads on a report by reason and in money.
 * - `update()` is a **correction**: it says what the batch should have been
 *   opened with, and stock moves by the difference. A batch opened at 24 that
 *   has had 10 sold out of it and is corrected to 30 is left holding 20.
 * - `relocate()` moves it to another shelf, splitting the batch where only
 *   part of it moves.
 *
 * ```php
 * $batches = AvonezImsClient::forBranch(2)->inventories();
 *
 * // Stock that arrived without a purchase behind it.
 * $batch = $batches->create([
 *     'product_id' => 12,
 *     'initial_quantity' => 24,
 *     'measurement_unit' => 'count-pcs',
 *     'unit_cost' => 42.5,
 *     'cost_currency' => 'USD',
 *     'expires_at' => '2027-06-30',
 * ]);
 *
 * $batches->adjust($batch->id, 22, 'count-pcs', 'Counted on the shelf.');
 * $batches->writeOff($batch->id, 2, WastageReason::Damaged, 'count-pcs');
 * $batches->relocate($batch->id, inventoryLocationId: 9, quantity: 6);
 * ```
 *
 * Opening a batch belongs to a branch, so one must be in scope. Stock that
 * was bought should be entered as a purchase instead, so that what it cost
 * and who it came from are on the record.
 */
final class InventoryApiHelper extends ApiHelper
{
    private const string PATH = 'inventories';

    /**
     * One page of batches.
     *
     * Pass `filter[in_stock]=true` for only those with something left, or
     * `filter[expiring_before]` to find what is about to go off.
     *
     * Filters: `product_id`, `product_variant_id`, `supplier_id`,
     * `inventory_location_id`, `in_stock`, `expired`, `expiring_before`.
     * Relations to `include()`: `product`, `productVariant`, `supplier`,
     * `location`, `inventoryLogs`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Inventory>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Inventory::from(...));
    }

    /**
     * Every batch in one answer.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Inventory>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Inventory::from(...));
    }

    /**
     * Every batch, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Inventory>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Inventory::from(...));
    }

    /**
     * Walk every batch, handing each to the callback.
     *
     * @param  callable(Inventory): mixed  $callback
     * @param  array<string, mixed>|Query  $query
     */
    public function each(callable $callback, array|Query $query = []): void
    {
        $this->lazy($query)->each($callback);
    }

    /**
     * One batch by its id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?Inventory
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Inventory::from(...));
    }

    /**
     * Only the batches still holding something.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Inventory>
     */
    public function inStock(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('in_stock', true));
    }

    /**
     * The batches of one product, oldest expiry first — which is the order
     * IMS itself sells them in.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Inventory>
     */
    public function forProduct(int|string $productId, array|Query $query = []): Collection
    {
        return $this->all(
            Query::make($query)->filter('product_id', $productId)->sort('expires_at'),
        );
    }

    /**
     * The batches going off before a date, soonest first.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Inventory>
     */
    public function expiringBefore(DateTimeInterface|string $date, array|Query $query = []): Paginated
    {
        return $this->list(
            Query::make($query)->filter('expiring_before', $date)->filter('in_stock', true)->sort('expires_at'),
        );
    }

    /**
     * The batches already past their expiry.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Inventory>
     */
    public function expired(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('expired', true));
    }

    /**
     * The batches nobody has put on a shelf yet.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Inventory>
     */
    public function unallocated(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('inventory_location_id', null));
    }

    // -----------------------------------------------------------------
    // The batch's own record
    // -----------------------------------------------------------------

    /**
     * Every movement of a batch, newest first: what it held before, what it
     * holds now, under what action and why.
     *
     * This is the record an integration reconciles against. Do not diff
     * snapshots — read this.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<InventoryLog>
     */
    public function logs(int|string $id, array|Query $query = []): Paginated
    {
        return $this->page(self::PATH.'/'.$this->key($id).'/logs', $query, InventoryLog::from(...));
    }

    /**
     * Every movement of a batch under one action or several.
     *
     * @param  InventoryAction|string|list<InventoryAction|string>  $actions
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<InventoryLog>
     */
    public function logsFor(
        int|string $id,
        InventoryAction|string|array $actions,
        array|Query $query = [],
    ): Paginated {
        return $this->logs($id, Query::make($query)->filter('action', $actions));
    }

    // -----------------------------------------------------------------
    // Writing
    // -----------------------------------------------------------------

    /**
     * Open a batch, for stock that arrived without a purchase behind it — an
     * opening count, a gift, stock taken on from elsewhere.
     *
     * `measurement_unit` is the unit the batch is held in, and every later
     * movement of it converts to that. `unit_cost` is quoted in the same unit
     * unless `cost_measurement_unit` says otherwise. Leave the cost out and
     * the batch is uncosted, which reads as unknown rather than as free.
     *
     * The batch belongs to the branch in scope, so one is required.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ?Inventory
    {
        return $this->write('POST', self::PATH, $payload, Inventory::from(...));
    }

    /**
     * Correct a batch: say what it should have been opened with.
     *
     * This is not a movement. What is in stock moves by the difference, under
     * `adjustment`. To record stock that has gone use `writeOff()`; to record
     * a count use `adjust()`.
     *
     * Sending `measurement_unit` changes the unit the batch is held in, and
     * is refused where the new unit cannot measure what the old one did.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?Inventory
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, Inventory::from(...));
    }

    /**
     * Delete a batch outright.
     *
     * Refused while it still holds stock, and refused once anything has been
     * sold out of it: a batch with a history is the record of that history.
     * Write the stock off instead.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * Record a count of one batch: `quantity` is what is actually there, and
     * the difference is logged as an adjustment.
     *
     * Send it in any unit that converts to the batch's. For a count across
     * many batches at once, use the stock take helper instead.
     */
    public function adjust(
        int|string $id,
        int|float|string $quantity,
        ?string $measurementUnit = null,
        ?string $note = null,
    ): ?Inventory {
        return $this->write(
            'POST',
            self::PATH.'/'.$this->key($id).'/adjust',
            array_filter([
                'quantity' => $quantity,
                'measurement_unit' => $measurementUnit,
                'note' => $note,
            ], static fn (mixed $value): bool => $value !== null),
            Inventory::from(...),
        );
    }

    /**
     * Record stock that has gone and is not coming back.
     *
     * It leaves the batch under `wastage`, and the log keeps the reason and
     * what it was worth — so the loss reads on a report by reason and in
     * money, rather than as a quantity that simply fell.
     */
    public function writeOff(
        int|string $id,
        int|float|string $quantity,
        WastageReason|string $reason,
        ?string $measurementUnit = null,
        ?string $note = null,
    ): ?WriteOffResult {
        return $this->write(
            'POST',
            self::PATH.'/'.$this->key($id).'/write-off',
            array_filter([
                'quantity' => $quantity,
                'reason' => $reason instanceof WastageReason ? $reason->value : $reason,
                'measurement_unit' => $measurementUnit,
                'note' => $note,
            ], static fn (mixed $value): bool => $value !== null),
            WriteOffResult::from(...),
        );
    }

    /**
     * Move a batch to another shelf.
     *
     * The whole batch simply changes shelf. Part of a batch splits off a new
     * batch at the destination for the quantity moved, carrying the same
     * product, supplier, cost and expiry, so each shelf's figure stays true.
     * The answer says which happened.
     *
     * Pass `inventoryLocationId: null` to take it off a shelf altogether.
     */
    public function relocate(
        int|string $id,
        int|string|null $inventoryLocationId,
        int|float|string|null $quantity = null,
        ?string $measurementUnit = null,
    ): ?RelocationResult {
        $payload = ['inventory_location_id' => $inventoryLocationId];

        if ($quantity !== null) {
            $payload['quantity'] = $quantity;
        }

        if ($measurementUnit !== null) {
            $payload['measurement_unit'] = $measurementUnit;
        }

        return $this->write(
            'POST',
            self::PATH.'/'.$this->key($id).'/relocate',
            $payload,
            RelocationResult::from(...),
        );
    }
}
