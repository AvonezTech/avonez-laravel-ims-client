<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Support;

use ArrayIterator;
use Countable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use IteratorAggregate;
use Traversable;

/**
 * One page of IMS records, with the `meta` and `links` IMS sent beside it.
 *
 * Iterate it to walk this page. To walk every page, use the helper's `lazy()`
 * or `each()` instead, which follow `links.next` for you.
 *
 * @template TData
 *
 * @implements IteratorAggregate<int, TData>
 * @implements Arrayable<int, array<string, mixed>>
 */
final class Paginated implements Arrayable, Countable, IteratorAggregate
{
    /**
     * @param  list<TData>  $data
     */
    public function __construct(
        public readonly array $data,
        public readonly PageMeta $meta,
        public readonly PageLinks $links,
    ) {}

    /**
     * @template TMapped
     *
     * @param  array<string, mixed>  $body  The whole decoded IMS answer.
     * @param  callable(array<string, mixed>): TMapped  $factory
     * @return self<TMapped>
     */
    public static function from(array $body, callable $factory): self
    {
        $rows = Cast::objects($body, 'data', $factory);

        return new self(
            data: $rows,
            meta: Cast::has($body, 'meta')
                ? PageMeta::from(Cast::array($body, 'meta'))
                : PageMeta::single(count($rows)),
            links: PageLinks::from(Cast::array($body, 'links')),
        );
    }

    /**
     * This page as a Laravel collection.
     *
     * @return Collection<int, TData>
     */
    public function collect(): Collection
    {
        return new Collection($this->data);
    }

    /**
     * @return TData|null
     */
    public function first(): mixed
    {
        return $this->data[0] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->data === [];
    }

    public function isNotEmpty(): bool
    {
        return ! $this->isEmpty();
    }

    /**
     * How many records are on this page. `$page->meta->total` is how many
     * there are in all.
     */
    public function count(): int
    {
        return count($this->data);
    }

    public function hasMorePages(): bool
    {
        return $this->links->next !== null || $this->meta->hasMorePages();
    }

    /**
     * @return Traversable<int, TData>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }

    /**
     * Every row as IMS sent it.
     *
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(
            static function (mixed $row): array {
                if ($row instanceof Arrayable) {
                    /** @var array<string, mixed> */
                    return $row->toArray();
                }

                // Every data object of this client keeps the payload on toArray(),
                // so a page answers payloads rather than a cast of its own.
                if (is_object($row) && method_exists($row, 'toArray')) {
                    /** @var array<string, mixed> */
                    return (array) $row->toArray();
                }

                return (array) $row;
            },
            $this->data,
        );
    }
}
