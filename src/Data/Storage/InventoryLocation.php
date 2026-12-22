<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Storage;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * A shelf: the place in a storage area a batch actually sits.
 *
 * A batch with no shelf is unallocated, which is an honest state rather than an
 * error — stock arrives before anybody puts it away. Withdrawing a shelf does
 * not move the batches on it; they simply become unallocated.
 */
final readonly class InventoryLocation
{
    use HasRawPayload;

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly string $name,
        public readonly ?string $code,
        /** Notes about the shelf: what it holds, how to reach it. */
        public readonly ?string $description,
        public readonly ?int $storageAreaId,
        public readonly bool $isActive,
        public readonly ?StorageArea $storageArea,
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
            storageAreaId: Cast::int($data, 'storage_area_id'),
            isActive: Cast::bool($data, 'is_active'),
            storageArea: Cast::object($data, 'storage_area', StorageArea::from(...)),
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
