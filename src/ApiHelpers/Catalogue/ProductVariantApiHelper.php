<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\ProductVariant;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Variants: the versions a product sells in.
 *
 * Where a product has variants, stock is kept against the variant rather than
 * against the product, because that is what is on the shelf. The product must
 * be marked `has_variants` before a variant may be created against it.
 *
 * Leave `sales_price` off for a variant that sells at its product's price;
 * `inherits_sales_price` on the answer tells you which it is, and
 * `effective_sales_price` is what it actually sells at either way.
 *
 * Filters this endpoint understands:
 *
 * - `product_id` — Only one product's variants.
 * - `barcode` — Exact match — how a scanner finds a variant.
 * - `sku` — Exact match.
 * - `is_active` — Only active, or only withdrawn.
 * - `external_id` — The id your own system knows it by.
 *
 * Relations you may `include()`: `product`, `media` — a variant with no files
 * of its own is shown the product's.
 */
final class ProductVariantApiHelper extends ApiHelper
{
    private const string PATH = 'product-variants';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<ProductVariant>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, ProductVariant::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, ProductVariant>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, ProductVariant::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, ProductVariant>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, ProductVariant::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(ProductVariant): mixed  $callback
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
     * @return LazyCollection<int, ProductVariant>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * Partial match on name, SKU or barcode.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<ProductVariant>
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
    public function find(int|string $id, array|Query $query = []): ?ProductVariant
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, ProductVariant::from(...));
    }

    /**
     * One record by the id your own system knows it by, which IMS
     * addresses as `ext:` and your id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?ProductVariant
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, ProductVariant::from(...));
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
    public function create(array $payload): ?ProductVariant
    {
        return $this->write('POST', self::PATH, $payload, ProductVariant::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?ProductVariant
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, ProductVariant::from(...));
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
    public function restore(int|string $id): ?ProductVariant
    {
        return $this->write('POST', self::PATH.'/'.$this->key($id).'/restore', [], ProductVariant::from(...));
    }

    /**
     * The variant a scanner just read.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByBarcode(string $barcode, array|Query $query = []): ?ProductVariant
    {
        return $this->list(Query::make($query)->filter('barcode', $barcode)->perPage(1))->first();
    }

    /**
     * Every variant of one product.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, ProductVariant>
     */
    public function forProduct(int|string $productId, array|Query $query = []): Collection
    {
        return $this->all(Query::make($query)->filter('product_id', $productId));
    }
}
