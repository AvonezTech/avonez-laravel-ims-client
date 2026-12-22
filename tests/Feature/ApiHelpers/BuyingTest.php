<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Buying\Purchase;
use AvonezImsClient\AvonezImsClient\Data\Buying\PurchaseResult;
use AvonezImsClient\AvonezImsClient\Data\Buying\PurchaseReturn;
use AvonezImsClient\AvonezImsClient\Data\Money\Payment;
use AvonezImsClient\AvonezImsClient\Enums\AdjustmentType;
use AvonezImsClient\AvonezImsClient\Enums\PaymentState;

it('lists purchases with their bill and what is still owed', function (): void {
    fakeIms('purchases');

    $purchase = ims()->purchases()->list()->first();

    expect($purchase)->toBeInstanceOf(Purchase::class)
        ->and($purchase->reference)->toBe('PUR-00001')
        ->and($purchase->supplierId)->toBe(1)
        ->and($purchase->purchasedAt?->toDateString())->toBe('2026-12-08')
        ->and($purchase->billing?->amount)->toBe('10000.00')
        ->and($purchase->billing?->chargeTotal)->toBe('500.00')
        ->and($purchase->billing?->total)->toBe('10500.00')
        ->and($purchase->billing?->charges[0]->name)->toBe('Delivery')
        ->and($purchase->billing?->charges[0]->type)->toBe(AdjustmentType::Amount)
        ->and($purchase->settlement?->state)->toBe(PaymentState::PartiallyPaid)
        ->and($purchase->settlement?->settledAmount)->toBe('10000.00')
        ->and($purchase->settlement?->creditAmount)->toBe('500.00')
        ->and($purchase->settlement?->amountDue)->toBe('500.00')
        ->and($purchase->isSettled())->toBeFalse()
        ->and($purchase->supplier?->name)->toBe('Test Supplier')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/purchases?per_page=100');
});

it('reads the lines of a delivery', function (): void {
    fakeIms('purchases');

    $item = ims()->purchases()->list()->first()->items[0];

    expect($item->productId)->toBe(1)
        ->and($item->quantity)->toBe('100.00')
        ->and($item->measurementUnit)->toBe('count-pcs')
        ->and($item->unitPrice)->toBe('100.00')
        ->and($item->billing?->amount)->toBe('10000.00');
});

it('reads the purchases from one supplier', function (): void {
    fakeIms('purchases');

    ims()->purchases()->forSupplier(1);

    expect(sentRequest()->url())->toContain('filter%5Bsupplier_id%5D=1');
});

it('asks for everything about one purchase at once', function (): void {
    fakeIms(['data' => imsFixture('purchases')['data'][0]]);

    ims()->purchases()->findWithEverything(1);

    expect(sentRequest()->url())
        ->toContain('include=purchaseItems%2Csupplier%2Cpayments%2CpurchaseReturns%2Cmedia');
});

it('reads the delivery note filed against a purchase', function (): void {
    fakeIms('purchases');

    $purchase = ims()->purchases()->list()->first();

    expect($purchase->media)->toHaveCount(1)
        ->and($purchase->media[0]->fileName)->toBe('receipt-412.pdf')
        ->and($purchase->media[0]->mimeType)->toBe('application/pdf')
        ->and($purchase->media[0]->sortOrder)->toBe(0);
});

it('records a delivery and reads back the batch it opened', function (): void {
    fakeIms('purchase-created', 201);

    $result = ims()->purchases()->create([
        'supplier_id' => 7,
        'external_id' => 'PO-2026-1188',
        'currency' => 'NPR',
        'items' => [[
            'product_id' => 12,
            'quantity' => 100,
            'measurement_unit' => 'count-pcs',
            'unit_price' => 42.5,
            'expires_at' => '2027-06-30',
        ]],
    ]);

    expect($result)->toBeInstanceOf(PurchaseResult::class)
        ->and($result->purchase->reference)->toBe('PUR-000188')
        ->and($result->purchase->externalId)->toBe('PO-2026-1188')
        ->and($result->purchase->billing?->total)->toBe('4750.00')
        ->and($result->purchase->items[0]->inventoryLocationId)->toBe(3)
        ->and($result->purchase->items[0]->expiresAt?->toDateString())->toBe('2027-06-30')
        ->and($result->hasWarnings())->toBeFalse()
        ->and($result->purchase->payments)->toHaveCount(1)
        ->and(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/purchases');
});

it('calls a purchase off with a reason', function (): void {
    fakeIms(['data' => imsFixture('purchases')['data'][0]]);

    ims()->purchases()->void(1, 'Delivered to the wrong branch.');

    expect(sentRequest()->url())->toBe('https://ims.example.test/api/v1/purchases/1/void')
        ->and(sentRequest()->data())->toBe(['void_reason' => 'Delivered to the wrong branch.']);
});

it('sends goods back to a supplier', function (): void {
    fakeIms(['data' => imsFixture('purchase-returns')['data'][0]], 201);

    $return = ims()->purchases()->recordReturn(
        188,
        [['purchase_item_id' => 640, 'quantity' => 10]],
        'Damaged in transit.',
    );

    expect($return)->toBeInstanceOf(PurchaseReturn::class)
        ->and($return->reference)->toBe('PRET-000021')
        ->and($return->purchaseId)->toBe(188)
        ->and($return->reason)->toBe('Damaged in transit.')
        ->and($return->billing?->total)->toBe('475.00')
        ->and($return->items[0]->purchaseItemId)->toBe(640)
        ->and($return->items[0]->inventoryId)->toBe(318)
        ->and($return->items[0]->quantity)->toBe('10.00')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/purchases/188/returns')
        ->and(sentRequest()->data())->toBe([
            'items' => [['purchase_item_id' => 640, 'quantity' => 10]],
            'reason' => 'Damaged in transit.',
        ]);
});

it('records money paid to a supplier', function (): void {
    fakeIms(['data' => imsFixture('payments')['data'][0]], 201);

    $payment = ims()->purchases()->recordPayment(188, ['amount' => 500, 'method' => 'cash']);

    expect($payment)->toBeInstanceOf(Payment::class)
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/purchases/188/payments');
});

it('reads the returns sent back off one purchase', function (): void {
    fakeIms('purchase-returns');

    expect(ims()->purchases()->returns(188)->first())->toBeInstanceOf(PurchaseReturn::class)
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/purchases/188/returns?per_page=all');
});

it('reads the money paid on one purchase', function (): void {
    fakeIms('payments');

    expect(ims()->purchases()->payments(188)->first())->toBeInstanceOf(Payment::class)
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/purchases/188/payments?per_page=all');
});

it('lists purchase returns on their own', function (): void {
    fakeIms('purchase-returns');

    $return = ims()->purchaseReturns()->list()->first();

    expect($return)->toBeInstanceOf(PurchaseReturn::class)
        ->and($return->settlement?->state)->toBe(PaymentState::Unpaid)
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/purchase-returns?per_page=100');
});
