---
name: avonez-ims-laravel-client-development
description: >
  Configure and apply the Avonez Ims Laravel Client package in Laravel applications.
license: MIT
metadata:
  author: AvonezTech
---

# Avonez Ims Laravel Client

Use this skill when a Laravel application needs to read from or write to an
Avonez IMS through the `avonez-tech/avonez-laravel-ims-client` package.

## Primary Goal

- apply the `avonez-tech/avonez-laravel-ims-client` package's public API in the smallest correct way

## Workflow

### 1. Inspect the Laravel app context

- confirm the app is a Laravel project (`^12.0` or `^13.0`, PHP `^8.3`)
- check whether `config/avonez-ims-laravel-client.php` is published and whether `IMS_URL` and `IMS_TOKEN` are set
- inspect the target code paths where IMS data is needed

### 2. Configure the connection

```bash
composer require avonez-tech/avonez-laravel-ims-client
php artisan vendor:publish --tag="avonez-ims-laravel-client-config"
```

- Guzzle 7.9+ and 8 are supported where the Laravel version permits them; if a
  lock file prevents installation, add `--with-all-dependencies` to the require command

```dotenv
IMS_URL=https://ims.test
IMS_TOKEN=ims_your_api_key_here
```

- `IMS_TOKEN` is the only required value; everything else has a default
- optional: `IMS_BRANCH`, `IMS_USER`, `IMS_PREFIX`, `IMS_TIMEOUT`, `IMS_CONNECT_TIMEOUT`,
  `IMS_THROW`, `IMS_RETRY_TIMES`, `IMS_RETRY_SLEEP`, `IMS_CACHE`, `IMS_CACHE_STORE`,
  `IMS_CACHE_PREFIX`, `IMS_CACHE_TTL`, `IMS_PER_PAGE`
- publish tags: `avonez-ims-laravel-client` and `avonez-ims-laravel-client-config` (same files)
- the package registers no routes, migrations, views or commands

### 3. Apply the package's public API

Reach the client through the `Ims` facade, the `AvonezImsClient` facade, or by
injecting `AvonezImsClient\AvonezImsClient\AvonezImsClient`.

```php
use AvonezImsClient\AvonezImsClient\Facades\Ims;

$products = Ims::products()->list();              // one page
$product = Ims::products()->findBySku('SW-750');  // or find(), findByExternalId()
```

One helper per entity, each reached by a method on the client:

- getting started: `me()`, `branches()`, `measurementUnits()`, `currencies()`, `fiscalYears()`, `settings()`, `enums()`
- catalogue: `categories()`, `brands()`, `productTypes()`, `products()`, `productVariants()`, `subItems()`, `recipes()`, `bundles()`, `addOns()`
- files: `media()`
- people: `customers()`, `suppliers()`
- where stock is kept: `storageAreas()`, `inventoryLocations()`
- charges, taxes, discounts: `taxes()`, `charges()`, `discounts()`
- stock: `stock()`, `inventories()`
- selling: `sales()`, `saleReturns()`
- buying: `purchases()`, `purchaseReturns()`
- money: `payments()`
- moving stock between branches: `transfers()`
- counting stock: `stockTakes()`
- reports: `reports()`

Most helpers carry `list()`, `all()`, `lazy()`, `each()`, `since()`, `search()`,
`find()`, `findByExternalId()`, `create()`, `update()`, `delete()` and `restore()`.

What a sale or a purchase has not been paid for stands against it as one
pending `credit` payment that IMS holds there and keeps equal to the remainder.
Read what is owed off `$sale->settlement`, never off `$sale->payments`, which
can hold a row the app never sent and which goes when the document is square.

Shape a call with a method that answers a new client, so nothing leaks into the next call:

```php
Ims::forBranch(2)->sales()->create($payload);   // branch-scoped work
Ims::acrossBusiness()->stock()->all();          // whole business
Ims::asUser(3)->inventories()->adjust(1, 98);   // attribute the movement
Ims::withToken($tenant->ims_key)->me()->get();  // multi-tenant
Ims::perPage(200)->products()->lazy();          // page size while walking
Ims::fresh()->settings()->all();                // skip the cache

Ims::withIdempotencyKey("till-3-basket-{$basket->id}")->sales()->create($payload);
```

Send `withIdempotencyKey()` on any write a client might send twice: a till that
lost its connection cannot tell whether the sale was recorded. IMS answers a
repeat of the same key with the first answer; the same key with a different
body is a `422`, and a first attempt still in flight is a `409`.

Without a key a POST is never sent again by the client after a timeout or a
500, because a missing answer does not mean a missing sale. The write either
carries a key or is reported to whoever can check IMS.

Build queries with `Query`, or pass a plain array:

```php
use AvonezImsClient\AvonezImsClient\Support\Query;

Ims::products()->list(
    Query::make()->filter('category_id', 4)->include('brand')->sort('-updated_at')->perPage(100)
);
```

### 4. Handle refusals, and what the plan allows

A refusal throws by default, typed: `ImsValidationException` (422, with
`errors()` and `errorFor()`), `ImsAuthenticationException`,
`ImsAuthorizationException`, `ImsNotFoundException`, `ImsRateLimitException`
(with `retryAfter()`), `ImsServerException`, `ImsConnectionException`,
`ImsConfigurationException` — all extending `ImsException`.

The business's plan decides what IMS will do, and it answers in three ways.
None of them is worth retrying:

- a feature the plan does not carry is a **403** on the endpoints that are only
  about it (storage areas, transfers, stock takes, recipes, reports), and a
  **422 against the field** where it is part of a larger request — `barcode` or
  `sku` on a product, `reorder_level`, `taxes`/`charges`/`discounts`, a shelf on
  a purchase line, `storage_area_ids` on a stock take. Leave the field out and
  the request is unaffected, which is what keeps an integration working when a
  business drops a feature it was not using.
- a limit with no room left (one more product, one more storage area) is a
  **422 against the field**. Amending is never refused, so a sync that sends the
  same `external_id` keeps working.
- a meter (sales, purchases, prints) refuses nothing.

Read `Ims::me()->hasFeature('stock-take')` before building a flow on a feature,
and hide what the plan does not carry rather than discovering it at the counter.

For a queue job that should record a failure rather than blow up:

```php
$helper = Ims::lenient()->categories();

$category = $helper->find(99);          // null
$helper->failure()?->isNotFound();      // true
$helper->failure()?->errors();          // field errors on a 422
```

Set `IMS_THROW=false` to make that the application default.

### 5. Walk large sets and sync

```php
Ims::products()->each(fn ($product) => /* ... */);       // follows links.next, one page in memory
foreach (Ims::products()->since($lastSyncedAt) as $p) {} // only what changed
```

Use `all()` only for small reference lists: it asks IMS for everything in one answer.

### 6. Attach files, and offer extras

A file is uploaded once and pointed at from everywhere it belongs, by id:

```php
use AvonezImsClient\AvonezImsClient\Data\Media\Media;

$photo = Ims::media()->upload($request->file('photo'), name: 'Bottle, 750ml');

Ims::products()->update(11, ['media' => [Media::attachment($photo->id, sortOrder: 0)]]);
```

- `media` works the same on products, variants, brands, categories, product
  types, sub-items, bundles, payments, sales and purchases, and reads back with
  `include('media')` — so the receipt taken at the counter and the delivery note
  that came with a purchase are filed against the document itself
- sending the list replaces it; an empty list takes every file off
- `Ims::media()->replace($id, $file)` replaces the file **everywhere** it is
  shown; `rename()` touches only the record; deleting is final, with no restore
- `upload()` takes an `UploadedFile`, a path or any `SplFileInfo`;
  `uploadContents($bytes, 'label.pdf')` sends bytes the app rendered itself
- IMS accepts jpeg, png, webp, gif, svg and pdf, up to 12 MB
- a file's `url` is `GET /media/{id}/download` on the API and takes the key, so
  a page cannot link to it: read the bytes with `Ims::media()->download($id)`
  and serve them from a route of the app's own

Add-ons are the optional extras sold with something, written once and offered
on many products:

```php
Ims::addOns()->create([
    'name' => 'Extra cheese',
    'sales_price' => [['amount' => 50, 'currency' => 'NPR', 'quantity' => 1, 'measurement_unit' => 'count-pcs']],
    'products' => [11],
    'external_id' => 'SHOP-ADDON-2',
]);
```

A variant inherits its product's add-ons rather than overriding them, so a till
showing extras reads `$variant->effectiveAddOns`, not `$variant->addOns`.
Products and variants also take `add_ons` on a write, which replaces the list.

### 7. Read reports by fiscal year

```php
$year = Ims::fiscalYears()->current();

$report = Ims::reports()->profitLoss(fiscalYear: $year?->id);
$report->fiscalYearIds();        // the years IMS actually read
```

- a named year settles the span, so `from` and `until` are ignored
- several years read as one period: `fiscalYear: [1, 2]`
- an installation that has named no years answers an empty list, and reports are
  then asked about dates as before
- `sales()` and `purchases()` group by `period`, `product`, `category` or `party`

### 8. Test the integration in the consuming app

The client goes through Laravel's HTTP client, so fake it:

```php
use Illuminate\Support\Facades\Http;

Http::fake([
    'https://ims.test/*' => Http::response(['data' => [['id' => 1, 'name' => 'Drink']]]),
]);

expect(Ims::categories()->list()->first()->name)->toBe('Drink');
```

An upload is a multipart request, so assert on `sentRequest()->data()` entries
rather than on a JSON body.

## Rules, References, and Templates

Read before executing:

- `README.md` — configuration table, helper map, errors, caching, pagination
- `config/avonez-ims-laravel-client.php` — every setting, commented
- `src/AvonezImsClient.php` — the shaping methods and every helper accessor
- `src/Support/Query.php` — the query builder
- `src/Enums/` — IMS's vocabularies as PHP enums

## Examples

- A till posting a sale: `Ims::forBranch($branch)->asUser($user)->withIdempotencyKey($key)->sales()->create($payload)`, then surface `$result->warnings` — a sale is never refused for want of stock, and IMS says what it had to make up.
- A nightly catalogue sync: `Ims::products()->since($lastRun)` into an upsert, keying on `external_id` so IMS stays the system of record.
- A product gallery: `Ims::media()->images()` for the library, and `include('media')` on a product for what it shows.
- A stock dashboard: `Ims::forBranch($branch)->stock()->low()` beside `Ims::reports()->profitLoss(fiscalYear: Ims::fiscalYears()->current()?->id)`.

## Anti-patterns

- do not build IMS requests by hand with `Http::` — use the helpers, so the token, branch, retries and caching are handled in one place
- do not read a figure as a float and round it: IMS sends money as strings, and `null` means unknowable, not zero
- do not treat `find()` as live-only: IMS returns soft-deleted records, so check `isTrashed()`
- do not call `all()` on a catalogue — use `lazy()` or `each()`
- do not send a field the plan does not carry "just in case": an unmentioned field is never refused, while a mentioned one is a 422
- do not re-post a sale, a payment or any other write after a timeout unless it carried an `Idempotency-Key`: ask IMS what it holds instead
- do not read `inventories()->writeOff()` as a batch — it answers a `WriteOffResult`, with the batch on `->inventory`, the movement on `->log` and `->cost()` for what it cost
- do not retry a 403, a 422 or a 409 — the first two are the plan's answer, and the third means the first attempt is still running
- do not re-upload a file to change it on one record: replacing a file replaces it everywhere, so upload another and attach that instead
- do not cache IMS answers yourself: the reference endpoints are already cached, and nothing that moves should be
- do not document package internals here; keep the skill focused on adoption in Laravel apps
