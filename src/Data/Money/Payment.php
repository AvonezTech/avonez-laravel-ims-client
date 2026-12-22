<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Money;

use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Data\People\Customer;
use AvonezImsClient\AvonezImsClient\Data\People\Supplier;
use AvonezImsClient\AvonezImsClient\Enums\PayableType;
use AvonezImsClient\AvonezImsClient\Enums\PaymentDirection;
use AvonezImsClient\AvonezImsClient\Enums\PaymentMethod;
use AvonezImsClient\AvonezImsClient\Enums\PaymentStatus;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;
use Carbon\CarbonImmutable;

/**
 * Money moved, or promised.
 *
 * Two rules decide what a payment is worth, and neither is the caller's to set.
 * Money counts as taken only when `status` is completed — a pending payment is
 * money expected, not money the business has. And `credit` is never money the
 * business has, however its status reads, because credit is a promise rather
 * than a transfer; what is outstanding on it is what falls due, what ages on an
 * account, and what a statement is about.
 *
 * IMS states both conclusions here, worked out rather than stored:
 * `isSettlement`, `isOutstandingCredit`, `isOverdue` and `daysOverdue`.
 *
 * Not every payment was sent by somebody: what a sale or a purchase still owes
 * stands against it as one pending `credit` payment that IMS holds there and
 * keeps equal to the remainder, so a document's payments can hold a row this
 * client never recorded, and that row goes when the document is square.
 */
final readonly class Payment
{
    use HasRawPayload;

    /**
     * @param  list<PaymentLog>  $logs
     * @param  list<Media>  $media
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $externalId,
        public readonly ?string $reference,
        /** The kind of document it is against, where it is against one. */
        public readonly ?PayableType $payableType,
        public readonly ?int $payableId,
        public readonly ?int $customerId,
        public readonly ?int $supplierId,
        public readonly ?PaymentDirection $direction,
        public readonly ?PaymentMethod $method,
        public readonly ?PaymentStatus $status,
        public readonly ?string $currency,
        public readonly ?string $amount,
        public readonly ?string $referenceNumber,
        public readonly ?string $description,
        public readonly ?CarbonImmutable $paidAt,
        public readonly ?CarbonImmutable $dueAt,
        public readonly bool $isSettlement,
        public readonly bool $isOutstandingCredit,
        public readonly bool $isOverdue,
        public readonly ?int $daysOverdue,
        public readonly ?int $userId,
        public readonly ?Customer $customer,
        public readonly ?Supplier $supplier,
        /** Only filled where you asked with include(paymentLogs). */
        public readonly array $logs,
        /** The receipt or voucher behind it, where one was attached. include('media'). */
        public readonly array $media,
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
            externalId: Cast::string($data, 'external_id'),
            reference: Cast::string($data, 'reference'),
            payableType: Cast::enum($data, 'payable_type', PayableType::class),
            payableId: Cast::int($data, 'payable_id'),
            customerId: Cast::int($data, 'customer_id'),
            supplierId: Cast::int($data, 'supplier_id'),
            direction: Cast::enum($data, 'direction', PaymentDirection::class),
            method: Cast::enum($data, 'method', PaymentMethod::class),
            status: Cast::enum($data, 'status', PaymentStatus::class),
            currency: Cast::string($data, 'currency'),
            amount: Cast::string($data, 'amount'),
            referenceNumber: Cast::string($data, 'reference_number'),
            description: Cast::string($data, 'description'),
            paidAt: Cast::date($data, 'paid_at'),
            dueAt: Cast::date($data, 'due_at'),
            isSettlement: Cast::bool($data, 'is_settlement'),
            isOutstandingCredit: Cast::bool($data, 'is_outstanding_credit'),
            isOverdue: Cast::bool($data, 'is_overdue'),
            daysOverdue: Cast::int($data, 'days_overdue'),
            userId: Cast::int($data, 'user_id'),
            customer: Cast::object($data, 'customer', Customer::from(...)),
            supplier: Cast::object($data, 'supplier', Supplier::from(...)),
            logs: Cast::objects($data, 'logs', PaymentLog::from(...)),
            media: Cast::objects($data, 'media', Media::from(...)),
            organizationId: Cast::int($data, 'organization_id'),
            branchId: Cast::int($data, 'branch_id'),
            createdAt: Cast::date($data, 'created_at'),
            updatedAt: Cast::date($data, 'updated_at'),
            raw: $data,
        );
    }

    /**
     * Whether it stands against no document at all: a deposit, an advance, or
     * a settlement of an account rather than of an invoice.
     */
    public function isStandalone(): bool
    {
        return $this->payableType === null;
    }
}
