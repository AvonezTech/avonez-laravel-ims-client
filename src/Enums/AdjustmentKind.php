<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Enums;

/**
 * What a `manual_adjustments` line on a sale or a purchase is: an adjustment
 * entered by hand on that document alone, rather than one attached to the
 * catalogue.
 *
 * The order the pricing engine works in still holds: discounts come off, then
 * charges go on what is left, then tax is worked out on the two together.
 */
enum AdjustmentKind: string
{
    case Discount = 'discount';

    case Charge = 'charge';

    case Tax = 'tax';

    public function label(): string
    {
        return match ($this) {
            self::Discount => 'Discount',
            self::Charge => 'Charge',
            self::Tax => 'Tax',
        };
    }
}
