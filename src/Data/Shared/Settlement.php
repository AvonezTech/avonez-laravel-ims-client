<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Shared;

use AvonezImsClient\AvonezImsClient\Enums\PaymentState;
use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;

/**
 * What a document has been paid, and what it still owes.
 *
 * Two rules decide this, and neither is the caller's to set: money counts as
 * taken only when its payment reads `completed`, and credit never counts as
 * money the business has, however it is marked. So a sale paid wholly on credit
 * settles at nothing and falls due in full.
 *
 * What a sale or a purchase still owes stands against it as one pending
 * `credit` payment, which IMS holds there itself and keeps equal to the
 * remainder. So `creditAmount` is read here rather than counted off the
 * payments, and a document's `payments` list holds a row nobody sent.
 */
final readonly class Settlement
{
    use HasRawPayload;

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly ?PaymentState $state,
        public readonly ?string $payableAmount,
        public readonly ?string $settledAmount,
        public readonly ?string $creditAmount,
        public readonly ?string $overdueAmount,
        public readonly ?string $amountDue,
        public readonly ?string $overpaidAmount,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            state: Cast::enum($data, 'state', PaymentState::class),
            payableAmount: Cast::string($data, 'payable_amount'),
            settledAmount: Cast::string($data, 'settled_amount'),
            creditAmount: Cast::string($data, 'credit_amount'),
            overdueAmount: Cast::string($data, 'overdue_amount'),
            amountDue: Cast::string($data, 'amount_due'),
            overpaidAmount: Cast::string($data, 'overpaid_amount'),
            raw: $data,
        );
    }
}
