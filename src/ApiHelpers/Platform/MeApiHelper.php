<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Platform;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Platform\Identity;
use AvonezImsClient\AvonezImsClient\Support\Query;

/**
 * What the API key can see.
 *
 * Call this first. It tells you which business the key belongs to, which
 * branch the request is working in, who it is attributed to, which currencies
 * are in use and which features the plan includes — and everything else in
 * IMS is written in that vocabulary.
 *
 * Nothing here can be changed over the API.
 *
 * ```php
 * $me = AvonezImsClient::me()->get();
 *
 * $me->organization?->name;        // Avonez Technology
 * $me->defaultCurrency();          // USD
 * $me->hasFeature('stock-take');   // true
 * ```
 *
 * The answer is cached, because it barely changes. Use `fresh()` to go to IMS
 * regardless — after rotating a key, say.
 */
final class MeApiHelper extends ApiHelper
{
    private const string PATH = 'me';

    /**
     * The business, the branch in scope, the acting user and the plan.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function get(array|Query $query = []): ?Identity
    {
        return $this->oneCached(self::PATH, $query, Identity::from(...));
    }

    /**
     * Whether the key reaches IMS at all and is accepted.
     *
     * This answers false rather than throwing, whatever the configuration
     * says, so it is safe in a health check.
     */
    public function check(): bool
    {
        return $this->lenient()->fresh()->get() instanceof Identity;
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
        return $this->get()?->hasFeature($feature) ?? false;
    }

    /**
     * The business's own currency, which every figure defaults to.
     */
    public function defaultCurrency(): ?string
    {
        return $this->get()?->defaultCurrency();
    }
}
