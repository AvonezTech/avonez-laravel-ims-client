<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Catalogue;

use AvonezImsClient\AvonezImsClient\Data\Shared\PriceTier;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * An optional extra offered with something: a sauce with a meal, gift wrap
 * with a gift, a longer warranty with an appliance.
 *
 * An add-on is written once and offered many times. `products` and
 * `productVariants` are where it is offered; nothing is copied onto them, so
 * correcting the price here corrects it everywhere — and a document already
 * sold keeps the money it was charged.
 *
 * It holds no stock. `salesPrice` is a list for the same reason a product's
 * is: one entry per currency and quantity tier, and an add-on with no entry
 * for the currency of a sale is not offered in that currency rather than
 * offered free. An extra that genuinely comes out of the stockroom is a
 * sub-item or a bundle, not an add-on.
 */
final readonly class AddOn
{
    use HasRawPayload;

    /**
     * @param  list<PriceTier>  $salesPrice
     * @param  list<Product>  $products
     * @param  list<ProductVariant>  $productVariants
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly string $name,
        public readonly ?string $slug,
        public readonly ?string $description,
        public readonly array $salesPrice,
        public readonly bool $isActive,
        public readonly ?int $productsCount,
        public readonly ?int $productVariantsCount,
        /** Only filled where you asked with include('products'). */
        public readonly array $products,
        /** Only filled where you asked with include('productVariants'). */
        public readonly array $productVariants,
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
            salesPrice: Cast::objects($data, 'sales_price', PriceTier::from(...)),
            isActive: Cast::bool($data, 'is_active'),
            productsCount: Cast::int($data, 'products_count'),
            productVariantsCount: Cast::int($data, 'product_variants_count'),
            products: Cast::objects($data, 'products', Product::from(...)),
            productVariants: Cast::objects($data, 'product_variants', ProductVariant::from(...)),
            organizationId: Cast::int($data, 'organization_id'),
            branchId: Cast::int($data, 'branch_id'),
            createdAt: Cast::date($data, 'created_at'),
            updatedAt: Cast::date($data, 'updated_at'),
            deletedAt: Cast::date($data, 'deleted_at'),
            raw: $data,
        );
    }

    /**
     * Whether it has been withdrawn. Withdrawing one never detached it, so
     * `restore()` puts it back on everything it was offered with.
     */
    public function isTrashed(): bool
    {
        return $this->deletedAt !== null;
    }

    /**
     * What it costs in one currency, where it is offered in it at all. Null
     * means it is not offered in that currency — never that it is free.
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
