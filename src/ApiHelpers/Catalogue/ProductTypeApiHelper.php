<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\ProductType;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Product types: what kind of thing a product is, and so what IMS may do with it.
 *
 * `is_stockable` is the one that matters most. Turning it off for a type whose
 * products already hold stock does not remove that stock; it stops new sales
 * from moving any.
 *
 * Filters this endpoint understands:
 *
 * - `is_stockable` — Whether stock is kept for it at all.
 * - `is_manufacturable` — Whether it can be made from a recipe.
 * - `is_perishable` — Whether its batches expire.
 * - `is_active` — Only active, or only withdrawn.
 *
 * Relation you may `include()`: `media`.
 */
final class ProductTypeApiHelper extends ApiHelper
{
    private const string PATH = 'product-types';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<ProductType>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, ProductType::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, ProductType>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, ProductType::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, ProductType>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, ProductType::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(ProductType): mixed  $callback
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
     * @return LazyCollection<int, ProductType>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * Partial match on the name.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<ProductType>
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
    public function find(int|string $id, array|Query $query = []): ?ProductType
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, ProductType::from(...));
    }

    /**
     * One record by the id your own system knows it by, which IMS
     * addresses as `ext:` and your id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?ProductType
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, ProductType::from(...));
    }

    /**
     * Record a new one.
     *
     * Sending an `external_id` this business already has amends that
     * record instead of creating a second one, and IMS answers 200
     * rather than 201 — so a sync can be run twice without making
     * duplicates.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ?ProductType
    {
        return $this->write('POST', self::PATH, $payload, ProductType::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?ProductType
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, ProductType::from(...));
    }

    /**
     * Withdraw one.
     *
     * Soft: the row stays, so history pointing at it still reads, and
     * `restore()` brings it back.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * Bring a withdrawn one back.
     */
    public function restore(int|string $id): ?ProductType
    {
        return $this->write('POST', self::PATH.'/'.$this->key($id).'/restore', [], ProductType::from(...));
    }
}
