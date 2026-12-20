<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Platform;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Platform\FiscalYear;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * The years the books are read by, most recent first, with the one today falls
 * in marked.
 *
 * Reports take them: pass one — or several — and the span is settled from the
 * year rather than from two dates a client would otherwise have to know.
 *
 * ```php
 * $year = Ims::fiscalYears()->current();
 *
 * Ims::reports()->profitLoss(fiscalYear: $year?->id);
 * ```
 *
 * The list is the platform's rather than one business's: in this market a
 * fiscal year is the same year for everybody. An installation that has named
 * none answers with an empty list, and reports are then asked about dates as
 * before.
 *
 * The answer is cached, because it barely changes. Use `fresh()` to go to IMS
 * regardless.
 */
final class FiscalYearApiHelper extends ApiHelper
{
    private const string PATH = 'fiscal-years';

    /**
     * Every year IMS knows, most recent first.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, FiscalYear>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->listCached(self::PATH, $query, FiscalYear::from(...));
    }

    /**
     * The year today falls in, where the installation has named one.
     */
    public function current(): ?FiscalYear
    {
        return $this->all()->first(static fn (FiscalYear $year): bool => $year->isCurrent);
    }

    /**
     * One year by its id. There is no endpoint for a single year, so this
     * reads the list — which is cached — and picks it out.
     */
    public function find(int $id): ?FiscalYear
    {
        return $this->all()->first(static fn (FiscalYear $year): bool => $year->id === $id);
    }

    /**
     * The year a day falls in, for a client that holds a date and wants the
     * year's figures around it.
     */
    public function covering(DateTimeInterface|string $date): ?FiscalYear
    {
        return $this->all()->first(static fn (FiscalYear $year): bool => $year->covers($date));
    }
}
