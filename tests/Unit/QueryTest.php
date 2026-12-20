<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Enums\PaymentMethod;
use AvonezImsClient\AvonezImsClient\Enums\TransferStatus;
use AvonezImsClient\AvonezImsClient\Support\Query;
use Carbon\CarbonImmutable;

it('starts empty', function (): void {
    expect(Query::make()->toArray())->toBe([]);
});

it('brackets a filter the way IMS reads it', function (): void {
    expect(Query::make()->filter('category_id', 4)->toArray())
        ->toBe(['filter[category_id]' => 4]);
});

it('takes several filters at once', function (): void {
    expect(Query::make()->filters(['category_id' => 4, 'is_active' => true])->toArray())
        ->toBe(['filter[category_id]' => 4, 'filter[is_active]' => 1]);
});

it('sends a null filter as the word null, which is how IMS reads it', function (): void {
    // filter[parent_category_id]=null asks for the top of the tree. An absent
    // filter asks for everything, which is a different question.
    expect(Query::make()->filter('parent_category_id', null)->toArray())
        ->toBe(['filter[parent_category_id]' => 'null']);
});

it('sends a boolean as 1 or 0', function (): void {
    expect(Query::make()->filter('in_stock', true)->filter('expired', false)->toArray())
        ->toBe(['filter[in_stock]' => 1, 'filter[expired]' => 0]);
});

it('sends an enum as its backing value', function (): void {
    expect(Query::make()->filter('status', TransferStatus::Dispatched)->toArray())
        ->toBe(['filter[status]' => 'dispatched']);
});

it('sends a date as ISO 8601', function (): void {
    expect(Query::make()->from(CarbonImmutable::parse('2026-12-01T00:00:00+00:00'))->toArray())
        ->toBe(['from' => '2026-12-01T00:00:00+00:00']);
});

it('leaves a date string as the caller wrote it, because IMS takes whole days', function (): void {
    expect(Query::make()->from('2026-12-01')->until('2026-12-31')->toArray())
        ->toBe(['from' => '2026-12-01', 'until' => '2026-12-31']);
});

it('joins a list of values with commas', function (): void {
    expect(Query::make()->filter('action', ['wastage', 'decrement'])->toArray())
        ->toBe(['filter[action]' => 'wastage,decrement']);
});

it('joins a list of enums with commas', function (): void {
    expect(Query::make()->filter('method', [PaymentMethod::Cash, PaymentMethod::Card])->toArray())
        ->toBe(['filter[method]' => 'cash,card']);
});

it('collects includes rather than replacing them', function (): void {
    expect(Query::make()->include('category')->include('brand', 'productType')->toArray())
        ->toBe(['include' => 'category,brand,productType']);
});

it('never asks for the same relation twice', function (): void {
    expect(Query::make()->include('category')->include('category')->toArray())
        ->toBe(['include' => 'category']);
});

it('takes a search term, a sort and a page size', function (): void {
    expect(Query::make()->search('spring water')->sort('-updated_at')->perPage(50)->page(2)->toArray())
        ->toBe([
            'search' => 'spring water',
            'sort' => '-updated_at',
            'per_page' => 50,
            'page' => 2,
        ]);
});

it('asks for everything in one answer', function (): void {
    expect(Query::make()->all()->toArray())->toBe(['per_page' => 'all']);
});

it('asks only for what changed, which is how a sync is built', function (): void {
    expect(Query::make()->updatedSince('2026-12-01T00:00:00+00:00')->toArray())
        ->toBe(['updated_since' => '2026-12-01T00:00:00+00:00']);
});

it('asks for withdrawn records alongside, or on their own', function (): void {
    expect(Query::make()->withTrashed()->toArray())->toBe(['with_trashed' => 1])
        ->and(Query::make()->onlyTrashed()->toArray())->toBe(['only_trashed' => 1])
        ->and(Query::make()->withTrashed(false)->toArray())->toBe(['with_trashed' => 0]);
});

it('asks for what a party owes', function (): void {
    expect(Query::make()->withAccount()->toArray())->toBe(['with_account' => 1]);
});

it('takes anything else IMS documents', function (): void {
    expect(Query::make()->set('group_by', 'product')->toArray())->toBe(['group_by' => 'product']);
});

it('forgets a parameter', function (): void {
    $query = Query::make()->filter('category_id', 4)->perPage(10);

    expect($query->forget('per_page')->toArray())->toBe(['filter[category_id]' => 4])
        ->and($query->forget('nothing_here')->toArray())->toBe($query->toArray());
});

it('says whether a parameter has been set', function (): void {
    $query = Query::make()->perPage(10);

    expect($query->has('per_page'))->toBeTrue()
        ->and($query->has('page'))->toBeFalse();
});

it('never changes the query it was built from', function (): void {
    $base = Query::make()->filter('category_id', 4);
    $narrowed = $base->filter('is_active', true)->perPage(10);

    expect($base->toArray())->toBe(['filter[category_id]' => 4])
        ->and($narrowed->toArray())->toBe([
            'filter[category_id]' => 4,
            'filter[is_active]' => 1,
            'per_page' => 10,
        ]);
});

it('takes a plain array, so neither style is ever forced on a caller', function (): void {
    expect(Query::make(['filter[category_id]' => 4, 'per_page' => 10])->toArray())
        ->toBe(['filter[category_id]' => 4, 'per_page' => 10]);
});

it('normalises the values of a plain array too', function (): void {
    expect(Query::make(['filter[is_active]' => true, 'filter[status]' => TransferStatus::Draft])->toArray())
        ->toBe(['filter[is_active]' => 1, 'filter[status]' => 'draft']);
});

it('copies a query it was handed rather than keeping a reference to it', function (): void {
    $base = Query::make()->perPage(10);
    $copy = Query::make($base)->page(3);

    expect($base->has('page'))->toBeFalse()
        ->and($copy->toArray())->toBe(['per_page' => 10, 'page' => 3]);
});

it('resolves either style to the array the HTTP client wants', function (): void {
    expect(Query::resolve(['filter[is_active]' => true]))->toBe(['filter[is_active]' => 1])
        ->and(Query::resolve(Query::make()->perPage('all')))->toBe(['per_page' => 'all']);
});

it('keeps the last value set for a key', function (): void {
    expect(Query::make()->perPage(10)->perPage(200)->toArray())->toBe(['per_page' => 200]);
});

it('sends each fiscal year as its own parameter, because IMS reads a list', function (): void {
    expect(Query::make()->fiscalYear(2)->toArray())->toBe(['fiscal_year[0]' => 2])
        ->and(Query::make()->fiscalYear(1, 2)->toArray())
        ->toBe(['fiscal_year[0]' => 1, 'fiscal_year[1]' => 2]);
});
