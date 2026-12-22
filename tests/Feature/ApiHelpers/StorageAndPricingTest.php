<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Pricing\Charge;
use AvonezImsClient\AvonezImsClient\Data\Pricing\Discount;
use AvonezImsClient\AvonezImsClient\Data\Pricing\Tax;
use AvonezImsClient\AvonezImsClient\Data\Storage\InventoryLocation;
use AvonezImsClient\AvonezImsClient\Data\Storage\StorageArea;
use AvonezImsClient\AvonezImsClient\Enums\AdjustmentType;
use AvonezImsClient\AvonezImsClient\Enums\AttachmentType;
use AvonezImsClient\AvonezImsClient\Enums\ChargeScope;
use AvonezImsClient\AvonezImsClient\Enums\DiscountApplication;
use Carbon\CarbonImmutable;

it('lists the storage areas of a branch', function (): void {
    fakeIms('storage-areas');

    $area = ims()->storageAreas()->list()->first();

    expect($area)->toBeInstanceOf(StorageArea::class)
        ->and($area->name)->toBe('Dry store')
        ->and($area->code)->toBe('DRY')
        ->and($area->description)->toBe('Kept at 4 degrees. Dairy and cut fruit only.')
        ->and($area->branchId)->toBe(2)
        ->and($area->locationsCount)->toBe(12)
        ->and($area->locations)->toBe([])
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/storage-areas?per_page=100');
});

it('asks in one branch when told to', function (): void {
    fakeIms('storage-areas');

    ims()->storageAreas()->forBranch(2)->list();

    expect(sentRequest()->header('X-Branch'))->toBe(['2']);
});

it('lists the places inside a storage area', function (): void {
    fakeIms('inventory-locations');

    $location = ims()->inventoryLocations()->inArea(1)->first();

    expect($location)->toBeInstanceOf(InventoryLocation::class)
        ->and($location->name)->toBe('Shelf A1')
        ->and($location->code)->toBe('A1')
        ->and($location->description)->toBe('Top shelf, reachable only with the step.')
        ->and($location->storageAreaId)->toBe(1)
        ->and($location->storageArea)->toBeNull()
        ->and(sentRequest()->url())->toContain('filter%5Bstorage_area_id%5D=1')
        ->and(sentRequest()->url())->toContain('per_page=all');
});

it('lists taxes with their rate per currency and where they are charged', function (): void {
    fakeIms('taxes');

    $tax = ims()->taxes()->list()->first();

    expect($tax)->toBeInstanceOf(Tax::class)
        ->and($tax->code)->toBe('TAX-0001')
        ->and($tax->name)->toBe('VAT')
        ->and($tax->order)->toBe(1)
        ->and($tax->rates)->toHaveCount(1)
        ->and($tax->rates[0]->currency)->toBe('NPR')
        ->and($tax->rates[0]->type)->toBe(AdjustmentType::Percent)
        ->and($tax->rates[0]->value)->toBe('13.0000')
        ->and($tax->rateIn('NPR')?->value)->toBe('13.0000')
        ->and($tax->rateIn('USD'))->toBeNull()
        ->and($tax->attachments)->toHaveCount(1)
        ->and($tax->attachments[0]->type)->toBe(AttachmentType::ProductType)
        ->and($tax->attachments[0]->id)->toBe(2);
});

it('lists charges, saying which documents they are added to', function (): void {
    fakeIms('charges');

    $charge = ims()->charges()->list()->first();

    expect($charge)->toBeInstanceOf(Charge::class)
        ->and($charge->name)->toBe('Service charge')
        ->and($charge->appliesTo)->toBe(ChargeScope::Sales)
        ->and($charge->rateIn('NPR')?->value)->toBe('10.0000')
        ->and($charge->attachments[0]->type)->toBe(AttachmentType::Organization);
});

it('creates a charge, sending the rates and attachments as given', function (): void {
    fakeIms(['data' => imsFixture('charges')['data'][0]]);

    ims()->charges()->create([
        'name' => 'Service charge',
        'applies_to' => ChargeScope::Both->value,
        'rates' => [['currency' => 'NPR', 'type' => 'percent', 'value' => 10]],
        'attachments' => [['type' => 'organization', 'id' => 1]],
    ]);

    expect(sentRequest()->data()['applies_to'])->toBe('both')
        ->and(sentRequest()->data()['rates'])->toBe([
            ['currency' => 'NPR', 'type' => 'percent', 'value' => 10],
        ]);
});

it('lists discounts with the window they run in', function (): void {
    fakeIms('discounts');

    $discount = ims()->discounts()->list()->first();

    expect($discount)->toBeInstanceOf(Discount::class)
        ->and($discount->code)->toBe('DISC-0005')
        ->and($discount->name)->toBe('New year 10%')
        ->and($discount->application)->toBe(DiscountApplication::Code)
        ->and($discount->valueType)->toBe(AdjustmentType::Percent)
        ->and($discount->percentValue)->toBe('10.0000')
        ->and($discount->isExclusive)->toBeFalse()
        ->and($discount->validFrom?->toDateString())->toBe('2026-12-25')
        ->and($discount->validUntil?->toDateString())->toBe('2027-01-07')
        ->and($discount->maxUses)->toBe(500)
        ->and($discount->maxUsesPerCustomer)->toBe(1)
        ->and($discount->redemptionsCount)->toBe(37)
        ->and($discount->attachments[0]->type)->toBe(AttachmentType::Category);
});

it('says whether a discount is running right now', function (): void {
    fakeIms('discounts');

    $discount = ims()->discounts()->list()->first();

    expect($discount->isCurrent(CarbonImmutable::parse('2026-12-31T12:00:00+00:00')))->toBeTrue()
        ->and($discount->isCurrent(CarbonImmutable::parse('2026-12-01T12:00:00+00:00')))->toBeFalse()
        ->and($discount->isCurrent(CarbonImmutable::parse('2027-02-01T12:00:00+00:00')))->toBeFalse();
});

it('looks a discount up by the code a customer typed', function (): void {
    fakeIms('discounts');

    ims()->discounts()->findByCode('DISC-0005');

    expect(sentRequest()->url())
        ->toContain('filter%5Bcode%5D=DISC-0005');
});
