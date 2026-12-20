<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Stock\Inventory;
use AvonezImsClient\AvonezImsClient\Data\Stock\InventoryLog;
use AvonezImsClient\AvonezImsClient\Data\Stock\LowStockItem;
use AvonezImsClient\AvonezImsClient\Data\Stock\StockLevel;
use AvonezImsClient\AvonezImsClient\Enums\InventoryAction;
use AvonezImsClient\AvonezImsClient\Enums\WastageReason;

it('reads how much of each product is on hand', function (): void {
    fakeIms('stock');

    $level = ims()->stock()->levels()->first();

    expect($level)->toBeInstanceOf(StockLevel::class)
        ->and($level->productId)->toBe(1)
        ->and($level->quantity)->toBe('74070.00')
        ->and($level->measurementUnit)->toBe('volume-ml')
        ->and($level->onHand)->toBe('74,070.00 ml')
        ->and($level->isOutOfStock)->toBeFalse()
        ->and($level->isMixed)->toBeFalse()
        ->and($level->batchCount)->toBe(1)
        ->and($level->nearestExpiry)->toBeNull()
        ->and($level->batches)->toHaveCount(1)
        ->and($level->batches[0]->internalIdentifier)->toBe('AVON-1-NB-1-NV-20261208-AJF4AK')
        ->and($level->batches[0]->currentQuantity)->toBe('98.76')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/stock?per_page=100');
});

it('says whether the figure it answered with is the whole truth', function (): void {
    fakeIms('stock');

    expect(ims()->stock()->levels()->first()->hasHonestTotal())->toBeTrue();
});

it('reads the stock of one product', function (): void {
    fakeIms('stock');

    ims()->stock()->forProduct(1);

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/stock?filter%5Bproduct_id%5D=1&per_page=1');
});

it('reads the stock of one variant of a product', function (): void {
    fakeIms('stock');

    ims()->stock()->forProduct(15, 44);

    expect(sentRequest()->url())->toContain('filter%5Bproduct_variant_id%5D=44');
});

it('keeps only what is actually in stock', function (): void {
    fakeIms('stock');

    ims()->stock()->inStock();

    expect(sentRequest()->url())->toContain('filter%5Bin_stock%5D=1');
});

it('asks for what goes off before a date', function (): void {
    fakeIms('stock');

    ims()->stock()->expiringBefore('2027-01-01');

    expect(sentRequest()->url())->toContain('filter%5Bexpiring_before%5D=2027-01-01');
});

it('reads what has fallen to its reorder level', function (): void {
    fakeIms('stock-low');

    $low = ims()->stock()->low();

    expect($low)->toHaveCount(2)
        ->and($low->first())->toBeInstanceOf(LowStockItem::class)
        ->and($low->first()->name)->toBe('Spring water 750 ml')
        ->and($low->first()->reorderLevel)->toBe('48.00')
        ->and($low->first()->quantity)->toBe('26.00')
        ->and($low->first()->shortfall)->toBe('22.00')
        ->and($low->first()->isOutOfStock)->toBeFalse()
        ->and($low->first()->nearestExpiry?->toDateString())->toBe('2027-06-30')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/stock/low');
});

it('narrows low stock to one category', function (): void {
    fakeIms('stock-low');

    ims()->stock()->lowInCategory(4);

    expect(sentRequest()->url())->toContain('filter%5Bcategory_id%5D=4');
});

it('keeps only what has run out altogether', function (): void {
    fakeIms('stock-low');

    $out = ims()->stock()->outOfStock();

    expect($out)->toHaveCount(1)
        ->and($out->first()->productVariantId)->toBe(44)
        ->and($out->first()->quantity)->toBe('0.00');
});

it('lists the batches stock is actually kept in', function (): void {
    fakeIms('inventories');

    $batch = ims()->inventories()->list()->first();

    expect($batch)->toBeInstanceOf(Inventory::class)
        ->and($batch->id)->toBe(1)
        ->and($batch->internalIdentifier)->toBe('AVON-1-NB-1-NV-20261208-AJF4AK')
        ->and($batch->supplierId)->toBe(1)
        ->and($batch->purchaseItemId)->toBe(1)
        ->and($batch->initialQuantity)->toBe('100.00')
        ->and($batch->currentQuantity)->toBe('98.76')
        ->and($batch->measurementUnit)->toBe('count-pcs')
        ->and($batch->quantityInBaseUnit)->toBe('74070.00')
        ->and($batch->baseMeasurementUnit)->toBe('volume-ml')
        ->and($batch->unitCost)->toBe('105.0000')
        ->and($batch->costCurrency)->toBe('USD')
        ->and($batch->stockValue?->amount)->toBe('10369.80')
        ->and($batch->stockValue?->currency)->toBe('USD')
        ->and($batch->stockValue?->isKnown)->toBeTrue()
        ->and($batch->stockValue?->asFloat())->toBe(10369.8)
        ->and($batch->isExpired)->toBeFalse()
        ->and($batch->hasStock())->toBeTrue()
        ->and($batch->isUnallocated())->toBeTrue();
});

it('hydrates the product a batch holds when IMS included it', function (): void {
    fakeIms('inventories');

    $batch = ims()->inventories()->list()->first();

    expect($batch->product?->name)->toBe('Local Raksi')
        ->and($batch->product?->baseMeasurementUnit)->toBe('volume-ml')
        ->and($batch->supplier)->toBeNull()
        ->and($batch->location)->toBeNull()
        ->and($batch->logs)->toBe([]);
});

it('reads the batches of one product, soonest to go off first', function (): void {
    fakeIms('inventories');

    ims()->inventories()->forProduct(1);

    expect(sentRequest()->url())->toContain('filter%5Bproduct_id%5D=1')
        ->and(sentRequest()->url())->toContain('sort=expires_at')
        ->and(sentRequest()->url())->toContain('per_page=all');
});

it('reads the batches nobody has put on a shelf', function (): void {
    fakeIms('inventories');

    ims()->inventories()->unallocated();

    // IMS reads a literal null here as "no location at all".
    expect(sentRequest()->url())->toContain('filter%5Binventory_location_id%5D=null');
});

it('reads the batches already gone off', function (): void {
    fakeIms('inventories');

    ims()->inventories()->expired();

    expect(sentRequest()->url())->toContain('filter%5Bexpired%5D=1');
});

it('reads what has happened to one batch', function (): void {
    fakeIms('inventory-logs');

    $log = ims()->inventories()->logs(318)->first();

    expect($log)->toBeInstanceOf(InventoryLog::class)
        ->and($log->inventoryId)->toBe(318)
        ->and($log->action)->toBe(InventoryAction::Wastage)
        ->and($log->actionLabel)->toBe('Written off')
        ->and($log->reason)->toBe('damaged')
        ->and($log->previousQuantity)->toBe('14.00')
        ->and($log->updatedQuantity)->toBe('12.00')
        ->and($log->cost)->toBe('85.00')
        ->and($log->costCurrency)->toBe('NPR')
        ->and($log->change())->toBe(-2.0)
        ->and(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/inventories/318/logs?per_page=100');
});

it('narrows a batch history to the movements that matter', function (): void {
    fakeIms('inventory-logs');

    ims()->inventories()->logsFor(318, [InventoryAction::Wastage, InventoryAction::Decrement]);

    expect(sentRequest()->url())->toContain('filter%5Baction%5D=wastage%2Cdecrement');
});

it('opens a batch', function (): void {
    fakeIms(['data' => imsFixture('inventories')['data'][0]]);

    $batch = ims()->inventories()->create([
        'product_id' => 1,
        'initial_quantity' => 100,
        'measurement_unit' => 'count-pcs',
        'unit_cost' => 105,
        'cost_currency' => 'USD',
    ]);

    expect($batch)->toBeInstanceOf(Inventory::class)
        ->and(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/inventories')
        ->and(sentRequest()->data()['initial_quantity'])->toBe(100);
});

it('counts a batch to what is really there', function (): void {
    fakeIms(['data' => imsFixture('inventories')['data'][0]]);

    ims()->inventories()->adjust(1, '98.76', 'count-pcs', 'Counted at close.');

    expect(sentRequest()->url())->toBe('https://ims.example.test/api/v1/inventories/1/adjust')
        ->and(sentRequest()->data())->toBe([
            'quantity' => '98.76',
            'measurement_unit' => 'count-pcs',
            'note' => 'Counted at close.',
        ]);
});

it('leaves out what it was not told when counting', function (): void {
    fakeIms(['data' => imsFixture('inventories')['data'][0]]);

    ims()->inventories()->adjust(1, 12);

    expect(sentRequest()->data())->toBe(['quantity' => 12]);
});

it('writes stock off with its reason, and reads back the batch and the movement', function (): void {
    fakeIms('write-off');

    $result = ims()->inventories()->writeOff(318, 2, WastageReason::Damaged, 'count-pcs', 'Crushed in the van.');

    // IMS answers a write-off with the batch and the log side by side: the log
    // is where the reason and what the stock had cost are stated.
    expect($result?->inventory?->id)->toBe(318)
        ->and($result?->inventory?->currentQuantity)->toBe('12.00')
        ->and($result?->log?->action)->toBe(InventoryAction::Wastage)
        ->and($result?->log?->reason)->toBe('damaged')
        ->and($result?->cost())->toBe('85.00')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/inventories/318/write-off')
        ->and(sentRequest()->data())->toBe([
            'quantity' => 2,
            'reason' => 'damaged',
            'measurement_unit' => 'count-pcs',
            'note' => 'Crushed in the van.',
        ]);
});

it('takes a reason as a plain string too', function (): void {
    fakeIms('write-off');

    ims()->inventories()->writeOff(318, 2, 'expired');

    expect(sentRequest()->data())->toBe(['quantity' => 2, 'reason' => 'expired']);
});

it('moves part of a batch to another shelf and says what it split', function (): void {
    fakeIms('relocate');

    $result = ims()->inventories()->relocate(318, 9, 6, 'count-pcs');

    expect($result->split)->toBeTrue()
        ->and($result->batch?->id)->toBe(402)
        ->and($result->batch?->inventoryLocationId)->toBe(9)
        ->and($result->batch?->currentQuantity)->toBe('6.00')
        ->and($result->source?->id)->toBe(318)
        ->and($result->source?->currentQuantity)->toBe('8.00')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/inventories/318/relocate')
        ->and(sentRequest()->data())->toBe([
            'inventory_location_id' => 9,
            'quantity' => 6,
            'measurement_unit' => 'count-pcs',
        ]);
});

it('takes a batch off its shelf altogether', function (): void {
    fakeIms('relocate');

    ims()->inventories()->relocate(318, null);

    expect(sentRequest()->data())->toBe(['inventory_location_id' => null]);
});
