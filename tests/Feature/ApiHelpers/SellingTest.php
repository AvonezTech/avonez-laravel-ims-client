<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Money\Payment;
use AvonezImsClient\AvonezImsClient\Data\Selling\Sale;
use AvonezImsClient\AvonezImsClient\Data\Selling\SaleResult;
use AvonezImsClient\AvonezImsClient\Data\Selling\SaleReturn;
use AvonezImsClient\AvonezImsClient\Enums\AdjustmentType;
use AvonezImsClient\AvonezImsClient\Enums\PaymentMethod;
use AvonezImsClient\AvonezImsClient\Enums\PaymentState;
use AvonezImsClient\AvonezImsClient\Enums\PaymentStatus;

it('lists sales with their bill and what is owed', function (): void {
    fakeIms('sales');

    $sale = ims()->sales()->list()->first();

    expect($sale)->toBeInstanceOf(Sale::class)
        ->and($sale->reference)->toBe('SALE-00002')
        ->and($sale->customerId)->toBe(2)
        ->and($sale->soldAt?->toDateString())->toBe('2026-12-09')
        ->and($sale->billing?->currency)->toBe('USD')
        ->and($sale->billing?->amount)->toBe('650.00')
        ->and($sale->billing?->discountTotal)->toBe('50.00')
        ->and($sale->billing?->total)->toBe('600.00')
        ->and($sale->total())->toBe('600.00')
        ->and($sale->settlement?->state)->toBe(PaymentState::Unpaid)
        ->and($sale->settlement?->amountDue)->toBe('600.00')
        ->and($sale->isSettled())->toBeFalse()
        ->and($sale->isVoided)->toBeFalse()
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/sales?per_page=100');
});

it('reads the credit IMS holds against a sale nobody has paid for', function (): void {
    fakeIms('sales');

    $sale = ims()->sales()->list()->first();

    expect($sale->payments)->toHaveCount(1)
        ->and($sale->payments[0]->method)->toBe(PaymentMethod::Credit)
        ->and($sale->payments[0]->status)->toBe(PaymentStatus::Pending)
        ->and($sale->payments[0]->amount)->toBe('600.00')
        ->and($sale->payments[0]->isOutstandingCredit)->toBeTrue()
        ->and($sale->settlement?->creditAmount)->toBe('600.00');
});

it('reads whatever was filed against a sale', function (): void {
    fakeIms('sales');

    $sale = ims()->sales()->list()->first();

    expect($sale->media)->toHaveCount(1)
        ->and($sale->media[0]->fileName)->toBe('receipt-412.pdf')
        ->and($sale->media[0]->sortOrder)->toBe(0);
});

it('reads what made up the bill, line by line', function (): void {
    fakeIms('sales');

    $sale = ims()->sales()->list()->first();

    expect($sale->billing?->discounts)->toHaveCount(1)
        ->and($sale->billing->discounts[0]->name)->toBe('asdfgh')
        ->and($sale->billing->discounts[0]->type)->toBe(AdjustmentType::Amount)
        ->and($sale->billing->discounts[0]->amount)->toBe('50.00')
        ->and($sale->billing->discounts[0]->scope)->toBe('document')
        ->and($sale->billing->charges)->toBe([])
        ->and($sale->billing->taxes)->toBe([]);
});

it('reads the lines of a sale, each with what is left to return', function (): void {
    fakeIms('sales');

    $item = ims()->sales()->list()->first()->items[0];

    expect($item->productId)->toBe(1)
        ->and($item->subItemId)->toBe(3)
        ->and($item->inventoryId)->toBe(1)
        ->and($item->quantity)->toBe('2.00')
        ->and($item->measurementUnitSymbol)->toBe('ml')
        ->and($item->stockQuantity)->toBe('180.00')
        ->and($item->unitPrice)->toBe('325.00')
        ->and($item->cost)->toBe('25.20')
        ->and($item->returnedQuantity)->toBe('0.00')
        ->and($item->returnableQuantity)->toBe('2.00')
        ->and($item->billing?->total)->toBe('650.00');
});

it('hydrates the customer a sale was made to when IMS included them', function (): void {
    fakeIms('sales');

    expect(ims()->sales()->list()->first()->customer?->name)->toBe('Test User');
});

it('asks for everything about one sale in a single request', function (): void {
    fakeIms(['data' => imsFixture('sales')['data'][0]]);

    ims()->sales()->findWithEverything(2);

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/sales/2?include=saleItems%2Ccustomer%2Cpayments%2CsaleReturns%2Cmedia');
});

it('reads the sales of a span of days', function (): void {
    fakeIms('sales');

    ims()->sales()->between('2026-12-01', '2026-12-09');

    expect(sentRequest()->url())->toContain('from=2026-12-01')
        ->and(sentRequest()->url())->toContain('until=2026-12-09');
});

it('reads only the sales that were called off', function (): void {
    fakeIms('sales');

    ims()->sales()->voided();

    expect(sentRequest()->url())->toContain('only_trashed=1');
});

it('records a sale and surfaces what IMS warned about', function (): void {
    fakeIms('sale-created', 201);

    $result = ims()->sales()->create([
        'customer_id' => 18,
        'external_id' => 'POS-9931',
        'currency' => 'NPR',
        'items' => [['product_id' => 12, 'quantity' => 2, 'measurement_unit' => 'count-pcs']],
    ]);

    expect($result)->toBeInstanceOf(SaleResult::class)
        ->and($result->sale->reference)->toBe('SALE-000412')
        ->and($result->sale->externalId)->toBe('POS-9931')
        ->and($result->sale->billing?->total)->toBe('330.80')
        ->and($result->sale->settlement?->state)->toBe(PaymentState::Paid)
        ->and($result->sale->isSettled())->toBeTrue()
        ->and($result->hasWarnings())->toBeTrue()
        ->and($result->warnings[0])->toContain('was short by 2.00 pcs')
        ->and(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/sales');
});

it('reads the payment IMS took with the sale', function (): void {
    fakeIms('sale-created', 201);

    $payment = ims()->sales()->create(['items' => []])->sale->payments[0];

    expect($payment->reference)->toBe('PAY-001204')
        ->and($payment->method)->toBe(PaymentMethod::Card)
        ->and($payment->status)->toBe(PaymentStatus::Completed)
        ->and($payment->amount)->toBe('300.00')
        ->and($payment->currency)->toBe('NPR')
        ->and($payment->isSettlement)->toBeTrue();
});

it('calls a sale off, with the reason IMS requires', function (): void {
    fakeIms(['data' => imsFixture('sales')['data'][0]]);

    ims()->sales()->void(2, 'Rung up twice.');

    expect(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/sales/2/void')
        ->and(sentRequest()->data())->toBe(['void_reason' => 'Rung up twice.']);
});

it('treats deleting a sale as voiding it, because that is what IMS does', function (): void {
    fakeIms(['data' => imsFixture('sales')['data'][0]]);

    ims()->sales()->delete(2, 'Rung up twice.');

    expect(sentRequest()->method())->toBe('DELETE')
        ->and(sentRequest()->data())->toBe(['void_reason' => 'Rung up twice.']);
});

it('takes goods back off a sale', function (): void {
    fakeIms(['data' => imsFixture('sale-returns')['data'][0]], 201);

    $return = ims()->sales()->recordReturn(
        412,
        [['sale_item_id' => 901, 'quantity' => 1]],
        'Wrong size.',
        '2026-12-08T16:00:00+00:00',
    );

    expect($return)->toBeInstanceOf(SaleReturn::class)
        ->and($return->reference)->toBe('SRET-000055')
        ->and($return->saleId)->toBe(412)
        ->and($return->reason)->toBe('Wrong size.')
        ->and($return->billing?->total)->toBe('165.40')
        ->and($return->items[0]->saleItemId)->toBe(901)
        ->and($return->items[0]->quantity)->toBe('1.00')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/sales/412/returns')
        ->and(sentRequest()->data())->toBe([
            'items' => [['sale_item_id' => 901, 'quantity' => 1]],
            'reason' => 'Wrong size.',
            'returned_at' => '2026-12-08T16:00:00+00:00',
        ]);
});

it('sends only the items where nothing else was said', function (): void {
    fakeIms(['data' => imsFixture('sale-returns')['data'][0]], 201);

    ims()->sales()->recordReturn(412, [['sale_item_id' => 901, 'quantity' => 1]]);

    expect(sentRequest()->data())->toBe(['items' => [['sale_item_id' => 901, 'quantity' => 1]]]);
});

it('records money against a sale', function (): void {
    fakeIms(['data' => imsFixture('sale-created')['data']['payments'][0]], 201);

    $payment = ims()->sales()->recordPayment(412, [
        'amount' => 330.80,
        'method' => PaymentMethod::Card->value,
        'status' => PaymentStatus::Completed->value,
    ]);

    expect($payment)->toBeInstanceOf(Payment::class)
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/sales/412/payments')
        ->and(sentRequest()->data()['method'])->toBe('card');
});

it('reads every return taken off one sale, not just the first page', function (): void {
    fakeIms('sale-returns');

    // IMS paginates this endpoint, so a document's returns are asked for whole:
    // a sale with more returns than the default page would otherwise read short.
    expect(ims()->sales()->returns(412)->first())->toBeInstanceOf(SaleReturn::class)
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/sales/412/returns?per_page=all');
});

it('reads every payment taken on one sale', function (): void {
    fakeIms('payments');

    expect(ims()->sales()->payments(412)->first())->toBeInstanceOf(Payment::class)
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/sales/412/payments?per_page=all');
});

it('lists sale returns on their own', function (): void {
    fakeIms('sale-returns');

    $return = ims()->saleReturns()->list()->first();

    expect($return)->toBeInstanceOf(SaleReturn::class)
        ->and($return->settlement?->state)->toBe(PaymentState::Unpaid)
        ->and($return->items[0]->unitPrice)->toBe('150.00')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/sale-returns?per_page=100');
});
