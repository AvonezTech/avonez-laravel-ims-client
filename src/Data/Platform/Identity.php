<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Platform;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;

/**
 * What the API key can see: whose business it is, which branch this request is
 * working in, who it is attributed to, and what the plan allows.
 *
 * Read this first. Everything else in IMS is written in the vocabulary it
 * states - the currencies in use, the features bought, the branch in scope.
 */
final readonly class Identity
{
    use HasRawPayload;

    /**
     * @param  array<array-key, mixed>  $features
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly ?Organization $organization,
        /** The branch this request worked in, or null where none was sent. */
        public readonly ?Branch $branch,
        public readonly ?ActingUser $actingUser,
        public readonly ?ApiKey $apiKey,
        public readonly array $features,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            organization: Cast::object($data, 'organization', Organization::from(...)),
            branch: Cast::object($data, 'branch', Branch::from(...)),
            actingUser: Cast::object($data, 'acting_user', ActingUser::from(...)),
            apiKey: Cast::object($data, 'api_key', ApiKey::from(...)),
            features: Cast::array($data, 'features'),
            raw: $data,
        );
    }

    /**
     * The business own currency, which every figure defaults to.
     */
    public function defaultCurrency(): ?string
    {
        $value = $this->rawValue('currencies.default');

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * The currencies this business trades in.
     *
     * @return list<string>
     */
    public function currencies(): array
    {
        $enabled = $this->rawValue('currencies.enabled');

        if (! is_array($enabled)) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $code): string => is_scalar($code) ? (string) $code : '',
            $enabled,
        ));
    }

    /**
     * Whether the plan includes a feature. Check before you build a flow on
     * it: branch transfers and stock takes are not on every plan.
     *
     * `features` is switches and nothing else. How much of a limit is left —
     * one more product, one more storage area — and what a meter has counted
     * belong to the subscription service that sells the plan, not to this
     * API; a limit with no room left is told at the moment it matters, as a
     * 422 against the field of the create that would have gone over.
     */
    public function hasFeature(string $feature): bool
    {
        return ($this->features[$feature] ?? false) === true;
    }
}
