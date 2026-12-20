<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Enums;

/**
 * How the sales and purchases reports cut the span.
 */
enum ReportGrouping: string
{
    /** The span cut into days, weeks or months according to how long it is. */
    case Period = 'period';

    case Product = 'product';

    /** The category its products are filed under. */
    case Category = 'category';

    /** The customer on a sales report, the supplier on a purchases one. */
    case Party = 'party';

    public function label(): string
    {
        return match ($this) {
            self::Period => 'Period',
            self::Product => 'Product',
            self::Category => 'Category',
            self::Party => 'Party',
        };
    }
}
