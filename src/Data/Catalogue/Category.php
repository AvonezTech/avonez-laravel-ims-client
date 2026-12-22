<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Catalogue;

use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * A category, nestable one inside another.
 *
 * A category is one of the levels a charge, tax or discount can be attached
 * to: attach one there and every product filed under this category carries it.
 *
 * `parent` and `children` are only filled where you asked for them with
 * `include('parentCategory')` or `include('subCategories')`.
 */
final readonly class Category
{
    use HasRawPayload;

    /**
     * @param  list<Category>  $children
     * @param  list<Media>  $media
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly string $name,
        public readonly ?string $slug,
        /** What belongs in here, where the name does not say it. */
        public readonly ?string $description,
        public readonly ?int $parentCategoryId,
        public readonly bool $isActive,
        public readonly ?Category $parent,
        public readonly array $children,
        public readonly ?int $productsCount,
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
            parentCategoryId: Cast::int($data, 'parent_category_id'),
            isActive: Cast::bool($data, 'is_active'),
            parent: Cast::object($data, 'parent', Category::from(...)),
            children: Cast::objects($data, 'children', Category::from(...)),
            productsCount: Cast::int($data, 'products_count'),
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
