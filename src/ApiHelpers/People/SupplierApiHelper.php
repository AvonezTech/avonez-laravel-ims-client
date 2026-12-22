<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\People;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\People\Supplier;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Suppliers: everybody the business buys from.
 *
 * A purchase is the only way stock gets in with a cost and a supplier on it,
 * and the supplier travels with the batch it opened — through a relocation, and
 * through a transfer to another branch.
 *
 * Filters this endpoint understands:
 *
 * - `is_active` — Only active, or only withdrawn.
 * - `primary_contact_number` — Exact match — how a till finds somebody by phone.
 * - `external_id` — The id your own system knows them by.
 */
final class SupplierApiHelper extends ApiHelper
{
    private const string PATH = 'suppliers';

    /**
     * One page of records.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Supplier>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Supplier::from(...));
    }

    /**
     * Every record in one answer. Right for a reference list; for
     * anything that grows, use `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Supplier>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Supplier::from(...));
    }

    /**
     * Every record, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Supplier>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Supplier::from(...));
    }

    /**
     * Walk every record, a page at a time, handing each to the
     * callback.
     *
     * @param  callable(Supplier): mixed  $callback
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
     * @return LazyCollection<int, Supplier>
     */
    public function since(DateTimeInterface|string $timestamp, array|Query $query = []): LazyCollection
    {
        return $this->lazy(Query::make($query)->updatedSince($timestamp));
    }

    /**
     * Partial match on name, contact person, number, email or tax number.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Supplier>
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
    public function find(int|string $id, array|Query $query = []): ?Supplier
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Supplier::from(...));
    }

    /**
     * One record by the id your own system knows it by, which IMS
     * addresses as `ext:` and your id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByExternalId(string $externalId, array|Query $query = []): ?Supplier
    {
        return $this->one(self::PATH.'/'.$this->externalKey($externalId), $query, Supplier::from(...));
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
    public function create(array $payload): ?Supplier
    {
        return $this->write('POST', self::PATH, $payload, Supplier::from(...));
    }

    /**
     * Amend one. Only the fields you send are changed.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(int|string $id, array $payload): ?Supplier
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), $payload, Supplier::from(...));
    }

    /**
     * Withdraw one.
     *
     * Soft, because their purchases and batches point at them: the
     * history still reads, and `restore()` brings them back.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * Bring a withdrawn one back.
     */
    public function restore(int|string $id): ?Supplier
    {
        return $this->write('POST', self::PATH.'/'.$this->key($id).'/restore', [], Supplier::from(...));
    }

    /**
     * One supplier, with what is owed them, per currency.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findWithAccount(int|string $id, array|Query $query = []): ?Supplier
    {
        return $this->find($id, Query::make($query)->withAccount());
    }

    /**
     * Every supplier, each with their account beside them.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Supplier>
     */
    public function listWithAccounts(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->withAccount());
    }

    /**
     * The supplier at exactly this number.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function findByPhone(string $number, array|Query $query = []): ?Supplier
    {
        return $this->list(
            Query::make($query)->filter('primary_contact_number', $number)->perPage(1),
        )->first();
    }
}
