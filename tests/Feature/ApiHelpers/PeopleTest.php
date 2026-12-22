<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\People\Customer;
use AvonezImsClient\AvonezImsClient\Data\People\Supplier;
use AvonezImsClient\AvonezImsClient\Data\Shared\PartyAccount;
use AvonezImsClient\AvonezImsClient\Enums\TaxType;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\LazyCollection;

it('lists customers', function (): void {
    fakeIms('customers');

    $page = ims()->customers()->list();

    expect($page)->toHaveCount(2)
        ->and($page->first())->toBeInstanceOf(Customer::class)
        ->and($page->first()->name)->toBe('RAm')
        ->and($page->first()->primaryContactEmail)->toBe('ram@test.com')
        ->and($page->first()->primaryContactNumber)->toBeNull()
        ->and($page->first()->description)->toBe('Pays on the 1st. Deliver to the back gate.')
        ->and($page->first()->taxType)->toBe(TaxType::Other)
        ->and($page->first()->secondaryContacts)->toBe([])
        ->and($page->first()->isActive)->toBeTrue()
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/customers?per_page=100');
});

it('reads what a customer owes, per currency, when asked for the account', function (): void {
    fakeIms('customers');

    $customers = ims()->customers()->listWithAccounts();
    $settled = $customers->collect()->firstWhere('id', 2);

    expect($settled->account)->toBeInstanceOf(PartyAccount::class)
        ->and($settled->account->settled)->toBe(['USD' => 3000])
        ->and($settled->account->outstandingIn('USD'))->toBeNull()
        ->and($settled->account->overdueIn('USD'))->toBeNull()
        ->and($settled->account->currencies())->toBe(['USD'])
        ->and(sentRequest()->url())->toContain('with_account=1');
});

it('reads one customer with their account', function (): void {
    fakeIms(['data' => imsFixture('customers')['data'][1]]);

    $customer = ims()->customers()->findWithAccount(2);

    expect($customer->id)->toBe(2)
        ->and($customer->account?->settled)->toBe(['USD' => 3000])
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/customers/2?with_account=1');
});

it('reads a customer the account owner knows by their own id', function (): void {
    fakeIms(['data' => imsFixture('customers')['data'][0]]);

    ims()->customers()->findByExternalId('CRM-55');

    expect(sentRequest()->url())->toBe('https://ims.example.test/api/v1/customers/ext:CRM-55');
});

it('looks a customer up by the number they rang from', function (): void {
    fakeIms('customers');

    ims()->customers()->findByPhone('9876543210');

    expect(sentRequest()->url())->toContain('9876543210')
        ->and(sentRequest()->url())->toContain('per_page=1');
});

it('creates a customer', function (): void {
    fakeIms(['data' => imsFixture('customers')['data'][0]]);

    $customer = ims()->customers()->create([
        'name' => 'RAm',
        'primary_contact_email' => 'ram@test.com',
    ]);

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->data())->toBe([
            'name' => 'RAm',
            'primary_contact_email' => 'ram@test.com',
        ]);
});

it('lists suppliers, which carry no account unless asked for', function (): void {
    fakeIms('suppliers');

    $supplier = ims()->suppliers()->list()->first();

    expect($supplier)->toBeInstanceOf(Supplier::class)
        ->and($supplier->name)->toBe('Test Supplier')
        ->and($supplier->slug)->toBe('test-supplier-etykZ9')
        ->and($supplier->description)->toBe('Delivers Tuesdays. Minimum order 10 cases.')
        ->and($supplier->account)->toBeNull()
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/suppliers?per_page=100');
});

it('reads one supplier with their account', function (): void {
    fakeIms(['data' => imsFixture('suppliers')['data'][0]]);

    ims()->suppliers()->findWithAccount(1);

    expect(sentRequest()->url())->toBe('https://ims.example.test/api/v1/suppliers/1?with_account=1');
});

it('withdraws a supplier', function (): void {
    fakeIms('deleted');

    ims()->suppliers()->delete(1);

    expect(sentRequest()->method())->toBe('DELETE')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/suppliers/1');
});

it('restores a supplier', function (): void {
    fakeIms(['data' => imsFixture('suppliers')['data'][0]]);

    ims()->suppliers()->restore(1);

    expect(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/suppliers/1/restore');
});

it('walks every customer page by page without holding them all', function (): void {
    $first = imsFixture('customers');
    $first['links']['next'] = 'https://ims.example.test/api/v1/customers?page=2';

    $second = imsFixture('customers');

    fakeImsSequence([
        Http::response($first),
        Http::response($second),
    ]);

    expect(ims()->customers()->lazy())->toBeInstanceOf(LazyCollection::class)
        ->and(ims()->customers()->lazy()->count())->toBe(4);
});
