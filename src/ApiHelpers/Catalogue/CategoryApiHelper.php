<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\Category;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Categories, nestable one inside another.
 *
 * A category is one of the levels a charge, tax or discount can be attached
 * to: attach one there and every product filed under the category carries it.
 *
 * ```php
 * $beverages = AvonezImsClient::categories()->create([
 *     'name' => 'Beverages',
 *     'external_id' => 'SHOP-CAT-9',
 * ]);
 *
 * $softDrinks = AvonezImsClient::categories()->list(
 *     Query::make()->filter('parent_category_id', $beverages->id)
 * );
 *
 * // The top level only: IMS reads a null filter as the literal null.
 * $roots = AvonezImsClient::categories()->list(
 *     Query::make()->filter('parent_category_id', null)
 * );
 * ```
 *
 * Filters this endpoint understands:
 *
 * - `parent_category_id` — Only the children of one category. Pass null for the top level.
 * - `is_active` — Only active, or only withdrawn.
 * - `external_id` — The id your own system knows it by.
 *
 * Relations you may `include()`: `parentCategory`, `subCategories`, `media`.
 */
final class CategoryApiHelper extends ApiHelper
{
    private const string PATH = 'categories';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Category>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Category::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Category>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Category::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Category>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Category::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(Category): mixed  $callback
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
     * @return LazyCollection<int, Category>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * Partial match on the name.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Category>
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
    public function find(int|string $id, array|Query $query = []): ?Category
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Category::from(...));
    }

    /**
     * One record by the id your own system knows it by, which IMS
     * addresses as `ext:` and your id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?Category
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, Category::from(...));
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
    public function create(array $payload): ?Category
    {
        return $this->write('POST', self::PATH, $payload, Category::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?Category
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, Category::from(...));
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
    public function restore(int|string $id): ?Category
    {
        return $this->write('POST', self::PATH.'/'.$this->key($id).'/restore', [], Category::from(...));
    }
}
