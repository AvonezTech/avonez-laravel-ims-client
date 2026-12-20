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
 * Something the business buys, holds or sells.
 *
 * A few fields are worth knowing before you write to this. `salesPrice` is a
 * list because the same goods may be priced per piece, per dozen and per litre
 * at once, each in its own currency; IMS picks the tier that fits what is being
 * sold. `baseMeasurementUnit` is what every batch of it is read in, which is
 * what lets stock be totalled honestly. And `hasVariants` decides whether stock
 * is kept against the product or against each of its variants.
 *
 * Whether a product belongs to one branch or to the whole business is the
 * business's own catalogue setting, not the caller's — read it from the
 * settings helper.
 */
final readonly class Product
{
    use HasRawPayload;

    /**
     * @param  array<array-key, mixed>  $specifications
     * @param  list<string>  $measurementUnits
     * @param  list<UnitConversion>  $unitConversions
     * @param  list<PriceTier>  $salesPrice
     * @param  list<ProductVariant>  $variants
     * @param  list<SubItem>  $subItems
     * @param  list<RecipeLine>  $recipes
     * @param  list<AddOn>  $addOns
     * @param  list<Media>  $media
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly string $name,
        public readonly ?string $slug,
        public readonly ?string $description,
        public readonly array $specifications,
        public readonly ?string $sku,
        public readonly ?string $barcode,
        public readonly ?int $categoryId,
        public readonly ?int $brandId,
        public readonly ?int $productTypeId,
        public readonly bool $hasVariants,
        public readonly bool $isActive,
        public readonly ?string $baseMeasurementUnit,
        public readonly array $measurementUnits,
        public readonly array $unitConversions,
        public readonly array $salesPrice,
        public readonly ?string $reorderLevel,
        public readonly ?string $reorderMeasurementUnit,
        public readonly ?Category $category,
        public readonly ?Brand $brand,
        public readonly ?ProductType $productType,
        public readonly array $variants,
        public readonly array $subItems,
        public readonly array $recipes,
        /**
         * The extras offered with it, which every variant of it is offered
         * too. Only filled where you asked with include('addOns').
         */
        public readonly array $addOns,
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
            name: Cast::requiredString($data, 'name'),
            slug: Cast::string($data, 'slug'),
            description: Cast::string($data, 'description'),
            specifications: Cast::array($data, 'specifications'),
            sku: Cast::string($data, 'sku'),
            barcode: Cast::string($data, 'barcode'),
            categoryId: Cast::int($data, 'category_id'),
            brandId: Cast::int($data, 'brand_id'),
            productTypeId: Cast::int($data, 'product_type_id'),
            hasVariants: Cast::bool($data, 'has_variants'),
            isActive: Cast::bool($data, 'is_active'),
            baseMeasurementUnit: Cast::string($data, 'base_measurement_unit'),
            measurementUnits: Cast::strings($data, 'measurement_units'),
            unitConversions: Cast::objects($data, 'unit_conversions', UnitConversion::from(...)),
            salesPrice: Cast::objects($data, 'sales_price', PriceTier::from(...)),
            reorderLevel: Cast::string($data, 'reorder_level'),
            reorderMeasurementUnit: Cast::string($data, 'reorder_measurement_unit'),
            category: Cast::object($data, 'category', Category::from(...)),
            brand: Cast::object($data, 'brand', Brand::from(...)),
            productType: Cast::object($data, 'product_type', ProductType::from(...)),
            variants: Cast::objects($data, 'variants', ProductVariant::from(...)),
            subItems: Cast::objects($data, 'sub_items', SubItem::from(...)),
            recipes: Cast::objects($data, 'recipes', RecipeLine::from(...)),
            addOns: Cast::objects($data, 'add_ons', AddOn::from(...)),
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

    /**
     * What it sells for in one currency, where it has a price in it at all.
     */
    public function priceIn(string $currency): ?PriceTier
    {
        foreach ($this->salesPrice as $tier) {
            if ($tier->currency === $currency) {
                return $tier;
            }
        }

        return null;
    }
}
