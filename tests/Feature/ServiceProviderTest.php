<?php

declare(strict_types=1);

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
use AvonezImsClient\AvonezImsClient\AvonezImsClient;
use AvonezImsClient\AvonezImsClient\AvonezImsClientServiceProvider;
use AvonezImsClient\AvonezImsClient\Facades\AvonezImsClient as AvonezImsClientFacade;
use AvonezImsClient\AvonezImsClient\Facades\Ims;
use AvonezImsClient\AvonezImsClient\Http\ImsConnection;
use Illuminate\Support\ServiceProvider;

it('binds the client and the connection as singletons', function (): void {
    expect(app(AvonezImsClient::class))->toBeInstanceOf(AvonezImsClient::class)
        ->and(app(AvonezImsClient::class))->toBe(app(AvonezImsClient::class))
        ->and(app(ImsConnection::class))->toBe(app(ImsConnection::class))
        ->and(app('avonez-ims'))->toBe(app(AvonezImsClient::class));
});

it('resolves both facades to the same client', function (): void {
    expect(AvonezImsClientFacade::getFacadeRoot())->toBe(app(AvonezImsClient::class))
        ->and(Ims::getFacadeRoot())->toBe(app(AvonezImsClient::class));
});

it('merges the package configuration', function (): void {
    expect(config('avonez-ims-laravel-client.prefix'))->toBe('api/v1')
        ->and(config('avonez-ims-laravel-client.per_page'))->toBe(100)
        ->and(config('avonez-ims-laravel-client.throw'))->toBeTrue()
        ->and(config('avonez-ims-laravel-client.cache.ttl'))->toBe(3600);
});

it('publishes the configuration under both tags', function (): void {
    $file = config_path('avonez-ims-laravel-client.php');

    foreach (['avonez-ims-laravel-client', 'avonez-ims-laravel-client-config'] as $tag) {
        $paths = ServiceProvider::pathsToPublish(
            AvonezImsClientServiceProvider::class,
            $tag,
        );

        expect($paths)->toContain($file);
    }
});

it('exposes an ApiHelper for every group of the IMS API', function (string $method, string $helper): void {
    expect(ims()->{$method}())->toBeInstanceOf($helper);
})->with([
    ['me', MeApiHelper::class],
    ['branches', BranchApiHelper::class],
    ['measurementUnits', MeasurementUnitApiHelper::class],
    ['currencies', CurrencyApiHelper::class],
    ['fiscalYears', FiscalYearApiHelper::class],
    ['settings', SettingApiHelper::class],
    ['enums', EnumApiHelper::class],
    ['categories', CategoryApiHelper::class],
    ['brands', BrandApiHelper::class],
    ['productTypes', ProductTypeApiHelper::class],
    ['products', ProductApiHelper::class],
    ['productVariants', ProductVariantApiHelper::class],
    ['subItems', SubItemApiHelper::class],
    ['recipes', RecipeApiHelper::class],
    ['bundles', BundleApiHelper::class],
    ['addOns', AddOnApiHelper::class],
    ['media', MediaApiHelper::class],
    ['customers', CustomerApiHelper::class],
    ['suppliers', SupplierApiHelper::class],
    ['storageAreas', StorageAreaApiHelper::class],
    ['inventoryLocations', InventoryLocationApiHelper::class],
    ['taxes', TaxApiHelper::class],
    ['charges', ChargeApiHelper::class],
    ['discounts', DiscountApiHelper::class],
    ['stock', StockApiHelper::class],
    ['inventories', InventoryApiHelper::class],
    ['sales', SaleApiHelper::class],
    ['saleReturns', SaleReturnApiHelper::class],
    ['purchases', PurchaseApiHelper::class],
    ['purchaseReturns', PurchaseReturnApiHelper::class],
    ['payments', PaymentApiHelper::class],
    ['transfers', TransferApiHelper::class],
    ['stockTakes', StockTakeApiHelper::class],
    ['reports', ReportApiHelper::class],
]);
