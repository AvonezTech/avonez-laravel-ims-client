<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\Brand;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Brands.
 *
 * A brand is one of the levels a tax, charge or discount can be attached to,
 * so withdrawing one leaves the products of that brand reading as they were.
 *
 * Filters this endpoint understands:
 *
 * - `is_active` — Only active, or only withdrawn.
 * - `external_id` — The id your own system knows it by.
 *
 * Relation you may `include()`: `media` — the brand's mark.
 */
final class BrandApiHelper extends ApiHelper
{
    private const string PATH = 'brands';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Brand>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Brand::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Brand>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Brand::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Brand>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Brand::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(Brand): mixed  $callback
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
     * @return LazyCollection<int, Brand>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * Partial match on the name.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Brand>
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
    public function find(int|string $id, array|Query $query = []): ?Brand
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Brand::from(...));
    }

    /**
     * One record by the id your own system knows it by, which IMS
     * addresses as `ext:` and your id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?Brand
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, Brand::from(...));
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
    public function create(array $payload): ?Brand
    {
        return $this->write('POST', self::PATH, $payload, Brand::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?Brand
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, Brand::from(...));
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
    public function restore(int|string $id): ?Brand
    {
        return $this->write('POST', self::PATH.'/'.$this->key($id).'/restore', [], Brand::from(...));
    }
}
