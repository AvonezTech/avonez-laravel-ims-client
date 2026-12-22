<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers;

use AvonezImsClient\AvonezImsClient\Http\ImsConnection;
use AvonezImsClient\AvonezImsClient\Http\ImsFailure;
use AvonezImsClient\AvonezImsClient\Http\ImsResponse;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\PageLinks;
use AvonezImsClient\AvonezImsClient\Support\PageMeta;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use Closure;
use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * What every ApiHelper is built on.
 *
 * A helper is one IMS resource, with its endpoints as methods and its answers
 * as data objects. It carries a connection, and shaping the helper shapes a
 * copy of that connection rather than this one — so
 * `$ims->sales()->forBranch(2)` can never leak a branch into the next call.
 *
 * @phpstan-consistent-constructor
 */
abstract class ApiHelper
{
    private ?ImsFailure $failure = null;

    public function __construct(
        protected readonly ImsConnection $connection,
        protected readonly int $perPage = 100,
    ) {}

    // -----------------------------------------------------------------
    // Shaping the helper
    // -----------------------------------------------------------------

    /**
     * Work in one branch for what follows. IMS takes a branch id or slug, and
     * requires one on anything belonging to a single branch — recording a
     * sale, opening a batch, counting stock.
     */
    public function forBranch(int|string|null $branch): static
    {
        return $this->withConnection($this->connection->withBranch($branch));
    }

    /**
     * Attribute what follows to one of the business's users, which is what
     * IMS writes against the movements it causes.
     */
    public function asUser(int|string|null $user): static
    {
        return $this->withConnection($this->connection->asUser($user));
    }

    /**
     * Stop throwing on a refusal. A call that fails answers null — or an
     * empty page, where it answers a list — and the reason is kept on
     * `failure()`.
     */
    public function lenient(bool $lenient = true): static
    {
        return $this->withConnection($this->connection->lenient($lenient));
    }

    /**
     * Throw on a refusal, whatever the configuration says.
     */
    public function throwing(): static
    {
        return $this->withConnection($this->connection->throwing());
    }

    /**
     * Go to IMS rather than to the cache, and refill the cache from what
     * comes back. Only the reference endpoints are ever cached.
     */
    public function fresh(): static
    {
        return $this->withConnection($this->connection->fresh());
    }

    /**
     * Make the next write safe to send twice.
     *
     * A till that loses its connection halfway through recording a sale does
     * not know whether the sale was recorded, and the only sensible thing it
     * can do is send it again. Send a key of your own per logical operation —
     * the basket, not the attempt — and IMS answers the second request with
     * the first one's answer instead of recording the trade twice.
     *
     * ```php
     * Ims::forBranch(2)->sales()->withIdempotencyKey("till-3-basket-{$basket->id}")->create($payload);
     * ```
     *
     * Three things follow, and a client that retries has to know them: the
     * same key with a different body is a 422, because it means the key was
     * reused for a second operation; a first attempt still in flight is a 409,
     * which is not the same as one that failed; and only a POST is remembered,
     * for 24 hours, against this key.
     */
    public function withIdempotencyKey(string $key): static
    {
        return $this->withConnection($this->connection->withHeaders(['Idempotency-Key' => $key]));
    }

    /**
     * Why the last lenient call did not go through, where one did not.
     */
    public function failure(): ?ImsFailure
    {
        return $this->failure;
    }

    /**
     * The connection under this helper, for an endpoint this package has not
     * wrapped yet.
     */
    public function connection(): ImsConnection
    {
        return $this->connection;
    }

    protected function withConnection(ImsConnection $connection): static
    {
        return new static($connection, $this->perPage);
    }

    // -----------------------------------------------------------------
    // Sending
    // -----------------------------------------------------------------

    /**
     * Run one request. Where throwing is off and IMS refused, this answers
     * null and keeps the reason on `failure()`.
     *
     * @param  Closure(ImsConnection): ImsResponse  $call
     */
    protected function send(Closure $call): ?ImsResponse
    {
        $this->failure = null;

        $response = $call($this->connection);

        if ($response->failed()) {
            $this->failure = $this->connection->failureFor($response);

            return null;
        }

        return $response;
    }

    // -----------------------------------------------------------------
    // The shapes every resource answers in
    // -----------------------------------------------------------------

    /**
     * One page of records.
     *
     * Where the caller named no page size, the configured one is asked for, so
     * that `per_page` in the config is what every list in the application
     * actually uses.
     *
     * @template TData
     *
     * @param  array<string, mixed>|Query  $query
     * @param  callable(array<string, mixed>): TData  $factory
     * @return Paginated<TData>
     */
    protected function page(string $path, array|Query $query, callable $factory): Paginated
    {
        $asked = Query::make($query);

        if (! $asked->has('per_page')) {
            $asked = $asked->perPage($this->perPage);
        }

        $response = $this->send(fn (ImsConnection $connection): ImsResponse => $connection->get($path, $asked));

        if (! $response instanceof ImsResponse) {
            return new Paginated([], PageMeta::single(0), new PageLinks);
        }

        return Paginated::from($response->body(), $factory);
    }

    /**
     * Every record in one answer, with `per_page=all`.
     *
     * Right for a reference list; for a catalogue, prefer `lazy()`, which
     * walks the pages and keeps them off the heap.
     *
     * @template TData
     *
     * @param  array<string, mixed>|Query  $query
     * @param  callable(array<string, mixed>): TData  $factory
     * @return Collection<int, TData>
     */
    protected function collectAll(string $path, array|Query $query, callable $factory): Collection
    {
        return $this->page($path, Query::make($query)->all(), $factory)->collect();
    }

    /**
     * Every record, a page at a time, following the `next` link IMS gives.
     *
     * Nothing is fetched until the collection is walked, and only one page is
     * ever held in memory.
     *
     * @template TData
     *
     * @param  array<string, mixed>|Query  $query
     * @param  callable(array<string, mixed>): TData  $factory
     * @return LazyCollection<int, TData>
     */
    protected function walk(string $path, array|Query $query, callable $factory): LazyCollection
    {
        $perPage = $this->perPage;

        /** @var LazyCollection<int, TData> */
        return LazyCollection::make(function () use ($path, $query, $factory, $perPage): Generator {
            $first = Query::make($query);

            if (! $first->has('per_page')) {
                $first = $first->perPage($perPage);
            }

            $response = $this->send(
                fn (ImsConnection $connection): ImsResponse => $connection->get($path, $first),
            );

            while ($response instanceof ImsResponse) {
                $page = Paginated::from($response->body(), $factory);

                foreach ($page->data as $record) {
                    yield $record;
                }

                $next = $page->links->next;

                if ($next === null) {
                    return;
                }

                $response = $this->send(
                    fn (ImsConnection $connection): ImsResponse => $connection->getAbsolute($next),
                );
            }
        });
    }

    /**
     * One record.
     *
     * @template TData
     *
     * @param  array<string, mixed>|Query  $query
     * @param  callable(array<string, mixed>): TData  $factory
     * @return TData|null
     */
    protected function one(string $path, array|Query $query, callable $factory): mixed
    {
        $response = $this->send(fn (ImsConnection $connection): ImsResponse => $connection->get($path, $query));

        return $response instanceof ImsResponse ? $factory($response->data()) : null;
    }

    /**
     * One record, cached where caching is on. For the reference endpoints
     * only — what the key can see, the branches, the units, the currencies,
     * the settings, the enumerations.
     *
     * @template TData
     *
     * @param  array<string, mixed>|Query  $query
     * @param  callable(array<string, mixed>): TData  $factory
     * @return TData|null
     */
    protected function oneCached(string $path, array|Query $query, callable $factory, ?int $ttl = null): mixed
    {
        $response = $this->send(
            fn (ImsConnection $connection): ImsResponse => $connection->getCached($path, $query, $ttl),
        );

        return $response instanceof ImsResponse ? $factory($response->data()) : null;
    }

    /**
     * A list that IMS does not paginate, cached where caching is on.
     *
     * @template TData
     *
     * @param  array<string, mixed>|Query  $query
     * @param  callable(array<string, mixed>): TData  $factory
     * @return Collection<int, TData>
     */
    protected function listCached(string $path, array|Query $query, callable $factory, ?int $ttl = null): Collection
    {
        $response = $this->send(
            fn (ImsConnection $connection): ImsResponse => $connection->getCached($path, $query, $ttl),
        );

        if (! $response instanceof ImsResponse) {
            return new Collection;
        }

        return Paginated::from($response->body(), $factory)->collect();
    }

    /**
     * A list IMS answers without pagination, such as low stock or a sale's
     * payments.
     *
     * @template TData
     *
     * @param  array<string, mixed>|Query  $query
     * @param  callable(array<string, mixed>): TData  $factory
     * @return Collection<int, TData>
     */
    protected function collect(string $path, array|Query $query, callable $factory): Collection
    {
        // No page size is asked for here: these endpoints work the whole
        // answer out in one pass, and `per_page` would mean nothing to them.
        $response = $this->send(fn (ImsConnection $connection): ImsResponse => $connection->get($path, $query));

        if (! $response instanceof ImsResponse) {
            return new Collection;
        }

        return Paginated::from($response->body(), $factory)->collect();
    }

    /**
     * Write something, and read back the record IMS answered with.
     *
     * @template TData
     *
     * @param  array<string, mixed>  $payload
     * @param  callable(array<string, mixed>): TData  $factory
     * @return TData|null
     */
    protected function write(string $method, string $path, array $payload, callable $factory): mixed
    {
        $response = $this->send(fn (ImsConnection $connection): ImsResponse => match ($method) {
            'POST' => $connection->post($path, $payload),
            'PUT' => $connection->put($path, $payload),
            'PATCH' => $connection->patch($path, $payload),
            default => $connection->delete($path, $payload),
        });

        return $response instanceof ImsResponse ? $factory($response->data()) : null;
    }

    /**
     * Write something, and read back the whole answer rather than its `data`
     * — for the endpoints that put warnings beside it.
     *
     * @template TData
     *
     * @param  array<string, mixed>  $payload
     * @param  callable(array<string, mixed>): TData  $factory
     * @return TData|null
     */
    protected function writeEnvelope(string $method, string $path, array $payload, callable $factory): mixed
    {
        $response = $this->send(fn (ImsConnection $connection): ImsResponse => match ($method) {
            'POST' => $connection->post($path, $payload),
            'PUT' => $connection->put($path, $payload),
            'PATCH' => $connection->patch($path, $payload),
            default => $connection->delete($path, $payload),
        });

        return $response instanceof ImsResponse ? $factory($response->body()) : null;
    }

    /**
     * Write something, and read back a page of records.
     *
     * @template TData
     *
     * @param  array<string, mixed>  $payload
     * @param  callable(array<string, mixed>): TData  $factory
     * @return Paginated<TData>
     */
    protected function writePage(string $method, string $path, array $payload, callable $factory): Paginated
    {
        $response = $this->send(fn (ImsConnection $connection): ImsResponse => match ($method) {
            'POST' => $connection->post($path, $payload),
            'PATCH' => $connection->patch($path, $payload),
            default => $connection->put($path, $payload),
        });

        if (! $response instanceof ImsResponse) {
            return new Paginated([], PageMeta::single(0), new PageLinks);
        }

        return Paginated::from($response->body(), $factory);
    }

    /**
     * Send a file, and read back the record IMS answered with.
     *
     * `$spoof` is the method IMS routes the endpoint under where that is not
     * POST: PHP reads an uploaded file out of a POST and nothing else, so a
     * `PUT` is sent as a POST carrying `_method`.
     *
     * @template TData
     *
     * @param  array<string, mixed>  $payload
     * @param  callable(array<string, mixed>): TData  $factory
     * @return TData|null
     */
    protected function sendFile(
        string $path,
        string $field,
        string $contents,
        string $filename,
        array $payload,
        callable $factory,
        ?string $spoof = null,
    ): mixed {
        $response = $this->send(
            fn (ImsConnection $connection): ImsResponse => $connection->postFile(
                $path,
                $field,
                $contents,
                $filename,
                $payload,
                $spoof,
            ),
        );

        return $response instanceof ImsResponse ? $factory($response->data()) : null;
    }

    /**
     * Read the bytes an endpoint answers with rather than a record about them.
     *
     * Only the media download answers this way. The call carries the same key
     * as every other, because nothing about a file is public.
     *
     * @param  array<string, mixed>|Query  $query
     */
    protected function bytes(string $path, array|Query $query = []): ?string
    {
        $response = $this->send(fn (ImsConnection $connection): ImsResponse => $connection->get($path, $query));

        return $response?->contents();
    }

    /**
     * Delete something, and read back what IMS did and whether it can be
     * undone.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function remove(string $path, array $payload = []): ?DeleteResult
    {
        $response = $this->send(
            fn (ImsConnection $connection): ImsResponse => $connection->delete($path, $payload),
        );

        return $response instanceof ImsResponse ? DeleteResult::from($response->body()) : null;
    }

    // -----------------------------------------------------------------
    // Addressing a record
    // -----------------------------------------------------------------

    /**
     * IMS addresses a record by its own id, or by `ext:` and the id your
     * system knows it by.
     */
    protected function key(int|string $id): string
    {
        return rawurlencode((string) $id);
    }

    /**
     * The `ext:` form, for looking a record up by your own id.
     */
    protected function externalKey(string $externalId): string
    {
        return 'ext:'.rawurlencode($externalId);
    }
}
