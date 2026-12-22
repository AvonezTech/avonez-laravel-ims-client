<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\Bundle;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Bundles: several things sold together at one price.
 *
 * A bundle priced in a currency can be sold in that currency and no other:
 * selling one with no price in the sale's currency is refused, because there is
 * nothing to share out between its components.
 *
 * Selling a bundle records one line per component, grouped by a `bundle_key`.
 *
 * Filters this endpoint understands:
 *
 * - `is_active` — Only active.
 *
 * Relations you may `include()`: `items.product`, `items.productVariant`,
 * `media`.
 */
final class BundleApiHelper extends ApiHelper
{
    private const string PATH = 'bundles';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Bundle>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Bundle::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Bundle>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Bundle::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Bundle>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Bundle::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(Bundle): mixed  $callback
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
     * @return LazyCollection<int, Bundle>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * Partial match on the name.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Bundle>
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
    public function find(int|string $id, array|Query $query = []): ?Bundle
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Bundle::from(...));
    }

    /**
     * One record by the id your own system knows it by, which IMS
     * addresses as `ext:` and your id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?Bundle
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, Bundle::from(...));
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
    public function create(array $payload): ?Bundle
    {
        return $this->write('POST', self::PATH, $payload, Bundle::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * Sending `items` replaces the whole contents. Changing a bundle
     * does not change what has already been sold.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?Bundle
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, Bundle::from(...));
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
    public function restore(int|string $id): ?Bundle
    {
        return $this->write('POST', self::PATH.'/'.$this->key($id).'/restore', [], Bundle::from(...));
    }
}
