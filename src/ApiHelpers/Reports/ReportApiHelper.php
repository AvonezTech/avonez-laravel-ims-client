<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Reports;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Reports\Report;
use AvonezImsClient\AvonezImsClient\Data\Reports\ReportDefinition;
use AvonezImsClient\AvonezImsClient\Enums\PaymentReportView;
use AvonezImsClient\AvonezImsClient\Enums\ReportGrouping;
use AvonezImsClient\AvonezImsClient\Enums\ReportType;
use AvonezImsClient\AvonezImsClient\Support\Query;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * The seven business reports, as a client can read them.
 *
 * Each answers with the same three things: the columns it has, the rows under
 * them, and the stats that go above them — the headline figures. Where time
 * is involved there is a chart block too, ready for a charting library.
 *
 * Three rules hold for every report, and a client that does not know them
 * will read the figures wrongly:
 *
 * 1. **One currency at a time.** Money in two currencies does not add up to
 *    anything anybody can act on, so nothing here is ever summed across
 *    them. `currency` defaults to the business's own; ask for another and you
 *    get that currency's trade alone.
 * 2. **One branch, or all of them.** With a branch in scope the figures are
 *    that branch's; without one they are the whole business's. There is no
 *    third option — a report is not a comparison between branches.
 * 3. **`from` and `until` are whole days**, and default to this month so
 *    far. A day here is a UTC day, whatever branch is in scope and whatever
 *    clock that branch keeps, so the same span asked for twice reads the same
 *    both times. The business's own screens cut their days on the branch's
 *    clock instead, which is why a figure read there can differ by the trade
 *    of a few hours at either end.
 *
 * Figures come back as strings with two decimals and counts as integers. A
 * figure that cannot honestly be stated — stock nobody costed, a margin on
 * nothing — comes back null rather than zero, because a report that reads
 * unknown as zero is a report that lies.
 *
 * ```php
 * $reports = AvonezImsClient::forBranch(2)->reports();
 *
 * $sales = $reports->sales(
 *     from: '2026-12-01',
 *     until: '2026-12-31',
 *     groupBy: ReportGrouping::Product,
 * );
 *
 * $sales->headings();              // ['Product', 'Documents', 'Amount', ...]
 * $sales->stat('Net')?->value;     // '12,480.00', or null where unknowable
 *
 * foreach ($sales->records() as $row) {
 *     $row->get('label');
 *     $row->get('net');
 * }
 * ```
 */
final class ReportApiHelper extends ApiHelper
{
    private const string PATH = 'reports';

    /**
     * What there is to read, and what each one may be narrowed by. Worth
     * reading once rather than guessing at option names.
     *
     * The answer is cached. Use `fresh()` to go to IMS regardless.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, ReportDefinition>
     */
    public function available(array|Query $query = []): Collection
    {
        return $this->listCached(self::PATH, $query, ReportDefinition::from(...));
    }

    /**
     * Read one report.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function read(ReportType|string $report, array|Query $query = []): ?Report
    {
        $key = $report instanceof ReportType ? $report->value : $report;

        return $this->one(self::PATH.'/'.$this->key($key), $query, Report::from(...));
    }

    /**
     * Trade sold over a span.
     *
     * `groupBy` cuts it by period — the default, the span cut into days,
     * weeks or months according to how long it is — by product, or by party,
     * which is the customer.
     *
     * @param  int|string|list<int|string>|null  $fiscalYear  A year from `fiscalYears()`, in place of `from` and `until`.
     * @param  array<string, mixed>|Query  $query
     */
    public function sales(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $until = null,
        ReportGrouping|string|null $groupBy = null,
        ?string $currency = null,
        int|string|null $productId = null,
        int|string|null $productVariantId = null,
        int|string|array|null $fiscalYear = null,
        array|Query $query = [],
    ): ?Report {
        $built = $this->span($query, $from, $until, $currency, $fiscalYear)
            ->set('group_by', $groupBy ?? ReportGrouping::Period);

        if ($productId !== null) {
            $built = $built->set('product_id', $productId);
        }

        if ($productVariantId !== null) {
            $built = $built->set('product_variant_id', $productVariantId);
        }

        return $this->read(ReportType::Sales, $built);
    }

    /**
     * Trade bought over a span. `groupBy` works as the sales report's does,
     * with party meaning the supplier.
     *
     * @param  int|string|list<int|string>|null  $fiscalYear  A year from `fiscalYears()`, in place of `from` and `until`.
     * @param  array<string, mixed>|Query  $query
     */
    public function purchases(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $until = null,
        ReportGrouping|string|null $groupBy = null,
        ?string $currency = null,
        int|string|null $productId = null,
        int|string|null $productVariantId = null,
        int|string|array|null $fiscalYear = null,
        array|Query $query = [],
    ): ?Report {
        $built = $this->span($query, $from, $until, $currency, $fiscalYear)
            ->set('group_by', $groupBy ?? ReportGrouping::Period);

        if ($productId !== null) {
            $built = $built->set('product_id', $productId);
        }

        if ($productVariantId !== null) {
            $built = $built->set('product_variant_id', $productVariantId);
        }

        return $this->read(ReportType::Purchases, $built);
    }

    /**
     * What came in, what it cost, and what is left.
     *
     * `separateDiscounts` false folds discounts into the revenue line instead
     * of showing them as their own.
     *
     * @param  int|string|list<int|string>|null  $fiscalYear  A year from `fiscalYears()`, in place of `from` and `until`.
     * @param  array<string, mixed>|Query  $query
     */
    public function profitLoss(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $until = null,
        ?string $currency = null,
        bool $separateDiscounts = true,
        int|string|array|null $fiscalYear = null,
        array|Query $query = [],
    ): ?Report {
        return $this->read(
            ReportType::ProfitLoss,
            $this->span($query, $from, $until, $currency, $fiscalYear)
                ->set('separate_discounts', $separateDiscounts),
        );
    }

    /**
     * Stock product by product: what is held and what it is worth, what sold
     * and what that cost, what was written off, and the profit both actual
     * and projected.
     *
     * Watch the `uncosted_stock` and `uncosted_sales` flags on a row: they
     * say the figure beside them is missing a cost nobody recorded, which is
     * why it is not simply low.
     *
     * @param  int|string|list<int|string>|null  $fiscalYear  A year from `fiscalYears()`, in place of `from` and `until`.
     * @param  array<string, mixed>|Query  $query
     */
    public function inventory(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $until = null,
        ?string $currency = null,
        int|string|null $productId = null,
        int|string|null $productVariantId = null,
        int|string|null $supplierId = null,
        int|string|array|null $fiscalYear = null,
        array|Query $query = [],
    ): ?Report {
        $built = $this->span($query, $from, $until, $currency, $fiscalYear);

        if ($productId !== null) {
            $built = $built->set('product_id', $productId);
        }

        if ($productVariantId !== null) {
            $built = $built->set('product_variant_id', $productVariantId);
        }

        if ($supplierId !== null) {
            $built = $built->set('supplier_id', $supplierId);
        }

        return $this->read(ReportType::Inventory, $built);
    }

    /**
     * Money in and out.
     *
     * `view` is by how it was paid (the default), by who it was with, or by
     * how overdue it is. Remember that credit is never money the business
     * has.
     *
     * @param  int|string|list<int|string>|null  $fiscalYear  A year from `fiscalYears()`, in place of `from` and `until`.
     * @param  array<string, mixed>|Query  $query
     */
    public function payments(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $until = null,
        PaymentReportView|string|null $view = null,
        ?string $currency = null,
        int|string|array|null $fiscalYear = null,
        array|Query $query = [],
    ): ?Report {
        return $this->read(
            ReportType::Payments,
            $this->span($query, $from, $until, $currency, $fiscalYear)
                ->set('view', $view ?? PaymentReportView::Method),
        );
    }

    /**
     * Each customer's trade over the span beside their account as it stands
     * today: settled, on credit, due, overdue.
     *
     * @param  int|string|list<int|string>|null  $fiscalYear  A year from `fiscalYears()`, in place of `from` and `until`.
     * @param  array<string, mixed>|Query  $query
     */
    public function customers(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $until = null,
        ?string $currency = null,
        int|string|array|null $fiscalYear = null,
        array|Query $query = [],
    ): ?Report {
        return $this->read(ReportType::Customers, $this->span($query, $from, $until, $currency, $fiscalYear));
    }

    /**
     * Each supplier's trade over the span beside their account as it stands
     * today.
     *
     * @param  int|string|list<int|string>|null  $fiscalYear  A year from `fiscalYears()`, in place of `from` and `until`.
     * @param  array<string, mixed>|Query  $query
     */
    public function suppliers(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $until = null,
        ?string $currency = null,
        int|string|array|null $fiscalYear = null,
        array|Query $query = [],
    ): ?Report {
        return $this->read(ReportType::Suppliers, $this->span($query, $from, $until, $currency, $fiscalYear));
    }

    /**
     * The span and currency every report shares. Anything left null is left
     * to IMS, which defaults the span to this month so far and the currency
     * to the business's own.
     *
     * A named fiscal year settles the span on its own: it is the same question
     * as `from` and `until` asked without having to know when the year starts,
     * so IMS reads the year and ignores the dates.
     *
     * @param  int|string|list<int|string>|null  $fiscalYear
     * @param  array<string, mixed>|Query  $query
     */
    private function span(
        array|Query $query,
        DateTimeInterface|string|null $from,
        DateTimeInterface|string|null $until,
        ?string $currency,
        int|string|array|null $fiscalYear = null,
    ): Query {
        $built = Query::make($query);

        if ($from !== null) {
            $built = $built->from($from);
        }

        if ($until !== null) {
            $built = $built->until($until);
        }

        if ($currency !== null) {
            $built = $built->set('currency', $currency);
        }

        if ($fiscalYear !== null) {
            $built = $built->fiscalYear(...is_array($fiscalYear) ? $fiscalYear : [$fiscalYear]);
        }

        return $built;
    }
}
