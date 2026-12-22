<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\People;

use AvonezImsClient\AvonezImsClient\Data\Shared\PartyAccount;
use AvonezImsClient\AvonezImsClient\Data\Shared\SecondaryContact;
use AvonezImsClient\AvonezImsClient\Enums\TaxType;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * Somebody the business sells to.
 *
 * A sale is always to somebody — the column is not nullable — so a business
 * selling over a counter keeps one walk-in customer and sells to that. An
 * integration with no named buyer should do the same rather than create a
 * customer per transaction.
 */
final readonly class Customer
{
    use HasRawPayload;

    /**
     * @param  list<SecondaryContact>  $secondaryContacts
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly string $name,
        public readonly ?string $slug,
        /** Notes the counter should know: credit terms, delivery notes. */
        public readonly ?string $description,
        public readonly ?TaxType $taxType,
        public readonly ?string $taxNumber,
        public readonly ?string $primaryContactPerson,
        public readonly ?string $primaryContactNumber,
        public readonly ?string $primaryContactEmail,
        public readonly array $secondaryContacts,
        public readonly bool $isActive,
        /** What they owe, per currency. Only filled where you asked with withAccount(). */
        public readonly ?PartyAccount $account,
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
            taxType: Cast::enum($data, 'tax_type', TaxType::class),
            taxNumber: Cast::string($data, 'tax_number'),
            primaryContactPerson: Cast::string($data, 'primary_contact_person'),
            primaryContactNumber: Cast::string($data, 'primary_contact_number'),
            primaryContactEmail: Cast::string($data, 'primary_contact_email'),
            secondaryContacts: Cast::objects($data, 'secondary_contacts', SecondaryContact::from(...)),
            isActive: Cast::bool($data, 'is_active'),
            account: Cast::object($data, 'account', PartyAccount::from(...)),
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
