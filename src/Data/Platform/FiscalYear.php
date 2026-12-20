<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Platform;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * One of the years the books are read by.
 *
 * Pass its id to a report as `fiscalYear` and the report is read over that
 * span, which saves a client having to know when a year starts — in this
 * market it is not January.
 *
 * The list is the platform's rather than one business's: a fiscal year is the
 * same year for everybody here. An installation that has named none answers
 * with an empty list, and reports are then asked about dates as before.
 */
final readonly class FiscalYear
{
    use HasRawPayload;

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        /** As the business writes it: `2082/83`. */
        public readonly string $name,
        public readonly ?CarbonImmutable $startDate,
        public readonly ?CarbonImmutable $endDate,
        /** Whether today falls in it. */
        public readonly bool $isCurrent,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            id: Cast::requiredInt($data, 'id'),
            name: Cast::requiredString($data, 'name'),
            startDate: Cast::date($data, 'start_date'),
            endDate: Cast::date($data, 'end_date'),
            isCurrent: Cast::bool($data, 'is_current'),
            raw: $data,
        );
    }

    /**
     * Whether a day falls inside this year.
     */
    public function covers(DateTimeInterface|string $date): bool
    {
        if (! $this->startDate instanceof CarbonImmutable || ! $this->endDate instanceof CarbonImmutable) {
            return false;
        }

        $day = $date instanceof DateTimeInterface
            ? CarbonImmutable::instance($date)
            : CarbonImmutable::parse($date);

        return $day->betweenIncluded($this->startDate->startOfDay(), $this->endDate->endOfDay());
    }
}
