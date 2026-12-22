<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Media;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * One file in the business's media library.
 *
 * A file is uploaded once and pointed at from everywhere it is shown — a
 * product, the variants sold from it, the bundle it goes into. That is why
 * replacing the file replaces it everywhere, and why there is no way to
 * replace it "just here".
 *
 * `url` is `GET /media/{id}/download` on this same API, and not a public link:
 * the file sits on a private disk, so the address answers the bytes only to a
 * caller holding the business's key. A browser sent to it unauthenticated
 * reads nothing. Use `Ims::media()->download($file->id)` to fetch the bytes
 * and serve them yourself.
 *
 * `sortOrder` is only filled where the file was read through the record it is
 * attached to, and decides which of several is shown where only one can be.
 */
final readonly class Media
{
    use HasRawPayload;

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        /** A display name, which is the file name without its extension unless one was given. */
        public readonly ?string $name,
        /** The name the file arrived under. */
        public readonly ?string $fileName,
        public readonly ?string $mimeType,
        /** In bytes, as IMS read them off the file itself. */
        public readonly ?int $size,
        public readonly ?int $width,
        public readonly ?int $height,
        public readonly ?string $disk,
        public readonly ?string $url,
        public readonly bool $isImage,
        public readonly ?string $readableSize,
        /** Where it sits among a record's files, lowest first. Only read through a record. */
        public readonly ?int $sortOrder,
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
            name: Cast::string($data, 'name'),
            fileName: Cast::string($data, 'file_name'),
            mimeType: Cast::string($data, 'mime_type'),
            size: Cast::int($data, 'size'),
            width: Cast::int($data, 'width'),
            height: Cast::int($data, 'height'),
            disk: Cast::string($data, 'disk'),
            url: Cast::string($data, 'url'),
            isImage: Cast::bool($data, 'is_image'),
            readableSize: Cast::string($data, 'readable_size'),
            sortOrder: self::sortOrder($data),
            organizationId: Cast::int($data, 'organization_id'),
            branchId: Cast::int($data, 'branch_id'),
            createdAt: Cast::date($data, 'created_at'),
            updatedAt: Cast::date($data, 'updated_at'),
            raw: $data,
        );
    }

    /**
     * What a record was asked to show this file as, which IMS sends on the
     * pivot rather than on the file: the same file is first on one product and
     * third on another.
     *
     * @param  array<string, mixed>  $data
     */
    private static function sortOrder(array $data): ?int
    {
        $pivot = Cast::array($data, 'pivot');

        /** @var array<string, mixed> $pivot */
        return Cast::int($pivot, 'sort_order');
    }

    /**
     * How a record points at this file: the shape `media` takes on a product,
     * a variant, a brand, a category, a product type, a sub-item, a bundle or
     * a payment.
     *
     * ```php
     * Ims::products()->update(11, ['media' => [
     *     Media::attachment($photo->id, sortOrder: 0),
     * ]]);
     * ```
     *
     * @return array{id: int, sort_order: int}
     */
    public static function attachment(int $id, int $sortOrder = 0): array
    {
        return ['id' => $id, 'sort_order' => $sortOrder];
    }
}
