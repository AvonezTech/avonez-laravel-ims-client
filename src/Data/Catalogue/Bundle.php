<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Catalogue;

use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Data\Shared\PriceTier;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * Several things sold together at one price.
 *
 * A bundle priced in a currency can be sold in that currency and no other:
 * selling one with no price in the sale's currency is refused, because there is
 * nothing to share out between its components. Selling a bundle records one
 * line per component.
 */
final readonly class Bundle
{
    use HasRawPayload;

    /**
     * @param  list<PriceTier>  $salesPrice
     * @param  list<BundleItem>  $items
     * @param  list<Media>  $media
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
        public readonly array $items,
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
            salesPrice: Cast::objects($data, 'sales_price', PriceTier::from(...)),
            isActive: Cast::bool($data, 'is_active'),
            items: Cast::objects($data, 'items', BundleItem::from(...)),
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
