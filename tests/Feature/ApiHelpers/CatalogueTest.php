<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Catalogue\Brand;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\Bundle;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\Category;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\Product;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\ProductType;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\ProductVariant;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\RecipeLine;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\SubItem;
use AvonezImsClient\AvonezImsClient\Support\Query;

it('lists categories with the page IMS answered with', function (): void {
    fakeIms('categories');

    $page = ims()->categories()->list();

    expect($page)->toHaveCount(1)
        ->and($page->first())->toBeInstanceOf(Category::class)
        ->and($page->first()->name)->toBe('Drink')
        ->and($page->first()->slug)->toBe('drink-H5IQwk')
        ->and($page->first()->description)->toBe('Anything drunk cold, bottled or canned.')
        ->and($page->first()->parentCategoryId)->toBeNull()
        ->and($page->first()->isActive)->toBeTrue()
        ->and($page->first()->isTrashed())->toBeFalse()
        ->and($page->first()->createdAt?->toDateString())->toBe('2026-12-08')
        ->and($page->meta->total)->toBe(1)
        ->and($page->hasMorePages())->toBeFalse()
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/categories?per_page=100');
});

it('reads one category, with whatever IMS loaded alongside it', function (): void {
    fakeIms('category');

    $category = ims()->categories()->find(4);

    expect($category->id)->toBe(4)
        ->and($category->externalId)->toBe('SHOP-CAT-12')
        ->and($category->name)->toBe('Beverages')
        ->and($category->productsCount)->toBe(18)
        ->and($category->parent)->toBeNull()
        ->and($category->children)->toBe([])
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/categories/4');
});

it('reads a category by the id the caller keeps in their own system', function (): void {
    fakeIms('category');

    ims()->categories()->findByExternalId('SHOP-CAT-12');

    expect(sentRequest()->url())->toBe('https://ims.example.test/api/v1/categories/ext:SHOP-CAT-12');
});

it('creates a category, sending exactly what it was given', function (): void {
    fakeIms('category');

    $category = ims()->categories()->create([
        'name' => 'Beverages',
        'external_id' => 'SHOP-CAT-12',
        'parent_category_id' => null,
    ]);

    expect($category)->toBeInstanceOf(Category::class)
        ->and(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/categories')
        ->and(sentRequest()->data())->toBe([
            'name' => 'Beverages',
            'external_id' => 'SHOP-CAT-12',
            'parent_category_id' => null,
        ]);
});

it('changes only the fields handed to update', function (): void {
    fakeIms('category');

    ims()->categories()->update(4, ['name' => 'Soft drinks']);

    expect(sentRequest()->method())->toBe('PUT')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/categories/4')
        ->and(sentRequest()->data())->toBe(['name' => 'Soft drinks']);
});

it('withdraws a category and reports that it can be brought back', function (): void {
    fakeIms('deleted');

    $result = ims()->categories()->delete(4);

    expect($result->message)->toBe('Category 4 deleted.')
        ->and($result->restorable)->toBeTrue()
        ->and(sentRequest()->method())->toBe('DELETE')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/categories/4');
});

it('brings a withdrawn category back', function (): void {
    fakeIms('category');

    ims()->categories()->restore(4);

    expect(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/categories/4/restore');
});

it('searches the catalogue', function (): void {
    fakeIms('categories');

    ims()->categories()->search('drink');

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/categories?search=drink&per_page=100');
});

it('asks only for what changed since a moment', function (): void {
    fakeIms('categories');

    ims()->categories()->since('2026-12-01T00:00:00+00:00')->all();

    expect(sentRequest()->url())->toContain('updated_since=2026-12-01T00%3A00%3A00%2B00%3A00');
});

it('lists brands', function (): void {
    fakeIms('brands');

    $brand = ims()->brands()->list()->first();

    expect($brand)->toBeInstanceOf(Brand::class)
        ->and($brand->name)->toBe('Himalayan Spring')
        ->and($brand->externalId)->toBe('SHOP-BRAND-7')
        ->and($brand->description)->toBe('Bottled at source in Dhading.')
        ->and($brand->productsCount)->toBe(6)
        ->and($brand->isActive)->toBeTrue();
});

it('lists product types, each saying how IMS treats it', function (): void {
    fakeIms('product-types');

    $type = ims()->productTypes()->list()->first();

    expect($type)->toBeInstanceOf(ProductType::class)
        ->and($type->name)->toBe('Bottled drink')
        ->and($type->description)->toBe('Kept in stock, goes off, not made here.')
        ->and($type->isStockable)->toBeTrue()
        ->and($type->isPerishable)->toBeTrue()
        ->and($type->isManufacturable)->toBeFalse();
});

it('lists products with their units, conversions and prices', function (): void {
    fakeIms('products');

    $product = ims()->products()->list()->first();

    expect($product)->toBeInstanceOf(Product::class)
        ->and($product->name)->toBe('Local Raksi')
        ->and($product->hasVariants)->toBeFalse()
        ->and($product->baseMeasurementUnit)->toBe('volume-ml')
        ->and($product->measurementUnits)->toBe(['volume', 'count'])
        ->and($product->unitConversions)->toHaveCount(1)
        ->and($product->unitConversions[0]->measurementUnit)->toBe('count-pcs')
        ->and($product->unitConversions[0]->baseQuantity)->toBe('750')
        ->and($product->salesPrice)->toHaveCount(1)
        ->and($product->salesPrice[0]->currency)->toBe('USD')
        ->and($product->salesPrice[0]->amount)->toBe('1000.00')
        ->and($product->priceIn('USD')?->amount)->toBe('1000.00')
        ->and($product->priceIn('EUR'))->toBeNull()
        ->and($product->category)->toBeNull();
});

it('looks a product up by the code on its packaging', function (): void {
    fakeIms('products');

    ims()->products()->findByBarcode('8901234567890');

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/products?filter%5Bbarcode%5D=8901234567890&per_page=1');
});

it('looks a product up by sku', function (): void {
    fakeIms('products');

    ims()->products()->findBySku('SW-750');

    expect(sentRequest()->url())->toContain('filter%5Bsku%5D=SW-750');
});

it('asks IMS to load relations when told to', function (): void {
    fakeIms('products');

    ims()->products()->list(Query::make()->include('category', 'brand')->perPage(25));

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/products?include=category%2Cbrand&per_page=25');
});

it('lists variants with the price they inherit', function (): void {
    fakeIms('product-variants');

    $variant = ims()->productVariants()->list()->first();

    expect($variant)->toBeInstanceOf(ProductVariant::class)
        ->and($variant->productId)->toBe(12)
        ->and($variant->name)->toBe('Sparkling')
        ->and($variant->sku)->toBe('SW-750-S')
        ->and($variant->barcode)->toBe('8901234567891')
        ->and($variant->specifications)->toBe(['carbonation' => 'medium'])
        ->and($variant->effectiveSpecifications)->toBe(['volume' => '750 ml', 'carbonation' => 'medium'])
        ->and($variant->inheritsSalesPrice)->toBeTrue()
        ->and($variant->salesPrice)->toBe([])
        ->and($variant->effectiveSalesPrice)->toHaveCount(2)
        ->and($variant->effectiveSalesPrice[0]->amount)->toBe('100.00');
});

it('lists the variants of one product', function (): void {
    fakeIms('product-variants');

    ims()->productVariants()->forProduct(12);

    expect(sentRequest()->url())->toContain('filter%5Bproduct_id%5D=12');
});

it('lists the portions a product is sold in', function (): void {
    fakeIms('sub-items');

    $subItems = ims()->subItems()->all();

    expect($subItems)->toHaveCount(2)
        ->and($subItems->first())->toBeInstanceOf(SubItem::class)
        ->and($subItems->first()->name)->toBe('30 ml')
        ->and($subItems->first()->portionQuantity)->toBe('30.00')
        ->and($subItems->first()->measurementUnit)->toBe('volume-ml')
        ->and($subItems->first()->measurementUnitSymbol)->toBe('ml')
        ->and($subItems->first()->salesPrice[0]->amount)->toBe('150.00');
});

it('lists what a made product is made of', function (): void {
    fakeIms('recipes');

    $lines = ims()->recipes()->forProduct(21);

    expect($lines->first())->toBeInstanceOf(RecipeLine::class)
        ->and($lines->first()->componentProductId)->toBe(12)
        ->and($lines->first()->quantity)->toBe('250.00')
        ->and($lines->first()->measurementUnit)->toBe('volume-ml')
        ->and($lines->first()->note)->toBe('One glass of water per jug.')
        ->and($lines->first()->isActive)->toBeTrue()
        ->and(sentRequest()->url())->toContain('filter%5Bproduct_id%5D=21');
});

it('lists everything one ingredient goes into', function (): void {
    fakeIms('recipes');

    ims()->recipes()->usedIn(12);

    expect(sentRequest()->url())->toContain('filter%5Bcomponent_product_id%5D=12');
});

it('lists bundles with the items inside them', function (): void {
    fakeIms('bundles');

    $bundle = ims()->bundles()->list()->first();

    expect($bundle)->toBeInstanceOf(Bundle::class)
        ->and($bundle->name)->toBe('Six pack')
        ->and($bundle->salesPrice[0]->amount)->toBe('540.00')
        ->and($bundle->items)->toHaveCount(1)
        ->and($bundle->items[0]->productId)->toBe(12)
        ->and($bundle->items[0]->quantity)->toBe('6.00')
        ->and($bundle->items[0]->measurementUnitSymbol)->toBe('pcs');
});

it('reads the extras and the files a product carries, where they were asked for', function (): void {
    fakeIms(['data' => [
        'id' => 11,
        'name' => 'Pizza',
        'add_ons' => [
            ['id' => 2, 'name' => 'Extra cheese', 'sales_price' => [
                ['amount' => '50.00', 'currency' => 'NPR', 'quantity' => '1.00', 'measurement_unit' => 'count-pcs'],
            ]],
        ],
        'media' => [
            ['id' => 123, 'name' => 'front', 'is_image' => true, 'pivot' => ['sort_order' => 1]],
        ],
    ]]);

    $product = ims()->products()->find(11, Query::make()->include('addOns', 'media'));

    expect($product?->addOns)->toHaveCount(1)
        ->and($product?->addOns[0]->name)->toBe('Extra cheese')
        ->and($product?->addOns[0]->priceIn('NPR')?->amount)->toBe('50.00')
        ->and($product?->media)->toHaveCount(1)
        ->and($product?->media[0]->sortOrder)->toBe(1)
        ->and(sentRequest()->url())->toContain('include=addOns%2Cmedia');
});

it('reads what a variant offers of its own beside what it offers in all', function (): void {
    fakeIms(['data' => [
        'id' => 44,
        'product_id' => 11,
        'name' => 'Large',
        'add_ons' => [['id' => 5, 'name' => 'Stuffed crust']],
        'effective_add_ons' => [
            ['id' => 2, 'name' => 'Extra cheese'],
            ['id' => 5, 'name' => 'Stuffed crust'],
        ],
    ]]);

    $variant = ims()->productVariants()->find(44);

    // Add-ons add up rather than override: a till showing extras reads the
    // effective list, which is the variant's own plus its product's.
    expect($variant?->addOns)->toHaveCount(1)
        ->and($variant?->effectiveAddOns)->toHaveCount(2)
        ->and($variant?->effectiveAddOns[0]->name)->toBe('Extra cheese');
});

it('reads the files a product carries as nothing where none were asked for', function (): void {
    fakeIms('products');

    expect(ims()->products()->list()->first()->media)->toBe([])
        ->and(ims()->products()->list()->first()->addOns)->toBe([]);
});
