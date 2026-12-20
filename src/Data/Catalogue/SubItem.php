<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Catalogue;

use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Data\Shared\PriceTier;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * A portion of something — a glass out of a bottle, a slice off a cake.
 *
 * Selling one draws its `portionQuantity` out of the product's own stock, in
 * the unit named here, which must be one the product's unit converts to.
 * Changing the portion changes what future sales draw; it does not re-draw what
 * past sales already took.
 */
final readonly class SubItem
{
    use HasRawPayload;

    /**
     * @param  list<PriceTier>  $salesPrice
     * @param  list<Media>  $media
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?int $productId,
        public readonly ?int $productVariantId,
        public readonly string $name,
        public readonly ?string $portionQuantity,
        public readonly ?string $measurementUnit,
        public readonly ?string $measurementUnitSymbol,
        public readonly array $salesPrice,
        public readonly bool $isActive,
        public readonly ?Product $product,
        public readonly ?ProductVariant $productVariant,
        /** Only filled where you asked with include('media'). */
        public readonly array $media,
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
            name: Cast::requiredString($data, 'name'),
            portionQuantity: Cast::string($data, 'portion_quantity'),
            measurementUnit: Cast::string($data, 'measurement_unit'),
            measurementUnitSymbol: Cast::string($data, 'measurement_unit_symbol'),
            salesPrice: Cast::objects($data, 'sales_price', PriceTier::from(...)),
            isActive: Cast::bool($data, 'is_active'),
            product: Cast::object($data, 'product', Product::from(...)),
            productVariant: Cast::object($data, 'product_variant', ProductVariant::from(...)),
            media: Cast::objects($data, 'media', Media::from(...)),
            organizationId: Cast::int($data, 'organization_id'),
            branchId: Cast::int($data, 'branch_id'),
            createdAt: Cast::date($data, 'created_at'),
            updatedAt: Cast::date($data, 'updated_at'),
            raw: $data,
        );
    }
}
