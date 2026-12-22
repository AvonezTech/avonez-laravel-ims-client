<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Buying;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Buying\Purchase;
use AvonezImsClient\AvonezImsClient\Data\Buying\PurchaseResult;
use AvonezImsClient\AvonezImsClient\Data\Buying\PurchaseReturn;
use AvonezImsClient\AvonezImsClient\Data\Money\Payment;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Purchases: how stock gets in.
 *
 * A purchase is the only way stock gets in with a cost and a supplier on it.
 * Each line opens a batch, so a purchase of three products opens three
 * batches, each holding what the line bought, costing what the line paid,
 * expiring when the line says and sitting where the line puts it.
 *
 * That is why `unit_price` is required on a purchase line and optional on a
 * sale line: an uncosted batch is a hole in every profit figure afterwards.
 * Cost is in the currency of the purchase, and IMS never adds two currencies
 * together, so a report on purchases is read a currency at a time.
 *
 * `inventory_location_id` on a line is the shelf the batch goes on. It is
 * optional — a batch with no shelf is unallocated, which is honest, and it
 * can be relocated later.
 *
 * Whatever the business has not paid the supplier is held against the purchase
 * by IMS as one pending `credit` payment for exactly the remainder — so a
 * purchase's `payments` carries a row nobody sent, and that row follows every
 * later payment down until the purchase is square, when it goes. Read what is
 * owed off `settlement`, never off the number of payments.
 *
 * Like a sale, a purchase is voided rather than deleted, and voiding empties
 * the batches it opened.
 *
 * ```php
 * $purchases = AvonezImsClient::forBranch(2)->purchases();
 *
 * $result = $purchases->create([
 *     'external_id' => 'PO-2026-1188',
 *     'supplier_id' => 7,
 *     'currency' => 'USD',
 *     'items' => [
 *         [
 *             'product_id' => 12,
 *             'quantity' => 100,
 *             'unit_price' => 42.5,
 *             'measurement_unit' => 'count-pcs',
 *             'expires_at' => '2027-06-30',
 *         ],
 *     ],
 *     'payments' => [
 *         ['method' => PaymentMethod::BankTransfer, 'amount' => 4250],
 *     ],
 * ]);
 *
 * $result->purchase->reference;   // PURCHASE-00188
 * ```
 */
final class PurchaseApiHelper extends ApiHelper
{
    private const string PATH = 'purchases';

    /**
     * One page of purchases.
     *
     * Voided purchases are left out unless you ask for them with
     * `withTrashed()`.
     *
     * Filters: `supplier_id`, `currency`, `external_id`. Narrow by date with
     * `from()` and `until()`. Relations to `include()`: `purchaseItems`,
     * `supplier`, `payments`, `purchaseReturns`, `media` — the delivery note or
     * the invoice filed against it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Purchase>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Purchase::from(...));
    }

    /**
     * Every purchase in one answer. Use `lazy()` for anything but a short
     * span.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Purchase>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Purchase::from(...));
    }

    /**
     * Every purchase, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Purchase>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Purchase::from(...));
    }

    /**
     * Walk every purchase, handing each to the callback.
     *
     * @param  callable(Purchase): mixed  $callback
     * @param  array<string, mixed>|Query  $query
     */
    public function each(callable $callback, array|Query $query = []): void
    {
        $this->lazy($query)->each($callback);
    }

    /**
     * Only what has changed since then — this is how a sync is built.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Purchase>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * The purchases of one span of days.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Purchase>
     */
    public function between(
        DateTimeInterface|string $from,
        DateTimeInterface|string $until,
        array|Query $query = [],
    ): Paginated {
        return $this->list(Query::make($query)->from($from)->until($until));
    }

    /**
     * One purchase by its IMS id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?Purchase
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Purchase::from(...));
    }

    /**
     * One purchase by your own purchase-order number — `ext:PO-2026-1188`.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?Purchase
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, Purchase::from(...));
    }

    /**
     * One purchase with everything on it.
     */
    public function findWithEverything(int|string $id): ?Purchase
    {
        return $this->find(
            $id,
            Query::make()->include('purchaseItems', 'supplier', 'payments', 'purchaseReturns', 'media'),
        );
    }

    /**
     * What one supplier has delivered.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Purchase>
     */
    public function forSupplier(int|string $supplierId, array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('supplier_id', $supplierId));
    }

    /**
     * Only the voided purchases.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Purchase>
     */
    public function voided(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->onlyTrashed());
    }

    // -----------------------------------------------------------------
    // What hangs off a purchase
    // -----------------------------------------------------------------

    /**
     * What has gone back to the supplier off a purchase.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, PurchaseReturn>
     */
    public function returns(int|string $id, array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH.'/'.$this->key($id).'/returns', $query, PurchaseReturn::from(...));
    }

    /**
     * The money paid against a purchase.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Payment>
     */
    public function payments(int|string $id, array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH.'/'.$this->key($id).'/payments', $query, Payment::from(...));
    }

    // -----------------------------------------------------------------
    // Writing
    // -----------------------------------------------------------------

    /**
     * Record a delivery: the lines, a batch per line, the pricing and what
     * was paid, in one call.
     *
     * Each line needs a `unit_price`: the cost is what every profit figure
     * afterwards is read against, and a batch admitted without one is unknown
     * rather than free. `expires_at` goes onto the batch, which is what makes
     * first-expired-first-out work when the stock is sold.
     *
     * Whatever came with it — the invoice, the delivery note, the receipt — is
     * attached by sending `media`, as `Media::attachment()` shapes it, with
     * the file uploaded first through `Ims::media()->upload()`.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ?PurchaseResult
    {
        return $this->writeEnvelope('POST', self::PATH, $payload, PurchaseResult::from(...));
    }

    /**
     * Amend a purchase.
     *
     * Sending `items` replaces the lines. Taking a line off empties the batch
     * it opened, so a delivery that never arrived stops being stock — but a
     * line whose batch has already been sold out of cannot be taken off,
     * because the goods have gone. Void the purchase and enter it again where
     * that is the case.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?PurchaseResult
    {
        return $this->writeEnvelope('PUT', self::PATH.'/'.$this->key($id), $payload, PurchaseResult::from(...));
    }

    /**
     * Void a purchase.
     *
     * The batches it opened are emptied and its payments reversed, and the
     * document stays on the record marked void. It cannot be undone, and it
     * is refused where the stock it brought in has already been sold.
     */
    public function void(int|string $id, string $reason): ?Purchase
    {
        return $this->write(
            'POST',
            self::PATH.'/'.$this->key($id).'/void',
            ['void_reason' => $reason],
            Purchase::from(...),
        );
    }

    /**
     * The same thing as `void()`, for a caller that would rather spell it as
     * a delete.
     */
    public function delete(int|string $id, string $reason): ?Purchase
    {
        return $this->write(
            'DELETE',
            self::PATH.'/'.$this->key($id),
            ['void_reason' => $reason],
            Purchase::from(...),
        );
    }

    /**
     * Send goods back to a supplier.
     *
     * The money comes back the way a sale return's does — each line gives
     * back its share of what it was charged, scaled by how much went back,
     * plus its share of what was charged on the bill as a whole.
     *
     * The stock is where the two differ: this takes stock out of the batch
     * the delivery opened, so a line can only go back while the stock is
     * still there. Read `returnableQuantity` on each line, which is capped
     * both by what has not already gone back and by what the batch still
     * holds — selling it first and returning it afterwards is not a return.
     *
     * @param  list<array<string, mixed>>  $items  One entry per line, each with `purchase_item_id` and `quantity`.
     */
    public function recordReturn(
        int|string $id,
        array $items,
        ?string $reason = null,
        DateTimeInterface|string|null $returnedAt = null,
    ): ?PurchaseReturn {
        $payload = ['items' => $items];

        if ($reason !== null) {
            $payload['reason'] = $reason;
        }

        if ($returnedAt !== null) {
            $payload['returned_at'] = $returnedAt instanceof DateTimeInterface
                ? $returnedAt->format(DateTimeInterface::ATOM)
                : $returnedAt;
        }

        return $this->write(
            'POST',
            self::PATH.'/'.$this->key($id).'/returns',
            $payload,
            PurchaseReturn::from(...),
        );
    }

    /**
     * Record money paid against a purchase.
     *
     * This takes the direction, the currency and the supplier from the
     * purchase, so a payment only says how much and by what means. `credit`
     * is money not yet paid, and what is outstanding on it is what falls due
     * on the supplier's account.
     *
     * Whatever came with it — the invoice, the delivery note, the receipt — is
     * attached by sending `media`, as `Media::attachment()` shapes it, with
     * the file uploaded first through `Ims::media()->upload()`.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordPayment(int|string $id, array $payload): ?Payment
    {
        return $this->write(
            'POST',
            self::PATH.'/'.$this->key($id).'/payments',
            $payload,
            Payment::from(...),
        );
    }
}
