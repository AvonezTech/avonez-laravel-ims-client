<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Buying;

use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Data\Money\Payment;
use AvonezImsClient\AvonezImsClient\Data\People\Supplier;
use AvonezImsClient\AvonezImsClient\Data\Shared\Billing;
use AvonezImsClient\AvonezImsClient\Data\Shared\Settlement;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * A delivery in: how stock gets into the business with a cost and a supplier
 * on it.
 *
 * Each line opens a batch, so a purchase of three products opens three batches.
 * Cost is in the currency of the purchase, and IMS never adds two currencies
 * together, so a report on purchases is read a currency at a time.
 *
 * Like a sale, a purchase is voided rather than deleted, and voiding empties
 * the batches it opened — which is refused where the stock it brought in has
 * already been sold.
 */
final readonly class Purchase
{
    use HasRawPayload;

    /**
     * @param  list<PurchaseItem>  $items
     * @param  list<PurchaseReturn>  $returns
     * @param  list<Payment>  $payments
     * @param  list<Media>  $media
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly ?string $reference,
        public readonly ?int $supplierId,
        public readonly ?int $userId,
        public readonly ?CarbonImmutable $purchasedAt,
        public readonly ?Billing $billing,
        public readonly ?Settlement $settlement,
        public readonly bool $isVoided,
        public readonly ?string $voidReason,
        public readonly ?int $voidedBy,
        public readonly ?CarbonImmutable $voidedAt,
        public readonly ?Supplier $supplier,
        public readonly array $items,
        public readonly array $returns,
        public readonly array $payments,
        /** The delivery note or the invoice filed against it. Only filled where you asked with include('media'). */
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
            reference: Cast::string($data, 'reference'),
            supplierId: Cast::int($data, 'supplier_id'),
            userId: Cast::int($data, 'user_id'),
            purchasedAt: Cast::date($data, 'purchased_at'),
            billing: Cast::object($data, 'billing', Billing::from(...)),
            settlement: Cast::object($data, 'settlement', Settlement::from(...)),
            isVoided: Cast::bool($data, 'is_voided'),
            voidReason: Cast::string($data, 'void_reason'),
            voidedBy: Cast::int($data, 'voided_by'),
            voidedAt: Cast::date($data, 'voided_at'),
            supplier: Cast::object($data, 'supplier', Supplier::from(...)),
            items: Cast::objects($data, 'items', PurchaseItem::from(...)),
            returns: Cast::objects($data, 'returns', PurchaseReturn::from(...)),
            payments: Cast::objects($data, 'payments', Payment::from(...)),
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
     * What the purchase came to, where billing was loaded.
     */
    public function total(): ?string
    {
        return $this->billing?->total;
    }

    /**
     * Whether anything is still owed on it.
     */
    public function isSettled(): bool
    {
        $due = $this->settlement?->amountDue;

        return is_numeric($due) && (float) $due <= 0.0;
    }
}
