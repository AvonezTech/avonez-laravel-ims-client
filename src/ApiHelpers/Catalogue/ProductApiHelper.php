<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\Product;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Products: what the business buys, holds and sells.
 *
 * ```php
 * $product = AvonezImsClient::products()->create([
 *     'name' => 'Spring water 750ml',
 *     'product_type_id' => 2,
 *     'category_id' => 4,
 *     'sku' => 'HS-750',
 *     'barcode' => '8901234567890',
 *     'base_measurement_unit' => 'count-pcs',
 *     'sales_price' => [
 *         ['amount' => 60, 'currency' => 'USD', 'quantity' => 1, 'measurement_unit' => 'count-pcs'],
 *     ],
 *     'external_id' => 'SHOP-SKU-11',
 * ]);
 *
 * // A scanner at the till.
 * $scanned = AvonezImsClient::products()->findByBarcode('8901234567890');
 *
 * // A nightly catalogue sync, one page at a time.
 * AvonezImsClient::products()->since($lastRun)->each(
 *     fn (Product $product) => $shop->upsert($product),
 * );
 * ```
 *
 * Whether a product belongs to one branch or to the whole business is the
 * business's own catalogue setting, not the caller's — read it with
 * `AvonezImsClient::settings()`.
 *
 * Filters this endpoint understands:
 *
 * - `category_id` — One category.
 * - `brand_id` — One brand.
 * - `product_type_id` — One type.
 * - `has_variants` — Only products that sell in variants, or only those that do not.
 * - `is_active` — Only active, or only withdrawn.
 * - `sku` — Exact match, or several comma separated.
 * - `barcode` — Exact match — this is how a scanner finds a product.
 * - `external_id` — The id your own system knows it by.
 *
 * Relations you may `include()`: `category`, `brand`, `productType`,
 * `productVariants`, `subItems`, `allRecipes`, `addOns`, `media`.
 */
final class ProductApiHelper extends ApiHelper
{
    private const string PATH = 'products';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Product>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Product::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Product>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Product::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Product>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Product::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(Product): mixed  $callback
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
     * @return LazyCollection<int, Product>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * Partial match on name, SKU, barcode or description.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Product>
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
    public function find(int|string $id, array|Query $query = []): ?Product
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Product::from(...));
    }

    /**
     * One record by the id your own system knows it by, which IMS
     * addresses as `ext:` and your id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?Product
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, Product::from(...));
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
    public function create(array $payload): ?Product
    {
        return $this->write('POST', self::PATH, $payload, Product::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * Sending `taxes`, `charges` or `discounts` replaces what is
     * attached with exactly the list you send; leave them off to keep
     * what is there.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?Product
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, Product::from(...));
    }

    /**
     * Withdraw one.
     *
     * Soft, because sales and batches point at it: the row stays so the
     * history still reads, and it stops appearing as something to sell.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * Bring a withdrawn one back.
     */
    public function restore(int|string $id): ?Product
    {
        return $this->write('POST', self::PATH.'/'.$this->key($id).'/restore', [], Product::from(...));
    }

    /**
     * The product a scanner just read, where the barcode is one IMS knows.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByBarcode(string $barcode, array|Query $query = []): ?Product
    {
        return $this->list(Query::make($query)->filter('barcode', $barcode)->perPage(1))->first();
    }

    /**
     * The product with exactly this SKU.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findBySku(string $sku, array|Query $query = []): ?Product
    {
        return $this->list(Query::make($query)->filter('sku', $sku)->perPage(1))->first();
    }
}
