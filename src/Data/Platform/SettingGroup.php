<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Data\Platform;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use AvonezImsClient\AvonezImsClient\Support\Concerns\HasRawPayload;

/**
 * The settings of one part of IMS, grouped as its own screens group them.
 *
 * `scope` is where this group's values in force came from: `organization` has
 * been set for the business, and no scope at all is the default written into
 * IMS. `managedIn` is the panel it is changed from — `admin` for a branch's
 * settings, `organization` for the business's, `dev` for the platform's — so a
 * client can say where to go rather than leave somebody hunting for the page.
 */
final readonly class SettingGroup
{
    use HasRawPayload;

    /**
     * @param  list<Setting>  $settings
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $group,
        public readonly ?string $label,
        /** What this group of settings is about. */
        public readonly ?string $description,
        public readonly ?string $scope,
        /** `admin`, `organization` or `dev`. */
        public readonly ?string $managedIn,
        public readonly array $settings,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        return new self(
            group: Cast::requiredString($data, 'group'),
            label: Cast::string($data, 'label'),
            description: Cast::string($data, 'description'),
            scope: Cast::string($data, 'scope'),
            managedIn: Cast::string($data, 'managed_in'),
            settings: Cast::objects($data, 'settings', Setting::from(...)),
            raw: $data,
        );
    }

    /**
     * One setting of this group, by key.
     */
    public function get(string $key): ?Setting
    {
        foreach ($this->settings as $setting) {
            if ($setting->key === $key) {
                return $setting;
            }
        }

        return null;
    }
}
