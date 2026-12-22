<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\People;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\People\Customer;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Customers: everybody the business sells to.
 *
 * A sale is always to somebody — the column is not nullable — so a business
 * selling over a counter keeps one walk-in customer and sells to that. An
 * integration with no named buyer should do the same rather than create a
 * customer per transaction.
 *
 * ```php
 * // A till looking somebody up by the number they gave.
 * $customer = AvonezImsClient::customers()->findByPhone('9800000000');
 *
 * // What they owe, per currency.
 * $customer = AvonezImsClient::customers()->findWithAccount($customer->id);
 *
 * $customer->account?->overdueIn('USD');
 * ```
 *
 * Filters this endpoint understands:
 *
 * - `is_active` — Only active, or only withdrawn.
 * - `primary_contact_number` — Exact match — how a till finds somebody by phone.
 * - `external_id` — The id your own system knows them by.
 */
final class CustomerApiHelper extends ApiHelper
{
    private const string PATH = 'customers';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Customer>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Customer::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Customer>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Customer::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Customer>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Customer::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(Customer): mixed  $callback
     * @param  array<string, mixed>|Query  $query
     */
    public function each(callable $callback, array|Query $query = []): void
    {
        $this->lazy($query)->each($callback);
    }

    /**
     * Only what has changed since then — this is how a sync is
     * built. Keep the timestamp of the last run and pass it back.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Customer>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * Partial match on name, contact person, number, email or tax number.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Customer>
     */
    public function search(string $term, array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->search($term));
    }

    /**
     * One record by its IMS id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?Customer
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Customer::from(...));
    }

    /**
     * One record by the id your own system knows it by, which IMS
     * addresses as `ext:` and your id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?Customer
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, Customer::from(...));
    }

    /**
     * Record a new one.
     *
     * Sending an `external_id` this business already has amends that
     * record instead of creating a second one, and IMS answers 200
     * rather than 201 — so a sync can be run twice without making
     * duplicates.
     *
     * `tax_type` and `primary_contact_person` are filled in the way the
     * business's own form fills them when they are left out: `OTHER` — not
     * registered — and the name itself. Send `tax_type` only as one of
     * `TaxType`'s values; a null is refused.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ?Customer
    {
        return $this->write('POST', self::PATH, $payload, Customer::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?Customer
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, Customer::from(...));
    }

    /**
     * Withdraw one.
     *
     * Soft, because their sales point at them: the history still reads,
     * and `restore()` brings them back.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * Bring a withdrawn one back.
     */
    public function restore(int|string $id): ?Customer
    {
        return $this->write('POST', self::PATH.'/'.$this->key($id).'/restore', [], Customer::from(...));
    }

    /**
     * One customer, with what they owe: what has settled, what is on credit,
     * what is overdue, and the ageing of it, each per currency. Money is
     * never summed across currencies.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findWithAccount(int|string $id, array|Query $query = []): ?Customer
    {
        return $this->find($id, Query::make($query)->withAccount());
    }

    /**
     * Every customer, each with their account beside them.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Customer>
     */
    public function listWithAccounts(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->withAccount());
    }

    /**
     * The customer at exactly this number, which is how a till finds somebody
     * by the phone they gave.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByPhone(string $number, array|Query $query = []): ?Customer
    {
        return $this->list(
            Query::make($query)->filter('primary_contact_number', $number)->perPage(1),
        )->first();
    }
}
