<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient;

use AvonezImsClient\AvonezImsClient\ApiHelpers\Buying\PurchaseApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Buying\PurchaseReturnApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\AddOnApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\BrandApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\BundleApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\CategoryApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\ProductApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\ProductTypeApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\ProductVariantApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\RecipeApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\SubItemApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Media\MediaApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Money\PaymentApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\People\CustomerApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\People\SupplierApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\BranchApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\CurrencyApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\EnumApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\FiscalYearApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\MeApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\MeasurementUnitApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\SettingApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Pricing\ChargeApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Pricing\DiscountApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Pricing\TaxApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Reports\ReportApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Selling\SaleApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Selling\SaleReturnApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Stock\InventoryApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Stock\StockApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\StockTakes\StockTakeApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Storage\InventoryLocationApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Storage\StorageAreaApiHelper;
use AvonezImsClient\AvonezImsClient\ApiHelpers\Transfers\TransferApiHelper;
use AvonezImsClient\AvonezImsClient\Http\ImsConnection;

/**
 * The Avonez IMS client: one ApiHelper per thing IMS keeps.
 *
 * Reach for it through the facade, which resolves the connection out of your
 * configuration:
 *
 * ```php
 * use AvonezImsClient\AvonezImsClient\Facades\AvonezImsClient;
 *
 * $me = AvonezImsClient::me()->get();
 *
 * $products = AvonezImsClient::products()->list(
 *     Query::make()->filter('is_active', true)->include('brand')
 * );
 *
 * $sale = AvonezImsClient::forBranch(2)->asUser(3)->sales()->create([...]);
 * ```
 *
 * Shaping the client — `forBranch()`, `asUser()`, `withToken()`,
 * `lenient()` — answers a new client rather than changing this one, so a
 * per-tenant or per-branch call can never leak into the next one.
 *
 * @phpstan-consistent-constructor
 */
class AvonezImsClient
{
    public function __construct(
        protected readonly ImsConnection $connection,
        protected readonly int $perPage = 100,
    ) {}

    // -----------------------------------------------------------------
    // Shaping the client
    // -----------------------------------------------------------------

    /**
     * Work in one branch. IMS takes a branch id or slug, and requires one on
     * anything belonging to a single branch.
     */
    public function forBranch(int|string|null $branch): static
    {
        return new static($this->connection->withBranch($branch), $this->perPage);
    }

    /**
     * Read stock and reports across the whole business rather than one
     * branch, whatever the configured default is.
     */
    public function acrossBusiness(): static
    {
        return $this->forBranch(null);
    }

    /**
     * Attribute what follows to one of the business's users, which is what
     * IMS writes against the movements it causes.
     */
    public function asUser(int|string|null $user): static
    {
        return new static($this->connection->asUser($user), $this->perPage);
    }

    /**
     * Use another key — for a multi-tenant application holding one IMS key
     * per customer.
     */
    public function withToken(string $token): static
    {
        return new static($this->connection->withToken($token), $this->perPage);
    }

    /**
     * Talk to another IMS.
     */
    public function withUrl(string $url): static
    {
        return new static($this->connection->withUrl($url), $this->perPage);
    }

    /**
     * Make the next write safe to send twice: IMS answers a repeat of the same
     * key with the first request's answer rather than recording the trade
     * again. A key is yours to make up, one per logical operation.
     *
     * ```php
     * Ims::withIdempotencyKey("till-3-basket-{$basket->id}")->sales()->create($payload);
     * ```
     */
    public function withIdempotencyKey(string $key): static
    {
        return new static($this->connection->withHeaders(['Idempotency-Key' => $key]), $this->perPage);
    }

    /**
     * Stop throwing on a refusal: a failed call answers null, or an empty
     * page, and the reason is kept on the helper's `failure()`.
     */
    public function lenient(bool $lenient = true): static
    {
        return new static($this->connection->lenient($lenient), $this->perPage);
    }

    /**
     * Throw on a refusal, whatever the configuration says.
     */
    public function throwing(): static
    {
        return new static($this->connection->throwing(), $this->perPage);
    }

    /**
     * Go to IMS rather than to the cache for the reference endpoints, and
     * refill the cache from what comes back.
     */
    public function fresh(): static
    {
        return new static($this->connection->fresh(), $this->perPage);
    }

    /**
     * Ask for a different page size as `lazy()` and `each()` walk. IMS allows
     * up to 200.
     */
    public function perPage(int $perPage): static
    {
        return new static($this->connection, $perPage);
    }

    /**
     * The connection under the helpers, for an endpoint this package has not
     * wrapped yet.
     *
     * ```php
     * $body = AvonezImsClient::connection()->get('some/new/endpoint')->data();
     * ```
     */
    public function connection(): ImsConnection
    {
        return $this->connection;
    }

    /**
     * Forget what the client has cached of the reference endpoints. Worth
     * doing after rotating a key, or after a setting changes in IMS.
     */
    public function flushCache(): void
    {
        $this->connection->flushCache();
    }

    // -----------------------------------------------------------------
    // Getting started: what the key can see
    // -----------------------------------------------------------------

    /**
     * What the API key can see: whose business it is, the branch in scope,
     * the acting user and the plan. Read this first.
     */
    public function me(): MeApiHelper
    {
        return $this->helper(MeApiHelper::class);
    }

    /**
     * The branches of this business.
     */
    public function branches(): BranchApiHelper
    {
        return $this->helper(BranchApiHelper::class);
    }

    /**
     * Every unit IMS counts in, grouped by what it measures.
     */
    public function measurementUnits(): MeasurementUnitApiHelper
    {
        return $this->helper(MeasurementUnitApiHelper::class);
    }

    /**
     * The currencies this business trades in.
     */
    public function currencies(): CurrencyApiHelper
    {
        return $this->helper(CurrencyApiHelper::class);
    }

    /**
     * The years the books are read by, with the one today falls in marked.
     * Reports take them in place of two dates.
     */
    public function fiscalYears(): FiscalYearApiHelper
    {
        return $this->helper(FiscalYearApiHelper::class);
    }

    /**
     * The settings in force, read-only.
     */
    public function settings(): SettingApiHelper
    {
        return $this->helper(SettingApiHelper::class);
    }

    /**
     * Every fixed set of values IMS accepts, as IMS states them today.
     */
    public function enums(): EnumApiHelper
    {
        return $this->helper(EnumApiHelper::class);
    }

    // -----------------------------------------------------------------
    // Catalogue
    // -----------------------------------------------------------------

    public function categories(): CategoryApiHelper
    {
        return $this->helper(CategoryApiHelper::class);
    }

    public function brands(): BrandApiHelper
    {
        return $this->helper(BrandApiHelper::class);
    }

    public function productTypes(): ProductTypeApiHelper
    {
        return $this->helper(ProductTypeApiHelper::class);
    }

    public function products(): ProductApiHelper
    {
        return $this->helper(ProductApiHelper::class);
    }

    public function productVariants(): ProductVariantApiHelper
    {
        return $this->helper(ProductVariantApiHelper::class);
    }

    /**
     * Portions of something: a glass out of a bottle, a slice off a cake.
     */
    public function subItems(): SubItemApiHelper
    {
        return $this->helper(SubItemApiHelper::class);
    }

    /**
     * What something is made of, a line at a time.
     */
    public function recipes(): RecipeApiHelper
    {
        return $this->helper(RecipeApiHelper::class);
    }

    public function bundles(): BundleApiHelper
    {
        return $this->helper(BundleApiHelper::class);
    }

    /**
     * Optional extras offered with something: a sauce with a meal, gift wrap
     * with a gift.
     */
    public function addOns(): AddOnApiHelper
    {
        return $this->helper(AddOnApiHelper::class);
    }

    /**
     * The business's media library: upload a file once, and point at it from
     * everywhere it belongs.
     */
    public function media(): MediaApiHelper
    {
        return $this->helper(MediaApiHelper::class);
    }

    // -----------------------------------------------------------------
    // People
    // -----------------------------------------------------------------

    public function customers(): CustomerApiHelper
    {
        return $this->helper(CustomerApiHelper::class);
    }

    public function suppliers(): SupplierApiHelper
    {
        return $this->helper(SupplierApiHelper::class);
    }

    // -----------------------------------------------------------------
    // Where stock is kept
    // -----------------------------------------------------------------

    /**
     * Storage areas: a store room, a cold room, a shop floor.
     */
    public function storageAreas(): StorageAreaApiHelper
    {
        return $this->helper(StorageAreaApiHelper::class);
    }

    /**
     * Shelves: the places inside a storage area a batch sits.
     */
    public function inventoryLocations(): InventoryLocationApiHelper
    {
        return $this->helper(InventoryLocationApiHelper::class);
    }

    // -----------------------------------------------------------------
    // Charges, taxes and discounts
    // -----------------------------------------------------------------

    public function taxes(): TaxApiHelper
    {
        return $this->helper(TaxApiHelper::class);
    }

    public function charges(): ChargeApiHelper
    {
        return $this->helper(ChargeApiHelper::class);
    }

    public function discounts(): DiscountApiHelper
    {
        return $this->helper(DiscountApiHelper::class);
    }

    // -----------------------------------------------------------------
    // Stock
    // -----------------------------------------------------------------

    /**
     * How much there is: one row per product, or per variant.
     */
    public function stock(): StockApiHelper
    {
        return $this->helper(StockApiHelper::class);
    }

    /**
     * Which batches there are, and everything that can happen to one.
     */
    public function inventories(): InventoryApiHelper
    {
        return $this->helper(InventoryApiHelper::class);
    }

    // -----------------------------------------------------------------
    // Selling and buying
    // -----------------------------------------------------------------

    public function sales(): SaleApiHelper
    {
        return $this->helper(SaleApiHelper::class);
    }

    public function saleReturns(): SaleReturnApiHelper
    {
        return $this->helper(SaleReturnApiHelper::class);
    }

    public function purchases(): PurchaseApiHelper
    {
        return $this->helper(PurchaseApiHelper::class);
    }

    public function purchaseReturns(): PurchaseReturnApiHelper
    {
        return $this->helper(PurchaseReturnApiHelper::class);
    }

    // -----------------------------------------------------------------
    // Money, transfers, counting, reports
    // -----------------------------------------------------------------

    public function payments(): PaymentApiHelper
    {
        return $this->helper(PaymentApiHelper::class);
    }

    /**
     * Moving stock between branches.
     */
    public function transfers(): TransferApiHelper
    {
        return $this->helper(TransferApiHelper::class);
    }

    /**
     * Counting stock: open, list, count, post.
     */
    public function stockTakes(): StockTakeApiHelper
    {
        return $this->helper(StockTakeApiHelper::class);
    }

    /**
     * The seven business reports.
     */
    public function reports(): ReportApiHelper
    {
        return $this->helper(ReportApiHelper::class);
    }

    /**
     * @template THelper of \AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper
     *
     * @param  class-string<THelper>  $helper
     * @return THelper
     */
    protected function helper(string $helper): object
    {
        return new $helper($this->connection, $this->perPage);
    }
}
