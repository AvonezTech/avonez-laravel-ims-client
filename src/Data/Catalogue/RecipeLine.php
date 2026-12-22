<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Catalogue;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * One component of something the business makes.
 *
 * A recipe is what lets a sale go through on stock that is not there: what the
 * batches cannot cover is made from the recipe where there is one. Changing a
 * recipe changes what is made from now on; nothing already made is re-costed.
 *
 * A line that is not active is paused: it stays on the recipe and is skipped
 * when the product is made, which is how a component is taken out of use
 * without losing what it was.
 */
final readonly class RecipeLine
{
    use HasRawPayload;

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?int $productId,
        public readonly ?int $productVariantId,
        public readonly ?int $componentProductId,
        public readonly ?int $componentProductVariantId,
        public readonly ?string $quantity,
        public readonly ?string $measurementUnit,
        public readonly ?string $measurementUnitSymbol,
        public readonly ?string $note,
        /** A paused line stays on the recipe and is skipped when the product is made. */
        public readonly bool $isActive,
        public readonly ?Product $componentProduct,
        public readonly ?ProductVariant $componentProductVariant,
        public readonly ?int $organizationId,
        public readonly ?int $branchId,
        public readonly ?CarbonImmutable $createdAt,
        public readonly ?CarbonImmutable $updatedAt,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            id: Cast::requiredInt($data, 'id'),
            productId: Cast::int($data, 'product_id'),
            productVariantId: Cast::int($data, 'product_variant_id'),
            componentProductId: Cast::int($data, 'component_product_id'),
            componentProductVariantId: Cast::int($data, 'component_product_variant_id'),
            quantity: Cast::string($data, 'quantity'),
            measurementUnit: Cast::string($data, 'measurement_unit'),
            measurementUnitSymbol: Cast::string($data, 'measurement_unit_symbol'),
            note: Cast::string($data, 'note'),
            isActive: Cast::bool($data, 'is_active'),
            componentProduct: Cast::object($data, 'component_product', Product::from(...)),
            componentProductVariant: Cast::object($data, 'component_product_variant', ProductVariant::from(...)),
            organizationId: Cast::int($data, 'organization_id'),
            branchId: Cast::int($data, 'branch_id'),
            createdAt: Cast::date($data, 'created_at'),
            updatedAt: Cast::date($data, 'updated_at'),
            raw: $data,
        );
    }
}
