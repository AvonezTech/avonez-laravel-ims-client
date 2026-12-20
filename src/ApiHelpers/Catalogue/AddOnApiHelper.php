<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\AddOn;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Add-ons: the optional extras a customer may have with something.
 *
 * Three things an integration has to know:
 *
 * 1. **An add-on is written once and offered many times.** Send `products`
 *    and `product_variants` to say where it is offered; nothing is copied onto
 *    them, so correcting the price here corrects it everywhere. The pivot is
 *    the same from either end, so a catalogue sync may write it from the
 *    add-on or from the product — `products()->update()` takes `add_ons` too.
 * 2. **A variant inherits its product's add-ons.** A variant of a product
 *    listed in `products` is offered the add-on without appearing in
 *    `product_variants`. List a variant there only for an extra that belongs
 *    to that variant alone: the two add up, they do not override. What a
 *    variant actually offers is `effectiveAddOns` on the variant itself.
 * 3. **It holds no stock, and it is priced per currency.** An add-on with no
 *    price in the currency of a sale is not offered in that currency. An
 *    extra that genuinely comes out of the stockroom is a sub-item or a
 *    bundle, not an add-on.
 *
 * ```php
 * $cheese = Ims::addOns()->create([
 *     'name' => 'Extra cheese',
 *     'sales_price' => [[
 *         'amount' => 50,
 *         'currency' => 'NPR',
 *         'quantity' => 1,
 *         'measurement_unit' => 'count-pcs',
 *     ]],
 *     'products' => [11],
 *     'external_id' => 'SHOP-ADDON-2',
 * ]);
 * ```
 *
 * Filters this endpoint understands:
 *
 * - `is_active` — Only the offered, or only the withdrawn.
 * - `name` — An exact name.
 * - `external_id` — The id your own system knows it by.
 *
 * Includes: `products`, `productVariants`.
 */
final class AddOnApiHelper extends ApiHelper
{
    private const string PATH = 'add-ons';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<AddOn>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, AddOn::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for anything
     * that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, AddOn>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, AddOn::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, AddOn>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, AddOn::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the callback.
     *
     * @param  callable(AddOn): mixed  $callback
     * @param  array<string, mixed>|Query  $query
     */
    public function each(callable $callback, array|Query $query = []): void
    {
        $this->lazy($query)->each($callback);
    }

    /**
     * Only what has changed since then — this is how a sync is built. Keep the
     * timestamp of the last run and pass it back.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, AddOn>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * Partial match on the name or the notes.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<AddOn>
     */
    public function search(string $term, array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->search($term));
    }

    /**
     * One record by its IMS id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?AddOn
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, AddOn::from(...));
    }

    /**
     * One record by the id your own system knows it by, which IMS addresses as
     * `ext:` and your id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?AddOn
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, AddOn::from(...));
    }

    /**
     * Record a new one.
     *
     * Sending an `external_id` this business already has amends that record
     * instead of creating a second one, and IMS answers 200 rather than 201 —
     * so a sync can be run twice without making duplicates.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ?AddOn
    {
        return $this->write('POST', self::PATH, $payload, AddOn::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed — but sending
     * `products` or `product_variants` replaces where it is offered with
     * exactly the list you send, so leave them off to keep what is there.
     *
     * A change here does not re-price anything already sold.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?AddOn
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, AddOn::from(...));
    }

    /**
     * Stop offering one.
     *
     * Soft: it is taken off the menu while everything already sold with it
     * still reads, and `restore()` brings it back.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * Offer a withdrawn one again — on everything it was attached to, because
     * withdrawing one never detached it.
     */
    public function restore(int|string $id): ?AddOn
    {
        return $this->write('POST', self::PATH.'/'.$this->key($id).'/restore', [], AddOn::from(...));
    }
}
