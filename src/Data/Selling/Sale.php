<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Selling;

use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Data\Money\Payment;
use AvonezImsClient\AvonezImsClient\Data\People\Customer;
use AvonezImsClient\AvonezImsClient\Data\Shared\Billing;
use AvonezImsClient\AvonezImsClient\Data\Shared\Settlement;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * The whole of a counter transaction: what was sold, out of which batches,
 * what it came to, and the money taken for it.
 *
 * Four things about one are worth knowing. The money is never the caller's to
 * state — send the lines and the pricing engine decides, which is what
 * `billing` holds. The money and the stock are separate: `payments` is the cash,
 * and `settlement` is what the sale still owes. A sale is always to somebody,
 * so there is no anonymous sale. And nothing is deleted — a sale that should not
 * have happened is voided, which puts the stock back, reverses the payments and
 * leaves the document on the record marked void. A voided sale is never
 * restored and never amended; record the trade again instead.
 */
final readonly class Sale
{
    use HasRawPayload;

    /**
     * @param  list<SaleItem>  $items
     * @param  list<SaleReturn>  $returns
     * @param  list<Payment>  $payments
     * @param  list<Media>  $media
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly ?string $reference,
        public readonly ?int $customerId,
        public readonly ?int $userId,
        public readonly ?CarbonImmutable $soldAt,
        /** What it came to, and everything that made it up. */
        public readonly ?Billing $billing,
        /** What has been paid, and what is still owed. */
        public readonly ?Settlement $settlement,
        public readonly bool $isVoided,
        public readonly ?string $voidReason,
        public readonly ?int $voidedBy,
        public readonly ?CarbonImmutable $voidedAt,
        public readonly ?Customer $customer,
        public readonly array $items,
        public readonly array $returns,
        public readonly array $payments,
        /** Whatever was filed against the sale. Only filled where you asked with include('media'). */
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
            customerId: Cast::int($data, 'customer_id'),
            userId: Cast::int($data, 'user_id'),
            soldAt: Cast::date($data, 'sold_at'),
            billing: Cast::object($data, 'billing', Billing::from(...)),
            settlement: Cast::object($data, 'settlement', Settlement::from(...)),
            isVoided: Cast::bool($data, 'is_voided'),
            voidReason: Cast::string($data, 'void_reason'),
            voidedBy: Cast::int($data, 'voided_by'),
            voidedAt: Cast::date($data, 'voided_at'),
            customer: Cast::object($data, 'customer', Customer::from(...)),
            items: Cast::objects($data, 'items', SaleItem::from(...)),
            returns: Cast::objects($data, 'returns', SaleReturn::from(...)),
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
     * What the sale came to, where billing was loaded.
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
