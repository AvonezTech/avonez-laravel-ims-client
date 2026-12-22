<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Platform\Branch;
use AvonezImsClient\AvonezImsClient\Data\Platform\FiscalYear;
use AvonezImsClient\AvonezImsClient\Data\Platform\Identity;
use AvonezImsClient\AvonezImsClient\Data\Platform\MeasurementUnit;
use AvonezImsClient\AvonezImsClient\Data\Platform\Setting;
use AvonezImsClient\AvonezImsClient\Enums\PaymentMethod;
use AvonezImsClient\AvonezImsClient\Http\ImsConnection;
use Illuminate\Support\Facades\Http;

it('reads who the key belongs to', function (): void {
    fakeIms('me');

    $identity = ims()->me()->get();

    expect($identity)->toBeInstanceOf(Identity::class)
        ->and($identity->organization->name)->toBe('Avonez Technology')
        ->and($identity->organization->slug)->toBe('avonez-technology')
        ->and($identity->branch)->toBeNull()
        ->and($identity->actingUser?->name)->toBe('John Doe')
        ->and($identity->apiKey?->name)->toBe('Test bridge')
        ->and($identity->apiKey?->hasExpired())->toBeFalse()
        ->and($identity->defaultCurrency())->toBe('USD')
        ->and($identity->currencies())->toBe(['USD'])
        ->and($identity->hasFeature('stock-take'))->toBeTrue()
        ->and($identity->hasFeature('time-travel'))->toBeFalse();

    expect(sentRequest()->url())->toBe('https://ims.example.test/api/v1/me');
});

it('says whether the key still works', function (): void {
    fakeIms('me');

    expect(ims()->me()->check())->toBeTrue();
});

it('says the key does not work when IMS turns it down', function (): void {
    fakeIms(['message' => 'That API key is not valid.'], 401);

    expect(ims()->me()->check())->toBeFalse();
});

it('answers a feature question without the caller touching the payload', function (): void {
    fakeIms('me');

    expect(ims()->me()->hasFeature('branch-transfers'))->toBeTrue()
        ->and(ims()->me()->defaultCurrency())->toBe('USD');
});

it('lists the branches the key can see', function (): void {
    fakeIms('branches');

    $branches = ims()->branches()->all();

    expect($branches)->toHaveCount(2)
        ->and($branches->first())->toBeInstanceOf(Branch::class)
        ->and($branches->first()->name)->toBe('Chitwan Branch')
        ->and($branches->first()->address)->toBe('Sauraha, Chitwan')
        ->and($branches->first()->isActive())->toBeTrue()
        ->and($branches->pluck('id')->all())->toBe([2, 1]);
});

it('keeps only the branches that are open', function (): void {
    fakeIms('branches');

    expect(ims()->branches()->active())->toHaveCount(2);
});

it('finds one branch by id or by slug, out of the list IMS answers with', function (): void {
    fakeIms('branches');

    // IMS has no show endpoint for a branch: the list is the whole answer.
    expect(ims()->branches()->find(1)?->name)->toBe('Main Branch')
        ->and(ims()->branches()->find('chitwan-branch-wbhvqLInN4')?->id)->toBe(2)
        ->and(ims()->branches()->find(404))->toBeNull()
        ->and(sentUrls())->each->toBe('https://ims.example.test/api/v1/branches');
});

it('flattens the measurement units into one list, each knowing its measurement', function (): void {
    fakeIms('measurement-units');

    $units = ims()->measurementUnits()->all();

    expect($units)->toHaveCount(15)
        ->and($units->first())->toBeInstanceOf(MeasurementUnit::class)
        ->and($units->first()->code)->toBe('weight-kg')
        ->and($units->first()->measurement)->toBe('weight')
        ->and($units->first()->symbol)->toBe('kg')
        ->and($units->first()->isBase)->toBeTrue();
});

it('keeps the measurement groups when asked for them', function (): void {
    fakeIms('measurement-units');

    $grouped = ims()->measurementUnits()->grouped();

    expect($grouped->keys()->all())->toBe(['weight', 'length', 'count', 'time', 'volume'])
        ->and($grouped->get('time'))->toHaveCount(7);
});

it('reads the units of one measurement', function (): void {
    fakeIms('measurement-units');

    expect(ims()->measurementUnits()->forMeasurement('volume')->pluck('code')->all())
        ->toBe(['volume-litre', 'volume-ml']);
});

it('finds a unit by its code, and the base unit of a measurement', function (): void {
    fakeIms('measurement-units');

    expect(ims()->measurementUnits()->find('count-dzn')?->name)->toBe('Dozen')
        ->and(ims()->measurementUnits()->find('count-nope'))->toBeNull()
        ->and(ims()->measurementUnits()->baseFor('length')?->code)->toBe('length-m')
        ->and(ims()->measurementUnits()->accepts('weight-gm'))->toBeTrue()
        ->and(ims()->measurementUnits()->accepts('weight-stone'))->toBeFalse()
        ->and(ims()->measurementUnits()->codes())->toContain('time-year');
});

it('reads the currencies the business uses', function (): void {
    fakeIms('currencies');

    expect(ims()->currencies()->defaultCode())->toBe('USD')
        ->and(ims()->currencies()->default()?->display())->toBe('USD: US Dollar ($)')
        ->and(ims()->currencies()->codes())->toBe(['USD'])
        ->and(ims()->currencies()->supports('USD'))->toBeTrue()
        ->and(ims()->currencies()->supports('EUR'))->toBeFalse()
        ->and(ims()->currencies()->find('USD')?->code)->toBe('USD')
        ->and(ims()->currencies()->all())->toHaveCount(1);
});

it('reads the settings, grouped as IMS groups them', function (): void {
    fakeIms('settings');

    $groups = ims()->settings()->all();

    expect($groups->first()->group)->toBe('currency')
        ->and($groups->first()->label)->toBe('Currency')
        ->and($groups->first()->description)
        ->toBe('Which currencies may be used, and which one the counter opens on.')
        ->and($groups->first()->settings)->not->toBeEmpty();
});

it('says where a group of settings is set, and which panel changes it', function (): void {
    fakeIms('settings');

    $catalog = ims()->settings()->group('catalog');

    expect($catalog?->scope)->toBe('organization')
        ->and($catalog?->managedIn)->toBe('organization')
        ->and(ims()->settings()->group('currency')?->scope)->toBe('branch');
});

it('lists the years the books are read by, with today marked', function (): void {
    fakeIms('fiscal-years');

    $years = ims()->fiscalYears()->all();

    expect($years)->toHaveCount(2)
        ->and($years->first())->toBeInstanceOf(FiscalYear::class)
        ->and($years->first()->name)->toBe('2082/83')
        ->and($years->first()->startDate?->toDateString())->toBe('2025-07-16')
        ->and(ims()->fiscalYears()->current()?->id)->toBe(2)
        ->and(ims()->fiscalYears()->find(1)?->name)->toBe('2081/82')
        ->and(ims()->fiscalYears()->find(404))->toBeNull()
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/fiscal-years');
});

it('finds the year a day falls in', function (): void {
    fakeIms('fiscal-years');

    expect(ims()->fiscalYears()->covering('2026-01-15')?->id)->toBe(2)
        ->and(ims()->fiscalYears()->covering('2024-12-31')?->id)->toBe(1)
        ->and(ims()->fiscalYears()->covering('2030-01-01'))->toBeNull();
});

it('answers an empty list where the installation has named no years', function (): void {
    fakeIms(['data' => []]);

    expect(ims()->fiscalYears()->all())->toBeEmpty()
        ->and(ims()->fiscalYears()->current())->toBeNull();
});

it('reads one setting by key, through whichever group holds it', function (): void {
    fakeIms('settings');

    $setting = ims()->settings()->get('currencies');

    expect($setting)->toBeInstanceOf(Setting::class)
        ->and($setting->label)->toBe('Currencies in use')
        ->and($setting->description)
        ->toBe('Only these are offered when a price, a sale or a purchase is recorded.')
        ->and($setting->type)->toBe('array')
        ->and($setting->value())->toBe(['USD'])
        ->and(ims()->settings()->get('no-such-setting'))->toBeNull();
});

it('reads a setting value with a fallback', function (): void {
    fakeIms('settings');

    expect(ims()->settings()->value('currencies'))->toBe(['USD'])
        ->and(ims()->settings()->value('no-such-setting', 'fallback'))->toBe('fallback');
});

it('flattens every setting into one list keyed by setting key', function (): void {
    fakeIms('settings');

    $flat = ims()->settings()->flat();

    expect($flat->has('currencies'))->toBeTrue()
        ->and($flat->get('currencies'))->toBe(['USD']);
});

it('reads the enums IMS accepts', function (): void {
    fakeIms('enums');

    $set = ims()->enums()->get();

    expect($set->names())->toContain('payment_method')
        ->and($set->values('payment_method'))->toContain(PaymentMethod::Cash->value)
        ->and($set->accepts('payment_method', 'cash'))->toBeTrue()
        ->and($set->accepts('payment_method', 'seashells'))->toBeFalse();
});

it('answers an enum question without the caller holding the set', function (): void {
    fakeIms('enums');

    expect(ims()->enums()->values('payment_status'))->not->toBeEmpty()
        ->and(ims()->enums()->accepts('payment_status', 'completed'))->toBeTrue()
        ->and(ims()->enums()->accepts('payment_status', 'paid'))->toBeFalse()
        ->and(ims()->enums()->names())->toBeArray()
        ->and(ims()->enums()->options('payment_method'))->toBeArray();
});

it('asks IMS once for reference answers and remembers them', function (): void {
    config()->set('avonez-ims-laravel-client.cache.enabled', true);
    app()->forgetInstance(ImsConnection::class);
    app()->forgetInstance(AvonezImsClient\AvonezImsClient\AvonezImsClient::class);

    fakeIms('branches');

    $client = ims();
    $client->branches()->all();
    $client->branches()->all();

    expect(Http::recorded())->toHaveCount(1);
});
