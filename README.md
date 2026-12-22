<div align="center">
    <h1>Avonez Ims Laravel Client</h1>
</div>

<p align="center">
    <a href="https://packagist.org/packages/avonez-tech/avonez-laravel-ims-client"><img src="https://img.shields.io/packagist/v/avonez-tech/avonez-laravel-ims-client.svg?style=flat-square" alt="Packagist"></a>
    <a href="https://packagist.org/packages/avonez-tech/avonez-laravel-ims-client"><img src="https://img.shields.io/packagist/php-v/avonez-tech/avonez-laravel-ims-client.svg?style=flat-square" alt="PHP from Packagist"></a>
    <a href="https://packagist.org/packages/avonez-tech/avonez-laravel-ims-client"><img src="https://badge.laravel.cloud/badge/avonez-tech/avonez-laravel-ims-client?style=flat" alt="Laravel versions"></a>
    <a href="https://github.com/avonez-tech/avonez-laravel-ims-client/actions"><img alt="GitHub Workflow Status (main)" src="https://img.shields.io/github/actions/workflow/status/avonez-tech/avonez-laravel-ims-client/tests.yml?branch=main&label=Tests&style=flat-square"></a>
    <a href="https://packagist.org/packages/avonez-tech/avonez-laravel-ims-client"><img src="https://img.shields.io/packagist/dt/avonez-tech/avonez-laravel-ims-client.svg?style=flat-square" alt="Total Downloads"></a>
</p>

A Laravel client for the Avonez IMS API: one `ApiHelper` per entity, typed
readonly data objects for everything IMS answers with, and a single connection
that handles the token, the branch, retries, rate limits and caching.

```php
use AvonezImsClient\AvonezImsClient\Facades\Ims;

$product = Ims::products()->findBySku('SW-750');

$sale = Ims::forBranch(2)->sales()->create([
    'customer_id' => 18,
    'currency' => 'NPR',
    'items' => [
        ['product_id' => $product->id, 'quantity' => 2, 'measurement_unit' => 'count-pcs'],
    ],
]);

$sale->sale->reference;   // SALE-000412
$sale->warnings;          // what IMS had to say about recording it
```

## Installation

You can install the package via Composer:

```bash
composer require avonez-tech/avonez-laravel-ims-client
```

The client supports Guzzle 7.9+ and Guzzle 8. Guzzle 8 also requires a Laravel
version that supports it; Laravel 12 and earlier Laravel 13 releases require
Guzzle 7. If Composer reports that Guzzle is locked to an incompatible version,
use `composer require avonez-tech/avonez-laravel-ims-client --with-all-dependencies`
to allow compatible dependencies to update.

Publish the configuration file:

```bash
php artisan vendor:publish --tag="avonez-ims-laravel-client-config"
```

Then put your IMS address and key in `.env`:

```dotenv
IMS_URL=https://ims.test
IMS_TOKEN=ims_your_api_key_here
```

That is all the configuration the package needs. Everything else has a default.

## Configuration

Every setting reads from the environment, so nothing has to be edited in
`config/avonez-ims-laravel-client.php` to go to production.

| Variable | Default | What it does |
| --- | --- | --- |
| `IMS_URL` | `https://ims.test` | Where IMS is. |
| `IMS_TOKEN` | — | The API key. Required. |
| `IMS_PREFIX` | `api/v1` | The API path prefix. |
| `IMS_BRANCH` | — | A branch id or slug to work in by default. |
| `IMS_USER` | — | A user id to attribute movements to by default. |
| `IMS_TIMEOUT` | `30` | Seconds to wait for an answer. |
| `IMS_CONNECT_TIMEOUT` | `10` | Seconds to wait for the connection. |
| `IMS_THROW` | `true` | Throw on a refusal. False answers null instead. |
| `IMS_RETRY_TIMES` | `3` | Attempts, including the first. |
| `IMS_RETRY_SLEEP` | `500` | Milliseconds before the second attempt; it doubles after that. |
| `IMS_CACHE` | `true` | Cache the reference endpoints. |
| `IMS_CACHE_STORE` | — | Which cache store to use. The default store otherwise. |
| `IMS_CACHE_PREFIX` | `avonez-ims` | Cache key prefix. |
| `IMS_CACHE_TTL` | `3600` | Seconds a reference answer is kept. |
| `IMS_PER_PAGE` | `100` | Page size asked for. IMS allows up to 200. |

## Reading and writing

Reach the client through the `Ims` facade, the `AvonezImsClient` facade, or by
injecting `AvonezImsClient\AvonezImsClient\AvonezImsClient`.

```php
use AvonezImsClient\AvonezImsClient\AvonezImsClient;
use AvonezImsClient\AvonezImsClient\Facades\Ims;

Ims::categories()->list();                       // one page
Ims::categories()->all();                        // every record, one request
Ims::categories()->lazy();                       // every record, a page at a time
Ims::categories()->find(4);                      // by id
Ims::categories()->findByExternalId('SHOP-12');  // by your own id
Ims::categories()->search('drink');
Ims::categories()->create(['name' => 'Beverages']);
Ims::categories()->update(4, ['name' => 'Soft drinks']);
Ims::categories()->delete(4);
Ims::categories()->restore(4);

app(AvonezImsClient::class)->products()->all();  // the same client, injected
```

### The helpers

| Group | Helper | Reached by |
| --- | --- | --- |
| Getting started | `MeApiHelper` | `Ims::me()` |
| | `BranchApiHelper` | `Ims::branches()` |
| | `MeasurementUnitApiHelper` | `Ims::measurementUnits()` |
| | `CurrencyApiHelper` | `Ims::currencies()` |
| | `FiscalYearApiHelper` | `Ims::fiscalYears()` |
| | `SettingApiHelper` | `Ims::settings()` |
| | `EnumApiHelper` | `Ims::enums()` |
| Catalogue | `CategoryApiHelper` | `Ims::categories()` |
| | `BrandApiHelper` | `Ims::brands()` |
| | `ProductTypeApiHelper` | `Ims::productTypes()` |
| | `ProductApiHelper` | `Ims::products()` |
| | `ProductVariantApiHelper` | `Ims::productVariants()` |
| | `SubItemApiHelper` | `Ims::subItems()` |
| | `RecipeApiHelper` | `Ims::recipes()` |
| | `BundleApiHelper` | `Ims::bundles()` |
| | `AddOnApiHelper` | `Ims::addOns()` |
| Files | `MediaApiHelper` | `Ims::media()` |
| People | `CustomerApiHelper` | `Ims::customers()` |
| | `SupplierApiHelper` | `Ims::suppliers()` |
| Where stock is kept | `StorageAreaApiHelper` | `Ims::storageAreas()` |
| | `InventoryLocationApiHelper` | `Ims::inventoryLocations()` |
| Charges, taxes, discounts | `TaxApiHelper` | `Ims::taxes()` |
| | `ChargeApiHelper` | `Ims::charges()` |
| | `DiscountApiHelper` | `Ims::discounts()` |
| Stock | `StockApiHelper` | `Ims::stock()` |
| | `InventoryApiHelper` | `Ims::inventories()` |
| Selling | `SaleApiHelper` | `Ims::sales()` |
| | `SaleReturnApiHelper` | `Ims::saleReturns()` |
| Buying | `PurchaseApiHelper` | `Ims::purchases()` |
| | `PurchaseReturnApiHelper` | `Ims::purchaseReturns()` |
| Money | `PaymentApiHelper` | `Ims::payments()` |
| Moving stock between branches | `TransferApiHelper` | `Ims::transfers()` |
| Counting stock | `StockTakeApiHelper` | `Ims::stockTakes()` |
| Reports | `ReportApiHelper` | `Ims::reports()` |

Each helper also carries the methods its own entity deserves — `Ims::stock()->low()`,
`Ims::inventories()->writeOff(...)`, `Ims::sales()->recordReturn(...)`,
`Ims::transfers()->dispatch(...)`, `Ims::stockTakes()->post(...)`,
`Ims::reports()->profitLoss(...)`.

### Shaping a call

Every shaping method answers with a new client, so one call can never leak
into the next.

```php
Ims::forBranch(2)->sales()->list();          // in one branch
Ims::acrossBusiness()->stock()->all();       // the whole business
Ims::asUser(3)->inventories()->adjust(1, 98);// attributed to a user
Ims::withToken($tenant->ims_key)->me()->get();
Ims::perPage(200)->products()->lazy();
Ims::fresh()->settings()->all();             // skip the cache

Ims::withIdempotencyKey("till-3-basket-{$basket->id}")
    ->sales()->create($payload);             // safe to send twice
```

A till that loses its connection halfway through recording a sale cannot tell
whether the sale was recorded. Send an `Idempotency-Key` of your own — one per
logical operation, the basket rather than the attempt — and IMS answers a
repeat with the first request's answer instead of selling the basket twice.
The same key with a different body is a `422`, because it means the key was
reused for a second operation; a first attempt still in flight is a `409`,
which is not the same as one that failed. Keys are remembered for 24 hours,
and only a `POST` is remembered at all.

### Queries

`Query` writes the query string IMS expects, so brackets, comma lists and
booleans are not something to remember. Any helper that takes a query also
takes a plain array.

```php
use AvonezImsClient\AvonezImsClient\Support\Query;

Ims::products()->list(
    Query::make()
        ->filter('category_id', 4)
        ->filter('is_active', true)
        ->search('spring water')
        ->include('productVariants', 'brand')
        ->sort('-updated_at')
        ->perPage(100)
);

Ims::categories()->list(['filter[parent_category_id]' => null]);  // the top of the tree

Ims::reports()->sales(fiscalYear: Ims::fiscalYears()->current()?->id);
```

### Data objects

Every answer comes back as a readonly object with typed properties, so your
editor knows what is there. A relation IMS did not load reads as `null` or as
an empty list rather than breaking, and the untouched payload is always on
`toArray()`.

```php
$product = Ims::products()->find(12);

$product->name;                      // string
$product->baseMeasurementUnit;       // ?string
$product->priceIn('NPR')?->amount;   // ?string
$product->isTrashed();               // bool
$product->toArray();                 // exactly what IMS sent
```

Figures are strings, as IMS sends them, so nothing is rounded on the way in.
A figure that cannot honestly be stated comes back `null` rather than zero.

### Enums

IMS's own vocabularies are PHP enums — `PaymentMethod`, `PaymentStatus`,
`PaymentState`, `InventoryAction`, `WastageReason`, `TransferStatus`,
`StockTakeStatus`, `AdjustmentType`, `AdjustmentKind`, `ChargeScope`, `DiscountApplication`,
`TaxType`, `AttachmentType`, `PayableType`, and the report vocabularies. A
value this package does not know yet reads as `null` and stays readable on the
raw payload, so a new IMS value never breaks an older client.

```php
use AvonezImsClient\AvonezImsClient\Enums\WastageReason;

$writeOff = Ims::inventories()->writeOff(318, 2, WastageReason::Damaged);

$writeOff->inventory->quantity;   // what is left in the batch
$writeOff->cost();                // what the write-off cost

Ims::enums()->values('payment_method');       // straight from IMS
Ims::enums()->accepts('payment_method', 'cash');
```

## Files, and the extras sold with something

A file is uploaded once and pointed at from everywhere it belongs, by id:

```php
use AvonezImsClient\AvonezImsClient\Data\Media\Media;

$photo = Ims::media()->upload($request->file('photo'), name: 'Bottle, 750ml');

Ims::products()->update(11, ['media' => [
    Media::attachment($photo->id, sortOrder: 0),
]]);
```

`media` takes the same shape on a product, a variant, a brand, a category, a
product type, a sub-item, a bundle, a payment, a sale and a purchase, and reads
back on each with `include('media')`. Sending the list replaces what is
attached: an empty list takes every file off, and leaving the key out keeps
what is there. So the receipt handed over at the counter and the delivery note
that came with a purchase are filed against the document itself:

```php
Ims::forBranch(2)->sales()->create([
    'customer_id' => 18,
    'items' => [...],
    'media' => [Media::attachment($receipt->id)],
]);
```

Replacing the file behind a record replaces it **everywhere** it is shown —
that is the point of a shared library, and why there is no way to replace one
"just here". Deleting is final; there is no `restore()`, because a row whose
file has gone points at nothing.

```php
Ims::media()->replace($photo->id, $request->file('photo'));  // everywhere
Ims::media()->rename($photo->id, 'bottle-front');            // the record only
Ims::media()->images();                                      // only the pictures
Ims::media()->download($photo->id);                          // the bytes
```

A file's `url` is `GET /media/{id}/download` on the API itself rather than a
public link, and it answers only to a caller holding the key — so a browser
sent straight to it reads nothing. Fetch the bytes with `download()` and serve
them from a route of your own:

```php
Route::get('/photo/{id}', function (int $id) {
    $file = Ims::media()->find($id);

    return response(Ims::media()->download($id), 200, [
        'Content-Type' => $file->mimeType,
    ]);
});
```

Add-ons are the optional extras a customer may have with something — a sauce
with a meal, gift wrap with a gift. One is written once and offered many
times, so correcting its price corrects it everywhere, and a document already
sold keeps the money it was charged.

```php
Ims::addOns()->create([
    'name' => 'Extra cheese',
    'sales_price' => [[
        'amount' => 50, 'currency' => 'NPR',
        'quantity' => 1, 'measurement_unit' => 'count-pcs',
    ]],
    'products' => [11],            // where it is offered
    'external_id' => 'SHOP-ADDON-2',
]);
```

A variant inherits its product's add-ons rather than overriding them, so a
till showing extras reads `effectiveAddOns` — the variant's own plus its
product's — and not `addOns`.

## Pagination and syncing

```php
$page = Ims::products()->list();      // Paginated: ->data, ->meta, ->links
$page->meta->total;
$page->hasMorePages();

Ims::products()->lazy()->each(fn ($product) => /* ... */);   // follows links.next
Ims::products()->each(fn ($product) => /* ... */);           // the same, in one line

foreach (Ims::products()->since($lastSyncedAt) as $product) {
    // only what changed
}
```

`lazy()` holds one page in memory at a time, so a catalogue of any size can be
walked. `all()` asks IMS for everything in one answer, which is right for a
reference list and wrong for a catalogue.

## Errors

By default a refusal throws, typed by what went wrong:

| Exception | When |
| --- | --- |
| `ImsValidationException` | 422 — read `errors()` and `errorFor('field')` |
| `ImsAuthenticationException` | 401 — the key is not valid |
| `ImsAuthorizationException` | 403 — the key may not do that |
| `ImsNotFoundException` | 404 |
| `ImsRateLimitException` | 429 — read `retryAfter()` |
| `ImsServerException` | 5xx |
| `ImsConnectionException` | IMS could not be reached |
| `ImsConfigurationException` | no token or no url configured |

All of them extend `ImsException`, which carries `status()`, `body()`,
`errors()`, `errorFor()`, `method()` and `url()` beside the usual
`getMessage()`.

```php
use AvonezImsClient\AvonezImsClient\Exceptions\ImsValidationException;

try {
    Ims::categories()->create(['name' => '']);
} catch (ImsValidationException $e) {
    $e->errorFor('name');   // 'The name field is required.'
}
```

Or turn throwing off and read the reason afterwards — useful in a queue job
that should record a failure rather than blow up:

```php
$categories = Ims::lenient()->categories();

$category = $categories->find(99);      // null

$categories->failure()?->isNotFound();  // true
$categories->failure()?->status();      // 404
$categories->failure()?->errors();      // the field errors, on a 422
```

Set `IMS_THROW=false` to make that the default for the whole application.

### What the plan allows

The business's plan decides what the API will do, and IMS answers in the same
three ways its own screens do. None of it is a permission problem, and none of
it is worth retrying.

- **A feature the plan does not carry** is a `403`
  (`ImsAuthorizationException`) on the endpoints that are only about it —
  storage areas, transfers, stock takes, recipes, reports — and a `422`
  against the field where it is one part of a larger request: a `barcode` on a
  product, `reorder_level` on a product or a variant, `taxes` on a batch, a
  shelf on a batch or a purchase line, `storage_area_ids` when listing a stock
  take's batches. A request that does not mention the field is unaffected,
  which is what keeps a working integration working when a business drops a
  feature it was not using.
- **A limit with no room left** — one more product, one more storage area —
  is a `422` against the field, the way the screens refuse the Create button.
  Amending is never refused: send the same `external_id` again and the record
  it names is corrected, which is what a catalogue sync does every run.
- **A meter** — sales, purchases, prints — refuses nothing, because a count
  that stopped a sale would stop a shop trading over a billing question.

`Ims::me()->hasFeature('stock-take')` reports what the plan carries, so a
client can hide what it cannot use rather than discover it at the counter. How
much of a limit is left and what a meter has counted are not in this API: they
belong to the subscription service that sells the plan.

### Retries and rate limits

A connection that never arrived, a 429 and a 5xx are tried again, backing off
and honouring IMS's `Retry-After`. A 422 or a 404 is never tried again, because
the answer would be the same. IMS allows 600 requests a minute.

A POST is the exception. Where the answer went missing, the sale may well have
been recorded, so sending it again would record it twice: a POST is tried again
only when it carried an `Idempotency-Key`, which lets IMS recognise the repeat.
A 429 arrives before IMS did anything, so that one is always waited out.

## Caching

The endpoints that rarely change — `me`, `branches`, `measurement-units`,
`currencies`, `fiscal-years`, `settings`, `enums` and the list of reports —
are cached for an hour. Nothing that moves is ever cached. The cache key includes the url, the
token and the branch, so two tenants never read each other's answers.

```php
Ims::fresh()->branches()->all();   // go to IMS regardless
Ims::flushCache();                 // after rotating a key, or a setting change
```

## Testing

The client goes through Laravel's HTTP client, so `Http::fake()` is all a test
needs:

```php
use Illuminate\Support\Facades\Http;

Http::fake([
    'https://ims.test/*' => Http::response(['data' => [['id' => 1, 'name' => 'Drink']]]),
]);

expect(Ims::categories()->list()->first()->name)->toBe('Drink');
```

## Worth knowing

- **`find()` can answer with a withdrawn record.** IMS's show endpoints return
  soft-deleted records, so check `isTrashed()` where it matters.
- **Money is never summed across currencies.** Every figure belongs to one
  currency; ask for the one you want with `currency` on a report, or read the
  per-currency map on an account.
- **A sale is never refused for want of stock.** What the batches could not
  cover is made from the product's recipe, or admitted as unaccounted stock,
  and IMS says so in `warnings`. Surface them.
- **Deleting a sale or a purchase voids it**, and requires a reason.
- **What a sale or a purchase still owes stands against it as credit.** IMS
  holds the unpaid remainder as one pending `credit` payment and keeps it equal
  to what is left, so a document's `payments` can hold a row this client never
  recorded, and that row goes when the document is square. Read what is owed
  off `settlement`, never off the payments.
- **A fiscal year reads a report without knowing its dates.** Pass
  `fiscalYear:` to any report and it settles the span on its own; `from` and
  `until` are then ignored, and `$report->fiscalYearIds()` says which years
  were actually read.
- **A till that may send the same sale twice should carry a key.** A POST is
  not retried on its own, because a missing answer does not mean a missing
  sale; `withIdempotencyKey()` makes the repeat safe, and IMS then answers the
  first result rather than recording a second sale.
- **Replacing a file replaces it everywhere** it is shown, and deleting one is
  final. A file's `url` takes the key, like every other call, so the bytes are
  fetched with `download()` rather than linked to from a page.
- **An endpoint this package has not wrapped yet** is still reachable:
  `Ims::connection()->get('some/new/endpoint')->data()`.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Thank you for considering contributing to Avonez Ims Laravel Client! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [AvonezTech](https://github.com/avonez-tech)
- [All Contributors](../../contributors)

## License

Avonez Ims Laravel Client is open-sourced software licensed under the [MIT license](LICENSE.md).
