<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Storage;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * Somewhere stock is kept: a store room, a cold room, a shop floor.
 *
 * An area belongs to a branch and holds the shelves batches sit on. How many a
 * business may have is a limit on its plan.
 */
final readonly class StorageArea
{
    use HasRawPayload;

    /**
     * @param  list<InventoryLocation>  $locations
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly string $name,
        public readonly ?string $code,
        /** Notes about the area: what it is kept at, what belongs in it. */
        public readonly ?string $description,
        public readonly bool $isActive,
        /** The shelves in it. Only filled where you asked with include(locations). */
        public readonly array $locations,
        public readonly ?int $locationsCount,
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
            code: Cast::string($data, 'code'),
            description: Cast::string($data, 'description'),
            isActive: Cast::bool($data, 'is_active'),
            locations: Cast::objects($data, 'locations', InventoryLocation::from(...)),
            locationsCount: Cast::int($data, 'locations_count'),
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
