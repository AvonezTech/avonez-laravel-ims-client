<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Catalogue;

use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Data\Shared\PriceTier;
use AvonezImsClient\AvonezImsClient\Data\Shared\UnitConversion;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * One version of a product that sells in variants — a colour, a size.
 *
 * Where a product has variants, stock is kept against the variant rather than
 * against the product, because that is what is actually on the shelf.
 *
 * A variant need not price itself: `inheritsSalesPrice` tells you whether the
 * price list is its own or its product's, and `effectiveSalesPrice` is what it
 * sells at either way. The same holds for its specifications.
 *
 * Add-ons are the exception to that rule — they add up rather than override.
 * `addOns` is what this variant was given of its own and `effectiveAddOns` is
 * that plus everything its product offers, which is what a till showing extras
 * has to read.
 */
final readonly class ProductVariant
{
    use HasRawPayload;

    /**
     * @param  array<array-key, mixed>  $specifications
     * @param  array<array-key, mixed>  $effectiveSpecifications
     * @param  list<UnitConversion>  $unitConversions
     * @param  list<PriceTier>  $salesPrice
     * @param  list<PriceTier>  $effectiveSalesPrice
     * @param  list<AddOn>  $addOns
     * @param  list<AddOn>  $effectiveAddOns
     * @param  list<Media>  $media
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly ?int $productId,
        public readonly string $name,
        public readonly ?string $slug,
        public readonly ?string $description,
        public readonly array $specifications,
        public readonly array $effectiveSpecifications,
        public readonly ?string $sku,
        public readonly ?string $barcode,
        public readonly bool $isActive,
        public readonly ?string $baseMeasurementUnit,
        public readonly array $unitConversions,
        public readonly array $salesPrice,
        public readonly bool $inheritsSalesPrice,
        /** What it actually sells at. */
        public readonly array $effectiveSalesPrice,
        public readonly ?string $reorderLevel,
        public readonly ?string $reorderMeasurementUnit,
        public readonly ?Product $product,
        /** The extras given to this variant in its own right. */
        public readonly array $addOns,
        /** What it actually offers: its own extras plus its product's. */
        public readonly array $effectiveAddOns,
        /** Only filled where you asked with include('media'). */
        public readonly array $media,
        public readonly ?int $organizationId,
        public readonly ?int $branchId,
        public readonly ?CarbonImmutable $createdAt,
        public readonly ?CarbonImmutable $updatedAt,
        public readonly ?CarbonImmutable $deletedAt,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            id: Cast::requiredInt($data, 'id'),
            externalId: Cast::string($data, 'external_id'),
            productId: Cast::int($data, 'product_id'),
            name: Cast::requiredString($data, 'name'),
            slug: Cast::string($data, 'slug'),
            description: Cast::string($data, 'description'),
            specifications: Cast::array($data, 'specifications'),
            effectiveSpecifications: Cast::array($data, 'effective_specifications'),
            sku: Cast::string($data, 'sku'),
            barcode: Cast::string($data, 'barcode'),
            isActive: Cast::bool($data, 'is_active'),
            baseMeasurementUnit: Cast::string($data, 'base_measurement_unit'),
            unitConversions: Cast::objects($data, 'unit_conversions', UnitConversion::from(...)),
            salesPrice: Cast::objects($data, 'sales_price', PriceTier::from(...)),
            inheritsSalesPrice: Cast::bool($data, 'inherits_sales_price'),
            effectiveSalesPrice: Cast::objects($data, 'effective_sales_price', PriceTier::from(...)),
            reorderLevel: Cast::string($data, 'reorder_level'),
            reorderMeasurementUnit: Cast::string($data, 'reorder_measurement_unit'),
            product: Cast::object($data, 'product', Product::from(...)),
            addOns: Cast::objects($data, 'add_ons', AddOn::from(...)),
            effectiveAddOns: Cast::objects($data, 'effective_add_ons', AddOn::from(...)),
            media: Cast::objects($data, 'media', Media::from(...)),
            organizationId: Cast::int($data, 'organization_id'),
            branchId: Cast::int($data, 'branch_id'),
            createdAt: Cast::date($data, 'created_at'),
            updatedAt: Cast::date($data, 'updated_at'),
            deletedAt: Cast::date($data, 'deleted_at'),
            raw: $data,
        );
    }

    /**
     * Whether the record has been withdrawn. It still reads, so that history
     * pointing at it still makes sense, and `restore()` brings it back.
     */
    public function isTrashed(): bool
    {
        return $this->deletedAt !== null;
    }
}
