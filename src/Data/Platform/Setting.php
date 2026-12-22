<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Platform;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;

/**
 * One setting as it is in force, and where its value came from.
 *
 * A scope of `organization` has been set by the business; no scope at all is
 * the default written into IMS.
 */
final readonly class Setting
{
    use HasRawPayload;

    /**
     * @param  array<array-key, mixed>  $options
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $key,
        public readonly ?string $label,
        /** What the setting decides, as IMS's own screens explain it. */
        public readonly ?string $description,
        public readonly ?string $type,
        public readonly ?string $scope,
        public readonly array $options,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            key: Cast::requiredString($data, 'key'),
            label: Cast::string($data, 'label'),
            description: Cast::string($data, 'description'),
            type: Cast::string($data, 'type'),
            scope: Cast::string($data, 'scope'),
            options: Cast::array($data, 'options'),
            raw: $data,
        );
    }

    /**
     * The value in force. Its type is whatever `type` says it is.
     */
    public function value(): mixed
    {
        return $this->rawValue('value');
    }

    public function asString(): ?string
    {
        $value = $this->value();

        return is_scalar($value) ? (string) $value : null;
    }

    public function asBool(): bool
    {
        return filter_var($this->value(), FILTER_VALIDATE_BOOLEAN);
    }
}
