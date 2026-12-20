<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Reports;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Illuminate\Support\Collection;

/**
 * A business report: the columns it has, the rows under them, and the headline
 * figures that go above them.
 *
 * Three rules hold for every report, and a client that does not know them will
 * read the figures wrongly. One currency at a time — nothing is ever summed
 * across currencies, and asking for another gets that currency's trade alone.
 * One branch, or all of them — there is no third option, because a report is
 * not a comparison between branches. And `from` and `until` are whole days,
 * defaulting to this month so far.
 *
 * Figures come back as strings with two decimals and counts as integers. A
 * figure that cannot honestly be stated — stock nobody costed, a margin on
 * nothing — comes back null rather than zero.
 */
final readonly class Report
{
    use HasRawPayload;

    /**
     * @param  array<array-key, mixed>  $filters
     * @param  list<ReportColumn>  $columns
     * @param  array<array-key, mixed>  $rows
     * @param  list<ReportStat>  $stats
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $report,
        public readonly ?string $title,
        public readonly array $filters,
        public readonly array $columns,
        public readonly array $rows,
        public readonly array $stats,
        /** Only where time is involved. */
        public readonly ?ReportChart $chart,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            report: Cast::requiredString($data, 'report'),
            title: Cast::string($data, 'title'),
            filters: Cast::array($data, 'filters'),
            columns: Cast::objects($data, 'columns', ReportColumn::from(...)),
            rows: Cast::array($data, 'rows'),
            stats: Cast::objects($data, 'stats', ReportStat::from(...)),
            chart: Cast::object($data, 'chart', ReportChart::from(...)),
            raw: $data,
        );
    }

    /**
     * The rows as Laravel collections, which is usually how you want to walk
     * them. A report's rows differ from report to report, so they are kept as
     * the keyed arrays IMS sent rather than forced into one shape.
     *
     * @return Collection<int, Collection<string, mixed>>
     */
    public function records(): Collection
    {
        $records = [];

        foreach (array_values($this->rows) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $keyed = [];

            foreach ($row as $column => $value) {
                $keyed[(string) $column] = $value;
            }

            $records[] = new Collection($keyed);
        }

        return new Collection($records);
    }

    /**
     * One headline figure by its label.
     */
    public function stat(string $label): ?ReportStat
    {
        foreach ($this->stats as $stat) {
            if ($stat->label === $label) {
                return $stat;
            }
        }

        return null;
    }

    /**
     * The fiscal years this report was actually read over, in the order they
     * run — empty where it was asked about dates instead.
     *
     * IMS echoes back the years that exist, so a client that named one which
     * does not can tell that from a year whose figures are simply empty.
     *
     * @return list<int>
     */
    public function fiscalYearIds(): array
    {
        $ids = $this->filters['fiscal_year_ids'] ?? null;

        if (! is_array($ids)) {
            return [];
        }

        $out = [];

        foreach ($ids as $id) {
            if (is_numeric($id)) {
                $out[] = (int) $id;
            }
        }

        return $out;
    }

    /**
     * The currency every figure in this answer is in.
     */
    public function currency(): ?string
    {
        $value = $this->filters['currency'] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * The headings of the columns, in order.
     *
     * @return list<string>
     */
    public function headings(): array
    {
        return array_map(
            static fn (ReportColumn $column): string => $column->heading ?? $column->key,
            $this->columns,
        );
    }
}
