<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\RecipeLine;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Recipes: what something is made of, a line at a time.
 *
 * A recipe is what lets a sale go through on stock that is not there: what the
 * batches cannot cover is made from the recipe where there is one, and admitted
 * as unaccounted stock where there is not.
 *
 * Changing a recipe changes what is made from now on. Nothing already made is
 * re-costed.
 *
 * Filters this endpoint understands:
 *
 * - `product_id` — What this product is made of.
 * - `product_variant_id` — A variant's own recipe.
 * - `component_product_id` — Everything this product is a component of.
 * - `is_active` — Only the lines in use, or only the paused ones.
 *
 * A line is paused by sending `is_active: false`: it stays on the recipe and
 * is skipped when the product is made, which is how a component is taken out
 * of use without losing what it was.
 *
 * Relations you may `include()`: `componentProduct`, `componentProductVariant`.
 */
final class RecipeApiHelper extends ApiHelper
{
    private const string PATH = 'recipes';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<RecipeLine>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, RecipeLine::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, RecipeLine>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, RecipeLine::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, RecipeLine>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, RecipeLine::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(RecipeLine): mixed  $callback
     * @param  array<string, mixed>|Query  $query
     */
    public function each(callable $callback, array|Query $query = []): void
    {
        $this->lazy($query)->each($callback);
    }

    /**
     * One record by its IMS id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?RecipeLine
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, RecipeLine::from(...));
    }

    /**
     * Record a new one.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ?RecipeLine
    {
        return $this->write('POST', self::PATH, $payload, RecipeLine::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?RecipeLine
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, RecipeLine::from(...));
    }

    /**
     * Withdraw one.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * What one product is made of.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, RecipeLine>
     */
    public function forProduct(int|string $productId, array|Query $query = []): Collection
    {
        return $this->all(Query::make($query)->filter('product_id', $productId));
    }

    /**
     * Everything one product is a component of.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, RecipeLine>
     */
    public function usedIn(int|string $componentProductId, array|Query $query = []): Collection
    {
        return $this->all(Query::make($query)->filter('component_product_id', $componentProductId));
    }
}
