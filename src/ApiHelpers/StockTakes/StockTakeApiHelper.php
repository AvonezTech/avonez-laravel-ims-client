<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\StockTakes;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\StockTakes\ListedLines;
use AvonezImsClient\AvonezImsClient\Data\StockTakes\StockTake;
use AvonezImsClient\AvonezImsClient\Data\StockTakes\StockTakeLine;
use AvonezImsClient\AvonezImsClient\Enums\StockTakeStatus;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Counting stock.
 *
 * Counting is deliberately in four steps, because a count that writes to
 * stock as it goes cannot be checked before it is believed:
 *
 * 1. **Open** a take with `create()`. It is a draft.
 * 2. **List** the batches onto it with `listBatches()`, narrowed to some
 *    categories or storage areas if you like. Every batch at the branch that
 *    holds stock is listed, and a batch already on the take is not listed
 *    twice.
 * 3. **Count** them with `recordCounts()`, as many times as it takes.
 *    Nothing in stock has changed yet.
 * 4. **Post** it with `post()`. Now every counted batch is set to what was
 *    found: a shortfall goes out as wastage with the reason `lost`, so the
 *    loss reads on the profit and loss and the wastage report like any other
 *    write-off, and a surplus comes in as an adjustment.
 *
 * Two things follow from this that a client should hold on to. A
 * `counted_quantity` of null is **not** a count of zero — an uncounted line
 * is left alone when the take is posted. And the comparison is made against
 * what each batch holds **at the moment of posting**, not when it was
 * listed, so a take should be posted as soon as the counting is done.
 *
 * A posted take cannot change and cannot be deleted. It is the record of what
 * was found.
 *
 * ```php
 * $takes = AvonezImsClient::forBranch(2)->stockTakes();
 *
 * $take = $takes->create('Month end, dry store only.');
 *
 * $takes->listBatches($take->id, categoryIds: [4], storageAreaIds: [1]);
 *
 * $takes->recordCounts($take->id, [
 *     ['inventory_id' => 318, 'counted_quantity' => 22, 'note' => 'Two crushed.'],
 * ]);
 *
 * $takes->post($take->id);
 * ```
 *
 * A count is of one branch's shelves, so a branch must be in scope to open
 * one.
 */
final class StockTakeApiHelper extends ApiHelper
{
    private const string PATH = 'stock-takes';

    /**
     * One page of stock takes.
     *
     * Filter by `status` — `draft` or `posted`. Relation to `include()`:
     * `lines`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<StockTake>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, StockTake::from(...));
    }

    /**
     * Every stock take in one answer.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, StockTake>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, StockTake::from(...));
    }

    /**
     * Every stock take, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, StockTake>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, StockTake::from(...));
    }

    /**
     * One stock take by its id.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?StockTake
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, StockTake::from(...));
    }

    /**
     * The takes still being counted.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<StockTake>
     */
    public function drafts(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('status', StockTakeStatus::Draft));
    }

    /**
     * The takes on the record.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<StockTake>
     */
    public function posted(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('status', StockTakeStatus::Posted));
    }

    // -----------------------------------------------------------------
    // Lines
    // -----------------------------------------------------------------

    /**
     * One line per batch on the take.
     *
     * A `countedQuantity` of null means nobody has counted it yet. Before the
     * take is posted `expectedQuantity` is null: what the books say is read
     * off the batch itself, because it is still moving. It is written onto
     * the line at the moment of posting, which is the figure the count was
     * actually judged against.
     *
     * Filter with `filter[counted]` for only the counted lines or only the
     * uncounted. Relations to `include()`: `inventory`, `product`,
     * `productVariant`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<StockTakeLine>
     */
    public function lines(int|string $id, array|Query $query = []): Paginated
    {
        return $this->page(self::PATH.'/'.$this->key($id).'/lines', $query, StockTakeLine::from(...));
    }

    /**
     * Every line of a take in one answer — which is what a counting device
     * wants before it starts.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, StockTakeLine>
     */
    public function allLines(int|string $id, array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH.'/'.$this->key($id).'/lines', $query, StockTakeLine::from(...));
    }

    /**
     * The lines nobody has counted yet.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, StockTakeLine>
     */
    public function uncountedLines(int|string $id, array|Query $query = []): Collection
    {
        return $this->allLines($id, Query::make($query)->filter('counted', false));
    }

    // -----------------------------------------------------------------
    // Writing
    // -----------------------------------------------------------------

    /**
     * Open a stock take, as an empty draft at the branch in scope.
     */
    public function create(?string $note = null): ?StockTake
    {
        return $this->write(
            'POST',
            self::PATH,
            $note === null ? [] : ['note' => $note],
            StockTake::from(...),
        );
    }

    /**
     * Amend the note on a draft. The counts are amended with
     * `recordCounts()`.
     */
    public function update(int|string $id, string $note): ?StockTake
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), ['note' => $note], StockTake::from(...));
    }

    /**
     * Abandon a draft. A posted take is the record of what was found and
     * stays.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * Put every batch at the take's branch that holds stock onto it, narrowed
     * to some categories or storage areas where they are given.
     *
     * A batch already on the take is not listed twice, so this can be called
     * again after more stock has arrived.
     *
     * Narrowing by storage area is refused with a 422 against
     * `storage_area_ids` on a plan that does not carry shelves, the way the
     * screens offer no area picker there. Leave the areas off and the whole
     * branch is counted.
     *
     * @param  list<int|string>  $categoryIds
     * @param  list<int|string>  $storageAreaIds
     */
    public function listBatches(
        int|string $id,
        array $categoryIds = [],
        array $storageAreaIds = [],
    ): ?ListedLines {
        $payload = [];

        if ($categoryIds !== []) {
            $payload['category_ids'] = $categoryIds;
        }

        if ($storageAreaIds !== []) {
            $payload['storage_area_ids'] = $storageAreaIds;
        }

        return $this->write(
            'POST',
            self::PATH.'/'.$this->key($id).'/lines',
            $payload,
            ListedLines::from(...),
        );
    }

    /**
     * Send what was found, for as many lines as you like, as often as you
     * like. Nothing in stock changes until the take is posted.
     *
     * Address a line by its `id`, or by the `inventory_id` of the batch it is
     * for — a counting device that knows batches and not line ids can send
     * the batch. Send `counted_quantity: null` to put a line back to
     * uncounted, which is not the same as counting zero.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return Paginated<StockTakeLine>
     */
    public function recordCounts(int|string $id, array $lines): Paginated
    {
        return $this->writePage(
            'PATCH',
            self::PATH.'/'.$this->key($id).'/counts',
            ['lines' => $lines],
            StockTakeLine::from(...),
        );
    }

    /**
     * Post the take: bring every counted batch to what was found.
     *
     * A shortfall leaves the batch as wastage with the reason `lost`,
     * carrying what it was worth, so it reads on the wastage and profit
     * reports like any other write-off; a surplus comes in as an adjustment.
     * Each line keeps the movement it caused, and `expectedQuantity` is
     * written down as what the batch actually held at this moment.
     *
     * Uncounted lines are left alone. At least one line must be counted. Once
     * posted, the take cannot change.
     */
    public function post(int|string $id): ?StockTake
    {
        return $this->write(
            'POST',
            self::PATH.'/'.$this->key($id).'/post',
            [],
            StockTake::from(...),
        );
    }
}
