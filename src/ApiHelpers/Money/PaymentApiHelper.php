<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Money;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Money\Payment;
use AvonezImsClient\AvonezImsClient\Data\Money\PaymentLog;
use AvonezImsClient\AvonezImsClient\Enums\PayableType;
use AvonezImsClient\AvonezImsClient\Enums\PaymentStatus;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Payments: money moved, or promised.
 *
 * Two rules decide what a payment is worth, and neither is the caller's to
 * set:
 *
 * 1. **Money counts as taken only when its status is `completed`.** A pending
 *    payment is a payment expected, not money the business has.
 * 2. **`credit` is never money the business has**, however its status reads,
 *    because credit is a promise rather than a transfer. What is outstanding
 *    on it is what falls due, what ages on an account, and what a statement
 *    is about.
 *
 * So a sale paid entirely on credit is a sale with nothing collected, and the
 * sale's settlement block says exactly that.
 *
 * A payment is normally recorded against a document — use
 * `AvonezImsClient::sales()->recordPayment()` or
 * `AvonezImsClient::purchases()->recordPayment()`, which take the direction,
 * currency and party from the document. `create()` here is for the other
 * kinds: a payment against a return, a deposit, an advance, or a settlement
 * of an account rather than of a document.
 *
 * ```php
 * $payments = AvonezImsClient::payments();
 *
 * // What is past its date, across the business.
 * $overdue = $payments->overdue();
 *
 * // Turning an expectation into money taken.
 * $payments->complete($payment->id);
 *
 * // A refund against a sale return.
 * $payments->create([
 *     'payable_type' => PayableType::SaleReturn,
 *     'payable_id' => 55,
 *     'method' => PaymentMethod::Cash,
 *     'amount' => 150,
 *     'status' => PaymentStatus::Completed,
 * ]);
 * ```
 *
 * Every change to a payment is logged. Read `logs()` rather than diffing
 * snapshots.
 */
final class PaymentApiHelper extends ApiHelper
{
    private const string PATH = 'payments';

    /**
     * One page of payments.
     *
     * Three filters answer the questions a client usually has.
     * `filter[state]` takes `settled` (money actually taken or handed over),
     * `outstanding` (credit still expected) or `overdue` (credit past its
     * date) — each of those is the arithmetic above, not a column you could
     * reproduce by filtering on `status`. And `filter[standalone]=true` gives
     * the payments against no document.
     *
     * Other filters: `customer_id`, `supplier_id`, `direction`, `method`,
     * `status`, `payable_type` with `payable_id`. Narrow by date with
     * `from()` and `until()`. Relations to `include()`: `customer`,
     * `supplier`, `payable`, `paymentLogs`, `media` — the receipt or the slip
     * filed against it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Payment>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Payment::from(...));
    }

    /**
     * Every payment in one answer. Use `lazy()` for anything but a short
     * span.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Payment>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Payment::from(...));
    }

    /**
     * Every payment, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Payment>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Payment::from(...));
    }

    /**
     * Walk every payment, handing each to the callback.
     *
     * @param  callable(Payment): mixed  $callback
     * @param  array<string, mixed>|Query  $query
     */
    public function each(callable $callback, array|Query $query = []): void
    {
        $this->lazy($query)->each($callback);
    }

    /**
     * One payment by its id, or by `ext:` and your own.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?Payment
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Payment::from(...));
    }

    /**
     * One payment by the id your own system knows it by.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?Payment
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, Payment::from(...));
    }

    /**
     * Money actually taken or handed over.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Payment>
     */
    public function settled(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('state', 'settled'));
    }

    /**
     * Credit still expected.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Payment>
     */
    public function outstanding(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('state', 'outstanding'));
    }

    /**
     * Credit past its date.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Payment>
     */
    public function overdue(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('state', 'overdue'));
    }

    /**
     * The payments against no document at all: a deposit, an advance, or a
     * settlement of an account.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Payment>
     */
    public function standalone(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('standalone', true));
    }

    /**
     * The payments against one document.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Payment>
     */
    public function forDocument(
        PayableType|string $type,
        int|string $id,
        array|Query $query = [],
    ): Collection {
        return $this->all(
            Query::make($query)->filter('payable_type', $type)->filter('payable_id', $id),
        );
    }

    /**
     * Everything to do with one customer's money.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Payment>
     */
    public function forCustomer(int|string $customerId, array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('customer_id', $customerId));
    }

    /**
     * Everything to do with one supplier's money.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Payment>
     */
    public function forSupplier(int|string $supplierId, array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('supplier_id', $supplierId));
    }

    /**
     * The payments of one span of days.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Payment>
     */
    public function between(
        DateTimeInterface|string $from,
        DateTimeInterface|string $until,
        array|Query $query = [],
    ): Paginated {
        return $this->list(Query::make($query)->from($from)->until($until));
    }

    /**
     * Every change to one payment, newest first: what was recorded, what was
     * amended and from what, each status change, and its removal.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<PaymentLog>
     */
    public function logs(int|string $id, array|Query $query = []): Paginated
    {
        return $this->page(self::PATH.'/'.$this->key($id).'/logs', $query, PaymentLog::from(...));
    }

    // -----------------------------------------------------------------
    // Writing
    // -----------------------------------------------------------------

    /**
     * Record a payment.
     *
     * Two shapes. Name a document with `payable_type` and `payable_id`, and
     * the direction, currency and party come from it — which is the only way
     * to pay a return. Name no document and the payment stands on its own: it
     * needs `direction`, `currency`, and a customer or a supplier.
     *
     * `method: credit` records money not yet handed over. It never counts as
     * collected, and `due_at` is kept only for credit — on anything else a
     * due date would never be read, so IMS drops it rather than storing it to
     * confuse somebody later.
     *
     * The receipt, the transfer slip or the cheque is attached by sending
     * `media`, as `Media::attachment()` shapes it, with the file uploaded
     * first through `Ims::media()->upload()`.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ?Payment
    {
        return $this->write('POST', self::PATH, $payload, Payment::from(...));
    }

    /**
     * Amend a payment.
     *
     * What a payment is against does not change: to move money from one
     * document to another, remove it and record it again. Everything else may
     * be amended, and every amendment is logged with what it was before.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?Payment
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, Payment::from(...));
    }

    /**
     * Mark a pending payment completed, which is the usual amendment — it is
     * what turns an expectation into money taken.
     */
    public function complete(int|string $id, DateTimeInterface|string|null $paidAt = null): ?Payment
    {
        $payload = ['status' => PaymentStatus::Completed->value];

        if ($paidAt !== null) {
            $payload['paid_at'] = $paidAt instanceof DateTimeInterface
                ? $paidAt->format(DateTimeInterface::ATOM)
                : $paidAt;
        }

        return $this->update($id, $payload);
    }

    /**
     * Change a payment's status.
     */
    public function setStatus(int|string $id, PaymentStatus|string $status): ?Payment
    {
        return $this->update($id, [
            'status' => $status instanceof PaymentStatus ? $status->value : $status,
        ]);
    }

    /**
     * Remove a payment.
     *
     * Gone for good — a payment is not soft-deleted — but not unrecorded: the
     * removal is written to the payment log, so the account still reads
     * honestly afterwards.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }
}
