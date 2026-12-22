<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\SubItem;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Sub-items: a portion of something — a glass out of a bottle, a slice off a cake.
 *
 * `portion_quantity` and `measurement_unit` say how much of the product one
 * portion is, and the unit must be one the product's own unit converts to —
 * directly, or through the product's `unit_conversions`.
 *
 * Changing the portion changes what future sales draw; it does not re-draw what
 * past sales already took.
 *
 * Filters this endpoint understands:
 *
 * - `product_id` — One product.
 * - `product_variant_id` — One variant.
 * - `is_active` — Only active.
 *
 * Relations you may `include()`: `product`, `productVariant`, `media` — a
 * portion with no pictures of its own is shown the product's.
 */
final class SubItemApiHelper extends ApiHelper
{
    private const string PATH = 'sub-items';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<SubItem>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, SubItem::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, SubItem>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, SubItem::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, SubItem>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, SubItem::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(SubItem): mixed  $callback
     * @param  array<string, mixed>|Query  $query
     */
    public function each(callable $callback, array|Query $query = []): void
    {
        $this->lazy($query)->each($callback);
    }

    /**
     * Only what has changed since then — this is how a sync is
     * built. Keep the timestamp of the last run and pass it back.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, SubItem>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * One record by its IMS id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?SubItem
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, SubItem::from(...));
    }

    /**
     * Record a new one.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ?SubItem
    {
        return $this->write('POST', self::PATH, $payload, SubItem::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?SubItem
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, SubItem::from(...));
    }

    /**
     * Withdraw one.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * Every portion of one product.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, SubItem>
     */
    public function forProduct(int|string $productId, array|Query $query = []): Collection
    {
        return $this->all(Query::make($query)->filter('product_id', $productId));
    }
}
