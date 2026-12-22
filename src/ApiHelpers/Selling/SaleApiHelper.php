<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Selling;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Money\Payment;
use AvonezImsClient\AvonezImsClient\Data\Selling\Sale;
use AvonezImsClient\AvonezImsClient\Data\Selling\SaleResult;
use AvonezImsClient\AvonezImsClient\Data\Selling\SaleReturn;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Sales: the whole of a counter transaction.
 *
 * Six things about recording one are worth reading before you write against
 * this.
 *
 * 1. **Do not send totals.** Send the lines; the pricing engine decides the
 *    money. Send `expected_total` and the sale is refused if IMS disagrees,
 *    which is the right way round for a till — a client showing one figure
 *    while the books hold another is worse than a failed sale.
 * 2. **You need not know which batch.** Leave `inventory_id` off a line and
 *    it is allocated first-expired-first-out across the branch's batches,
 *    splitting into one recorded line per batch where it takes several. So
 *    one requested item may come back as two lines.
 * 3. **A sale is never refused for want of stock.** What the batches cannot
 *    cover is made from the product's recipe where there is one, and admitted
 *    as unaccounted stock where there is not. The result says so in
 *    `warnings`; it is not an error, and the trade stands.
 * 4. **A sale is always to somebody.** There is no anonymous sale — use the
 *    walk-in customer.
 * 5. **The money and the stock are separate.** `payments` sent with the sale
 *    record the cash; a sale with no payment is a sale on account, which is
 *    what `settlement` on the answer is about. Whatever the customer did not
 *    pay is held against the sale by IMS as one pending `credit` payment for
 *    exactly the remainder — so a sale's `payments` carries a row nobody sent,
 *    and that row follows every later payment down until the sale is square,
 *    when it goes. Read what is owed off `settlement`, never off the number of
 *    payments.
 * 6. **Nothing is deleted.** A sale that should not have happened is voided:
 *    the stock goes back, the payments reverse, and the document stays on the
 *    record marked void. A voided sale is never restored and never amended.
 *
 * Every sale belongs to the branch that made it, so one must be in scope to
 * record one.
 *
 * ```php
 * $sales = AvonezImsClient::forBranch(2)->asUser(3)->sales();
 *
 * $result = $sales->create([
 *     'external_id' => 'POS-9931',
 *     'customer_id' => 18,
 *     'currency' => 'USD',
 *     'items' => [
 *         ['product_id' => 12, 'quantity' => 2, 'measurement_unit' => 'count-pcs'],
 *     ],
 *     'payments' => [
 *         ['method' => PaymentMethod::Cash, 'amount' => 300, 'status' => PaymentStatus::Completed],
 *     ],
 * ]);
 *
 * $result->sale->reference;        // SALE-00412
 * $result->sale->total();          // '300.00'
 * $result->warnings;               // sold on stock that was not there, if any
 *
 * $sales->void($result->sale->id, 'Rung up twice.');
 * ```
 */
final class SaleApiHelper extends ApiHelper
{
    private const string PATH = 'sales';

    /**
     * One page of sales.
     *
     * Voided sales are left out unless you ask for them: `withTrashed()` for
     * all of them, `onlyTrashed()` for the voided ones alone.
     *
     * Filters: `customer_id`, `user_id` (who sold it), `currency`,
     * `external_id`. Narrow by date with `from()` and `until()`. Relations to
     * `include()`: `saleItems`, `customer`, `payments`, `saleReturns`, `media`
     * — anything filed against the sale.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Sale>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Sale::from(...));
    }

    /**
     * Every sale in one answer. Use `lazy()` for anything but a short span.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Sale>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Sale::from(...));
    }

    /**
     * Every sale, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Sale>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Sale::from(...));
    }

    /**
     * Walk every sale, handing each to the callback.
     *
     * @param  callable(Sale): mixed  $callback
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
     * @return LazyCollection<int, Sale>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * The sales of one span of days.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Sale>
     */
    public function between(
        DateTimeInterface|string $from,
        DateTimeInterface|string $until,
        array|Query $query = [],
    ): Paginated {
        return $this->list(Query::make($query)->from($from)->until($until));
    }

    /**
     * One sale by its IMS id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?Sale
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Sale::from(...));
    }

    /**
     * One sale by the id your own till knows it by — `ext:POS-9931`.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?Sale
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, Sale::from(...));
    }

    /**
     * One sale with everything on it: its lines, its customer, its payments,
     * its returns and whatever was filed against it.
     */
    public function findWithEverything(int|string $id): ?Sale
    {
        return $this->find($id, Query::make()->include('saleItems', 'customer', 'payments', 'saleReturns', 'media'));
    }

    /**
     * Only the voided sales.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Sale>
     */
    public function voided(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->onlyTrashed());
    }

    // -----------------------------------------------------------------
    // What hangs off a sale
    // -----------------------------------------------------------------

    /**
     * What has come back off a sale.
     *
     * Everything hanging off the one document, in one answer: IMS paginates
     * this endpoint, so asking for a page of it would quietly leave the rest
     * of a sale's returns out.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, SaleReturn>
     */
    public function returns(int|string $id, array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH.'/'.$this->key($id).'/returns', $query, SaleReturn::from(...));
    }

    /**
     * The money taken for a sale: every payment against it, in one answer.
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
     * Record a sale: the lines, the stock out of the batches, the pricing and
     * the money, in one call.
     *
     * A line is one of three things: a product or variant, a bundle
     * (`bundle_id`, which becomes one line per component), or a sub-item
     * (`sub_item_id`, a portion of something). Leave `unit_price` off and the
     * catalogue's price for that currency, unit and quantity tier is used.
     *
     * The answer carries the sale and a list of warnings. A warning is not a
     * failure: it is how the sale tells you it went through on stock that was
     * not there, or on a recipe.
     *
     * Whatever was handed over with it — the receipt, the transfer slip, the
     * delivery note — is attached by sending `media`, as
     * `Media::attachment()` shapes it, with the file uploaded first through
     * `Ims::media()->upload()`.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ?SaleResult
    {
        return $this->writeEnvelope('POST', self::PATH, $payload, SaleResult::from(...));
    }

    /**
     * Amend a sale.
     *
     * Sending `items` replaces the lines: the old ones come off, which puts
     * their stock back, and the new ones go on, which takes it again. Leave
     * `items` out to amend only the header.
     *
     * The money is never amended directly. Whatever changes, the sale is
     * priced again from its lines — so a `discount_codes` list left off an
     * amendment takes the codes off the sale.
     *
     * A voided sale cannot be amended. Enter the trade again.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?SaleResult
    {
        return $this->writeEnvelope('PUT', self::PATH.'/'.$this->key($id), $payload, SaleResult::from(...));
    }

    /**
     * Void a sale. There is no deleting one.
     *
     * Voiding puts its stock back, reverses its payments, and leaves the
     * document on the record marked void with the reason and who did it. It
     * cannot be undone: to bring the trade back, record it again, so that
     * both the reversal and the re-entry read on the record.
     */
    public function void(int|string $id, string $reason): ?Sale
    {
        return $this->write(
            'POST',
            self::PATH.'/'.$this->key($id).'/void',
            ['void_reason' => $reason],
            Sale::from(...),
        );
    }

    /**
     * The same thing as `void()`, for a caller that would rather spell it as
     * a delete. The reason is still required, and the sale is not removed.
     */
    public function delete(int|string $id, string $reason): ?Sale
    {
        return $this->write(
            'DELETE',
            self::PATH.'/'.$this->key($id),
            ['void_reason' => $reason],
            Sale::from(...),
        );
    }

    /**
     * Take goods back off a sale.
     *
     * A return puts the stock back into the batch it was sold out of and
     * gives back the money the returned part was charged: its own share of
     * its discounts, charges and tax, scaled by how much came back, plus its
     * share of whatever was charged on the bill as a whole.
     *
     * A line may only be returned down to what is left of it — read
     * `returnableQuantity` on each line of the sale. Returning is not
     * voiding: the sale stands, and both documents read on the record.
     *
     * @param  list<array<string, mixed>>  $items  One entry per line, each with `sale_item_id` and `quantity`.
     */
    public function recordReturn(
        int|string $id,
        array $items,
        ?string $reason = null,
        DateTimeInterface|string|null $returnedAt = null,
    ): ?SaleReturn {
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
            SaleReturn::from(...),
        );
    }

    /**
     * Record money against a sale.
     *
     * This takes everything it can from the sale — which way the money moves,
     * the currency, and who it is with — so a payment only has to say how
     * much and by what means.
     *
     * Money counts as taken only when its status is `completed`, and `credit`
     * never counts as money the business has however it is marked.
     *
     * Whatever was handed over with it — the receipt, the transfer slip, the
     * delivery note — is attached by sending `media`, as
     * `Media::attachment()` shapes it, with the file uploaded first through
     * `Ims::media()->upload()`.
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
