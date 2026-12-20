<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * The Avonez IMS client.
 *
 * ```php
 * use AvonezImsClient\AvonezImsClient\Facades\AvonezImsClient;
 *
 * AvonezImsClient::me()->get();
 * AvonezImsClient::products()->findByBarcode('8901234567890');
 * AvonezImsClient::forBranch(2)->sales()->create([...]);
 * ```
 *
 * @see \AvonezImsClient\AvonezImsClient\AvonezImsClient
 *
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient forBranch(int|string|null $branch)
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient acrossBusiness()
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient asUser(int|string|null $user)
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient withToken(string $token)
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient withUrl(string $url)
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient withIdempotencyKey(string $key)
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient lenient(bool $lenient = true)
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient throwing()
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient fresh()
 * @method static \AvonezImsClient\AvonezImsClient\AvonezImsClient perPage(int $perPage)
 * @method static \AvonezImsClient\AvonezImsClient\Http\ImsConnection connection()
 * @method static void flushCache()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\MeApiHelper me()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\BranchApiHelper branches()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\MeasurementUnitApiHelper measurementUnits()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\CurrencyApiHelper currencies()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\FiscalYearApiHelper fiscalYears()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\SettingApiHelper settings()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Platform\EnumApiHelper enums()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\CategoryApiHelper categories()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\BrandApiHelper brands()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\ProductTypeApiHelper productTypes()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\ProductApiHelper products()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\ProductVariantApiHelper productVariants()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\SubItemApiHelper subItems()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\RecipeApiHelper recipes()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\BundleApiHelper bundles()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Catalogue\AddOnApiHelper addOns()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Media\MediaApiHelper media()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\People\CustomerApiHelper customers()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\People\SupplierApiHelper suppliers()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Storage\StorageAreaApiHelper storageAreas()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Storage\InventoryLocationApiHelper inventoryLocations()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Pricing\TaxApiHelper taxes()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Pricing\ChargeApiHelper charges()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Pricing\DiscountApiHelper discounts()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Stock\StockApiHelper stock()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Stock\InventoryApiHelper inventories()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Selling\SaleApiHelper sales()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Selling\SaleReturnApiHelper saleReturns()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Buying\PurchaseApiHelper purchases()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Buying\PurchaseReturnApiHelper purchaseReturns()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Money\PaymentApiHelper payments()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Transfers\TransferApiHelper transfers()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\StockTakes\StockTakeApiHelper stockTakes()
 * @method static \AvonezImsClient\AvonezImsClient\ApiHelpers\Reports\ReportApiHelper reports()
 */
class AvonezImsClient extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \AvonezImsClient\AvonezImsClient\AvonezImsClient::class;
    }
}
