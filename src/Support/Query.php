<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Support;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;

/**
 * Builds the query string IMS expects, so a caller need not remember that
 * filters are bracketed, includes are comma separated and booleans go over
 * the wire as 1 and 0.
 *
 * Every helper that takes a query accepts either one of these or a plain
 * array, so neither style is ever forced on you.
 *
 * ```php
 * Ims::products()->list(
 *     Query::make()
 *         ->filter('category_id', 4)
 *         ->filter('is_active', true)
 *         ->search('spring water')
 *         ->include('productVariants', 'brand')
 *         ->sort('-updated_at')
 *         ->perPage(100)
 * );
 * ```
 *
 * @implements Arrayable<string, scalar>
 */
final class Query implements Arrayable
{
    /**
     * @param  array<string, scalar>  $parameters
     */
    private function __construct(private array $parameters = []) {}

    /**
     * @param  array<string, mixed>|self  $parameters
     */
    public static function make(array|self $parameters = []): self
    {
        if ($parameters instanceof self) {
            return clone $parameters;
        }

        $query = new self;

        foreach ($parameters as $key => $value) {
            $query = $query->set($key, $value);
        }

        return $query;
    }

    /**
     * Normalise whatever a caller passed into the array the HTTP client wants.
     *
     * @param  array<string, mixed>|self  $query
     * @return array<string, scalar>
     */
    public static function resolve(array|self $query): array
    {
        return self::make($query)->toArray();
    }

    /**
     * One of IMS's bracketed filters. Pass null for a filter IMS reads as the
     * literal `null` — `filter[parent_category_id]=null` is how you ask for
     * the top level of a tree.
     */
    public function filter(string $field, mixed $value): self
    {
        return $this->set("filter[{$field}]", $value);
    }

    /**
     * Several filters at once.
     *
     * @param  array<string, mixed>  $filters
     */
    public function filters(array $filters): self
    {
        $query = $this;

        foreach ($filters as $field => $value) {
            $query = $query->filter($field, $value);
        }

        return $query;
    }

    /**
     * IMS's partial match. What it looks at differs by endpoint — a product
     * searches name, SKU, barcode and description; a category only its name.
     */
    public function search(string $term): self
    {
        return $this->set('search', $term);
    }

    /**
     * Relations to load. Each endpoint documents which it understands.
     */
    public function include(string ...$relations): self
    {
        $existing = $this->parameters['include'] ?? null;

        $all = array_filter(array_merge(
            is_string($existing) ? explode(',', $existing) : [],
            $relations,
        ));

        return $this->set('include', implode(',', array_unique($all)));
    }

    /**
     * Prefix the field with `-` to reverse it, as IMS does.
     */
    public function sort(string $field): self
    {
        return $this->set('sort', $field);
    }

    /**
     * Up to 200 per page, or the string `all` for every record in one answer.
     */
    public function perPage(int|string $perPage): self
    {
        return $this->set('per_page', $perPage);
    }

    public function page(int $page): self
    {
        return $this->set('page', $page);
    }

    /**
     * Everything IMS sends in one answer. Use it for small reference lists;
     * for a catalogue, prefer the helper's `lazy()`, which walks the pages.
     */
    public function all(): self
    {
        return $this->perPage('all');
    }

    /**
     * Only what has changed since then. This is how a sync is built.
     */
    public function updatedSince(DateTimeInterface|string $timestamp): self
    {
        return $this->set('updated_since', $timestamp);
    }

    /**
     * IMS reads `from` and `until` as whole days on the documents and reports.
     */
    public function from(DateTimeInterface|string $date): self
    {
        return $this->set('from', $date);
    }

    public function until(DateTimeInterface|string $date): self
    {
        return $this->set('until', $date);
    }

    /**
     * Read a report over whole fiscal years rather than between two dates.
     * Named years settle the span, and `from` and `until` are then ignored.
     *
     * Several at once read as one period, from the earliest start to the
     * latest end — not as a comparison between the years.
     *
     * Each year goes over the wire as its own `fiscal_year[n]`, because IMS
     * reads the parameter as a list: a comma-joined string is not a number and
     * would be dropped, leaving a report that quietly answered about this
     * month instead.
     *
     * ```php
     * Query::make()->fiscalYear(2);
     * Query::make()->fiscalYear(1, 2);   // the two years as one span
     * ```
     */
    public function fiscalYear(int|string ...$years): self
    {
        $query = $this;

        foreach (array_values($years) as $index => $year) {
            $query = $query->set("fiscal_year[{$index}]", $year);
        }

        return $query;
    }

    /**
     * Include the soft-deleted records — withdrawn catalogue, voided
     * documents — alongside the live ones.
     */
    public function withTrashed(bool $withTrashed = true): self
    {
        return $this->set('with_trashed', $withTrashed);
    }

    /**
     * Only the soft-deleted records.
     */
    public function onlyTrashed(bool $onlyTrashed = true): self
    {
        return $this->set('only_trashed', $onlyTrashed);
    }

    /**
     * On customers and suppliers: include what they owe, per currency.
     */
    public function withAccount(bool $withAccount = true): self
    {
        return $this->set('with_account', $withAccount);
    }

    /**
     * Anything else IMS documents on an endpoint — a report's `group_by`, say.
     */
    public function set(string $key, mixed $value): self
    {
        $clone = clone $this;
        $clone->parameters[$key] = self::normalise($value);

        return $clone;
    }

    public function forget(string $key): self
    {
        $clone = clone $this;
        unset($clone->parameters[$key]);

        return $clone;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->parameters);
    }

    /**
     * @return array<string, scalar>
     */
    public function toArray(): array
    {
        return $this->parameters;
    }

    /**
     * A value as IMS wants to read it: booleans as 1 and 0, enums as their
     * backing value, dates as ISO 8601, a null filter as the word `null`.
     */
    private static function normalise(mixed $value): string|int|float
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 1 : 0,
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            is_array($value) => implode(',', array_map(
                static fn (mixed $item): string => $item instanceof BackedEnum
                    ? (string) $item->value
                    : (is_scalar($item) ? (string) $item : ''),
                $value,
            )),
            is_scalar($value) => $value,
            default => '',
        };
    }
}
