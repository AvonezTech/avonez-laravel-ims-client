<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Catalogue\AddOn;
use AvonezImsClient\AvonezImsClient\Support\Query;
use Illuminate\Support\Facades\Http;

it('lists the extras offered with things', function (): void {
    fakeIms('add-ons');

    $page = ims()->addOns()->list();

    expect($page)->toHaveCount(1)
        ->and($page->first())->toBeInstanceOf(AddOn::class)
        ->and($page->first()->name)->toBe('Extra cheese')
        ->and($page->first()->externalId)->toBe('SHOP-ADDON-2')
        ->and($page->first()->isActive)->toBeTrue()
        ->and($page->first()->isTrashed())->toBeFalse()
        ->and($page->first()->productsCount)->toBe(4)
        ->and($page->first()->productVariantsCount)->toBe(1)
        ->and($page->first()->salesPrice[0]->amount)->toBe('50.00')
        ->and($page->first()->salesPrice[0]->currency)->toBe('NPR')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/add-ons?per_page=100');
});

it('reads what an extra costs in one currency, and nothing where it is not offered', function (): void {
    fakeIms('add-on');

    $addOn = ims()->addOns()->find(2);

    expect($addOn?->priceIn('NPR')?->amount)->toBe('50.00')
        ->and($addOn?->priceIn('USD'))->toBeNull()
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/add-ons/2');
});

it('reads an extra by the id the caller keeps in their own system', function (): void {
    fakeIms('add-on');

    ims()->addOns()->findByExternalId('SHOP-ADDON-2');

    expect(sentRequest()->url())->toBe('https://ims.example.test/api/v1/add-ons/ext:SHOP-ADDON-2');
});

it('creates an extra and says where it is offered', function (): void {
    fakeIms('add-on');

    $addOn = ims()->addOns()->create([
        'name' => 'Extra cheese',
        'sales_price' => [[
            'amount' => 50,
            'currency' => 'NPR',
            'quantity' => 1,
            'measurement_unit' => 'count-pcs',
        ]],
        'products' => [11],
        'external_id' => 'SHOP-ADDON-2',
    ]);

    expect($addOn)->toBeInstanceOf(AddOn::class)
        ->and(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/add-ons')
        ->and(sentRequest()->data()['products'])->toBe([11]);
});

it('amends an extra, changing only what it was handed', function (): void {
    fakeIms('add-on');

    ims()->addOns()->update(2, ['is_active' => false]);

    expect(sentRequest()->method())->toBe('PUT')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/add-ons/2')
        ->and(sentRequest()->data())->toBe(['is_active' => false]);
});

it('withdraws an extra and offers it again', function (): void {
    fakeImsSequence([
        Http::response(['message' => 'AddOn 2 deleted.', 'restorable' => true]),
        Http::response(imsFixture('add-on')),
    ]);

    expect(ims()->addOns()->delete(2)?->restorable)->toBeTrue()
        ->and(ims()->addOns()->restore(2))->toBeInstanceOf(AddOn::class)
        ->and(sentUrls())->toBe([
            'https://ims.example.test/api/v1/add-ons/2',
            'https://ims.example.test/api/v1/add-ons/2/restore',
        ]);
});

it('walks the extras a page at a time, and syncs only what changed', function (): void {
    fakeIms('add-ons');

    ims()->addOns()->since('2026-12-01T00:00:00Z')->all();

    expect(sentRequest()->url())
        ->toContain('updated_since=2026-12-01T00%3A00%3A00Z');
});

it('asks for the products an extra is offered on', function (): void {
    fakeIms('add-ons');

    ims()->addOns()->list(Query::make()->include('products', 'productVariants'));

    expect(sentRequest()->url())->toContain('include=products%2CproductVariants');
});
