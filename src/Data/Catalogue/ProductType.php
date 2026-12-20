<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Catalogue;

use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * What kind of thing a product is, and so what IMS may do with it.
 *
 * `isStockable` is the one that matters most: turn it off and sales stop moving
 * stock for products of this type. Doing so does not remove stock they already
 * hold.
 */
final readonly class ProductType
{
    use HasRawPayload;

    /**
     * @param  list<Media>  $media
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly string $name,
        public readonly ?string $slug,
        public readonly ?string $description,
        public readonly bool $isStockable,
        public readonly bool $isPerishable,
        public readonly bool $isManufacturable,
        public readonly bool $isActive,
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
            isStockable: Cast::bool($data, 'is_stockable'),
            isPerishable: Cast::bool($data, 'is_perishable'),
            isManufacturable: Cast::bool($data, 'is_manufacturable'),
            isActive: Cast::bool($data, 'is_active'),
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
