# Release Notes

## [Unreleased](https://github.com/avonez-tech/avonez-laravel-ims-client/compare/Namespace fix...HEAD)

### Added

- `Ims::media()->download()` for the bytes behind a file, which IMS now answers
  at `GET /media/{id}/download`. A record's `url` points there rather than at
  the panel's own route, and it takes the key like every other call — so a page
  showing a picture serves it from a route of its own.
- `description` on a brand, a category, a customer, a supplier, a storage area
  and a shelf, which IMS now states and takes, and on a setting and its group,
  which it had been stating all along.
- `isActive` on a recipe line, and `filter[is_active]` to read only the lines
  in use or only the paused ones. A paused line stays on the recipe and is
  skipped when the product is made.
- `media` on a sale and on a purchase: the receipt, the delivery note or the
  invoice is attached to the document itself the way it is to a product, and
  reads back with `include('media')`. `findWithEverything()` asks for it.
- `Ims::media()` for the business's media library: `upload()` (an `UploadedFile`,
  a path or any `SplFileInfo`), `uploadContents()`, `replace()`, `rename()`,
  `list()`, `images()`, `find()` and `delete()`, with a `Media` data object.
  Attach a file to a product, variant, brand, category, product type, sub-item,
  bundle or payment by sending `media`, which `Media::attachment()` shapes, and
  read it back with `include('media')`.
- `Ims::addOns()` for the extras sold with something — full CRUD, `restore()`,
  and an `AddOn` data object with `priceIn()`. Products and variants now read
  `addOns`, and a variant also reads `effectiveAddOns`: its own extras plus its
  product's, which is what a till showing extras has to read.
- `Ims::fiscalYears()` — `all()`, `current()`, `find()` and `covering()` — and a
  `fiscalYear:` argument on every report, which settles the span without a
  client having to know when a year starts. `Report::fiscalYearIds()` says which
  years IMS actually read, and `Query::fiscalYear()` sends them as the list IMS
  expects.
- `withIdempotencyKey()` on the client and on every helper, so a write that a
  till may send twice is recorded once.
- `ReportGrouping::Category`, which the sales and purchases reports now cut by.
- `SettingGroup::$scope` and `$managedIn`: where a group's values were set, and
  which panel changes them.
- `AdjustmentKind` — `Discount`, `Charge`, `Tax` — the vocabulary IMS answers on
  a document's adjustment lines.

### Changed

- A sale or a purchase that has not been paid for in full now carries the
  remainder as one pending `credit` payment, which IMS holds against the
  document itself and keeps equal to what is left. Nothing in this client
  records it and nothing has to: `settlement` is where what is owed is read,
  and a document's `payments` may hold a row the client never sent.
- `hasFeature()` reports switches and nothing else, which is what `GET /me` now
  answers with. A limit with no room left — one more product, one more storage
  area — is still told as a 422 against the field of the create that would have
  gone over; how much of a limit is left belongs to the subscription service.
- The reference endpoints cached for an hour now include `fiscal-years`.
- The connection sends a multipart body where IMS takes a file, and spoofs the
  method IMS routes it under, because PHP reads an uploaded file out of a POST
  and nothing else.
- The report methods take `fiscalYear` before their trailing `$query`, so a call
  that passed `$query` positionally has to name it instead.

### Fixed

- `inventories()->writeOff()` answered a batch with an id of 0 and nothing else:
  IMS answers the written-down batch *and* the log it wrote, so the call now
  answers a `WriteOffResult` with `inventory`, `log` and a `cost()` of what was
  written off. A caller reading the batch back wants `->inventory`.
- A POST is no longer sent again after a timeout or a 500 unless it carried an
  `Idempotency-Key`, so a sale is not recorded twice where the answer, and not
  the sale, is what went missing. A 429 is still waited out and retried.
- A sale's or a purchase's returns and payments are asked for whole. They are
  paginated at the server, so a document with more than a page of either read
  short and quietly lost the rest.
- A page answers `toArray()` as the rows IMS sent, like every data object does,
  rather than a cast of the object's own properties.

## [Namespace fix](https://github.com/avonez-tech/avonez-laravel-ims-client/compare/v1.0.0...Namespace fix) - 2026-12-09

<!-- Release notes generated using configuration in .github/release.yml at main -->
**Full Changelog**: https://github.com/AvonezTech/avonez-laravel-ims-client/compare/v1.0.0...v1.0.1

## [v1.0.0](https://github.com/avonez-tech/avonez-laravel-ims-client/compare/...v1.0.0) - 2026-12-10

First release: a complete client for the Avonez IMS API.

### Added

- A client for the whole Avonez IMS API: one `ApiHelper` per entity, reached from
  `AvonezImsClient` or the shorter `Ims` facade — `me`, `branches`,
  `measurementUnits`, `currencies`, `settings`, `enums`, `categories`, `brands`,
  `productTypes`, `products`, `productVariants`, `subItems`, `recipes`, `bundles`,
  `customers`, `suppliers`, `storageAreas`, `inventoryLocations`, `taxes`,
  `charges`, `discounts`, `stock`, `inventories`, `sales`, `saleReturns`,
  `purchases`, `purchaseReturns`, `payments`, `transfers`, `stockTakes` and
  `reports`.
- Configuration for the server, the key and everything around them, every value
  readable from the environment: `IMS_URL`, `IMS_TOKEN`, `IMS_PREFIX`,
  `IMS_BRANCH`, `IMS_USER`, `IMS_TIMEOUT`, `IMS_CONNECT_TIMEOUT`, `IMS_THROW`,
  `IMS_RETRY_TIMES`, `IMS_RETRY_SLEEP`, `IMS_CACHE`, `IMS_CACHE_STORE`,
  `IMS_CACHE_PREFIX`, `IMS_CACHE_TTL` and `IMS_PER_PAGE`. Published under the
  `avonez-ims-laravel-client` and `avonez-ims-laravel-client-config` tags.
- Typed readonly data objects for everything IMS answers with, each keeping the
  untouched payload on `toArray()`, and each tolerant of a relation IMS did not
  load.
- IMS's vocabularies as string-backed PHP enums, with a value this package does
  not know yet reading as `null` rather than breaking.
- Immutable shaping on the client and on every helper: `forBranch()`,
  `acrossBusiness()`, `asUser()`, `withToken()`, `withUrl()`, `lenient()`,
  `throwing()`, `fresh()` and `perPage()`.
- A `Query` builder for IMS's filters, search, includes, sorting, paging,
  `updated_since`, date spans and soft-delete scopes.
- Auto-pagination: `lazy()` and `each()` follow `links.next` a page at a time,
  and `since()` walks only what changed.
- Typed exceptions for every refusal — validation, authentication,
  authorization, not found, rate limit, server, connection and configuration —
  all extending `ImsException`; or `lenient()` mode, which answers null and
  keeps the reason on `failure()`.
- Retries with backoff that honour `Retry-After`, and never retry an answer that
  would not change.
- Caching for the reference endpoints only, keyed by url, token and branch so two
  tenants never share an answer, with `fresh()` and `flushCache()`.
