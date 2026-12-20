<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Catalogue\Category;
use AvonezImsClient\AvonezImsClient\Data\Catalogue\Product;
use AvonezImsClient\AvonezImsClient\Support\Query;
use AvonezImsClient\AvonezImsClient\Tests\TestCase;
use Illuminate\Support\Facades\Http;

/**
 * One page of categories, numbered, with a `next` link where there is one.
 *
 * @return array<string, mixed>
 */
function categoryPage(int $page, int $lastPage, int $perPage = 2): array
{
    $rows = [];

    for ($index = 1; $index <= $perPage; $index++) {
        $id = (($page - 1) * $perPage) + $index;
        $rows[] = ['id' => $id, 'name' => 'Category '.$id, 'is_active' => true];
    }

    $url = TestCase::URL.'/api/v1/categories?page=';

    return [
        'data' => $rows,
        'links' => [
            'first' => $url.'1',
            'last' => $url.$lastPage,
            'prev' => $page > 1 ? $url.($page - 1) : null,
            'next' => $page < $lastPage ? $url.($page + 1) : null,
        ],
        'meta' => [
            'current_page' => $page,
            'from' => (($page - 1) * $perPage) + 1,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'to' => $page * $perPage,
            'total' => $lastPage * $perPage,
        ],
    ];
}

it('reads the meta and links of a page', function (): void {
    fakeIms(categoryPage(page: 2, lastPage: 4));

    $page = ims()->categories()->list(Query::make()->page(2));

    expect($page->count())->toBe(2)
        ->and($page->meta->currentPage)->toBe(2)
        ->and($page->meta->lastPage)->toBe(4)
        ->and($page->meta->perPage)->toBe(2)
        ->and($page->meta->total)->toBe(8)
        ->and($page->meta->from)->toBe(3)
        ->and($page->meta->to)->toBe(4)
        ->and($page->meta->hasMorePages())->toBeTrue()
        ->and($page->links->next)->toContain('page=3')
        ->and($page->links->prev)->toContain('page=1')
        ->and($page->hasMorePages())->toBeTrue();
});

it('knows the last page is the last', function (): void {
    fakeIms(categoryPage(page: 4, lastPage: 4));

    $page = ims()->categories()->list();

    expect($page->hasMorePages())->toBeFalse()
        ->and($page->links->next)->toBeNull()
        ->and($page->meta->hasMorePages())->toBeFalse();
});

it('hands back typed records, a collection and an array', function (): void {
    fakeIms(categoryPage(page: 1, lastPage: 1));

    $page = ims()->categories()->list();

    expect($page->first())->toBeInstanceOf(Category::class)
        ->and($page->first()?->name)->toBe('Category 1')
        ->and($page->collect())->toHaveCount(2)
        ->and($page->collect()->first())->toBeInstanceOf(Category::class)
        ->and($page->toArray()[0])->toBeArray()
        ->and($page->toArray()[0]['name'])->toBe('Category 1')
        ->and($page->isEmpty())->toBeFalse()
        ->and($page->isNotEmpty())->toBeTrue();
});

it('is iterable', function (): void {
    fakeIms(categoryPage(page: 1, lastPage: 1));

    $names = [];

    foreach (ims()->categories()->list() as $category) {
        $names[] = $category->name;
    }

    expect($names)->toBe(['Category 1', 'Category 2']);
});

it('reads an unpaginated answer as one full page', function (): void {
    fakeIms(['data' => [['id' => 1, 'name' => 'Only one', 'is_active' => true]]]);

    $page = ims()->categories()->list();

    expect($page->meta->currentPage)->toBe(1)
        ->and($page->meta->lastPage)->toBe(1)
        ->and($page->meta->total)->toBe(1)
        ->and($page->meta->perPage)->toBe(1)
        ->and($page->hasMorePages())->toBeFalse();
});

it('reads an empty answer as an empty page', function (): void {
    fakeIms(['data' => []]);

    $page = ims()->categories()->list();

    expect($page->isEmpty())->toBeTrue()
        ->and($page->meta->total)->toBe(0)
        ->and($page->meta->from)->toBeNull()
        ->and($page->meta->to)->toBeNull()
        ->and($page->first())->toBeNull();
});

describe('walking every page', function (): void {
    it('follows the next link until there is none', function (): void {
        fakeImsSequence([
            Http::response(categoryPage(page: 1, lastPage: 3)),
            Http::response(categoryPage(page: 2, lastPage: 3)),
            Http::response(categoryPage(page: 3, lastPage: 3)),
        ]);

        $names = ims()->categories()->lazy()->map(
            static fn (Category $category): string => $category->name,
        )->all();

        expect($names)->toHaveCount(6)
            ->and($names[0])->toBe('Category 1')
            ->and($names[5])->toBe('Category 6')
            ->and(Http::recorded())->toHaveCount(3);
    });

    it('asks for the configured page size on the first request', function (): void {
        fakeIms(categoryPage(page: 1, lastPage: 1));

        ims()->categories()->lazy()->all();

        expect(sentRequest()->url())->toContain('per_page=100');
    });

    it('lets the caller choose the page size', function (): void {
        fakeIms(categoryPage(page: 1, lastPage: 1));

        ims()->perPage(25)->categories()->lazy()->all();

        expect(sentRequest()->url())->toContain('per_page=25');
    });

    it('does not override a page size the query already states', function (): void {
        fakeIms(categoryPage(page: 1, lastPage: 1));

        ims()->categories()->lazy(Query::make()->perPage(5))->all();

        expect(sentRequest()->url())->toContain('per_page=5');
    });

    it('fetches nothing until the collection is walked', function (): void {
        fakeIms(categoryPage(page: 1, lastPage: 3));

        $lazy = ims()->categories()->lazy();

        expect(Http::recorded())->toHaveCount(0);

        $lazy->first();

        expect(Http::recorded())->toHaveCount(1);
    });

    it('stops early when the caller stops', function (): void {
        fakeImsSequence([
            Http::response(categoryPage(page: 1, lastPage: 3)),
            Http::response(categoryPage(page: 2, lastPage: 3)),
        ]);

        $first = ims()->categories()->lazy()->take(3)->all();

        expect($first)->toHaveCount(3)
            ->and(Http::recorded())->toHaveCount(2);
    });

    it('hands each record to a callback', function (): void {
        fakeImsSequence([
            Http::response(categoryPage(page: 1, lastPage: 2)),
            Http::response(categoryPage(page: 2, lastPage: 2)),
        ]);

        $seen = [];

        ims()->categories()->each(static function (Category $category) use (&$seen): void {
            $seen[] = $category->id;
        });

        expect($seen)->toBe([1, 2, 3, 4]);
    });

    it('syncs on updated_since', function (): void {
        fakeIms(categoryPage(page: 1, lastPage: 1));

        ims()->categories()->since('2026-12-01T00:00:00Z')->all();

        expect(sentRequest()->url())->toContain('updated_since=2026-12-01T00%3A00%3A00Z');
    });
});

it('asks for every record in one answer with per_page=all', function (): void {
    fakeIms('products');

    $products = ims()->products()->all();

    expect(sentRequest()->url())->toContain('per_page=all')
        ->and($products->first())->toBeInstanceOf(Product::class);
});

it('answers a page as the rows IMS sent, not a cast of its own', function (): void {
    fakeIms(categoryPage(page: 1, lastPage: 1));

    $rows = ims()->categories()->list()->toArray();

    expect($rows)->toBe([
        ['id' => 1, 'name' => 'Category 1', 'is_active' => true],
        ['id' => 2, 'name' => 'Category 2', 'is_active' => true],
    ]);
});
