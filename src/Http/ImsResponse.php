<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Http;

use AvonezImsClient\AvonezImsClient\Support\Cast;
use Illuminate\Http\Client\Response;

/**
 * One answer from IMS, decoded.
 *
 * Helpers turn this into data objects, so an application rarely holds one.
 * It is here for the escape hatch — `AvonezImsClient::connection()` — and for
 * reading what a lenient call failed on.
 */
final class ImsResponse
{
    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, list<string>>  $headers
     * @param  string|null  $contents  The answer as it arrived, undecoded — which
     *                                 is all there is of one that is not JSON,
     *                                 such as the bytes of a file.
     */
    public function __construct(
        private readonly int $status,
        private readonly array $body,
        private readonly array $headers = [],
        private readonly ?string $method = null,
        private readonly ?string $url = null,
        private readonly ?string $contents = null,
    ) {}

    public static function fromHttpResponse(Response $response, string $method, string $url): self
    {
        $decoded = $response->json();

        return new self(
            status: $response->status(),
            body: is_array($decoded) ? $decoded : [],
            headers: $response->headers(),
            method: $method,
            url: $url,
            contents: $response->body(),
        );
    }

    public function status(): int
    {
        return $this->status;
    }

    public function successful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function failed(): bool
    {
        return ! $this->successful();
    }

    /**
     * The whole decoded answer, envelope and all.
     *
     * @return array<string, mixed>
     */
    public function body(): array
    {
        return $this->body;
    }

    /**
     * The answer as it arrived, undecoded.
     *
     * Everything IMS answers is JSON but one thing: the bytes behind a file,
     * which `GET /media/{id}/download` answers. Those are here and nowhere
     * else, because there is nothing to decode them into.
     */
    public function contents(): ?string
    {
        return $this->contents;
    }

    /**
     * What IMS put in `data`. Where there is no envelope — a delete, which
     * answers a message — the whole body is returned instead.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        if (! array_key_exists('data', $this->body)) {
            return $this->body;
        }

        $data = $this->body['data'];

        /** @var array<string, mixed> */
        return is_array($data) ? $data : [];
    }

    /**
     * A sale or purchase can go through and still have something to say — it
     * sold stock that was not there, or made it from a recipe. That is a
     * warning, not a failure, and the trade stands.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        return Cast::strings($this->body, 'warnings');
    }

    public function hasWarnings(): bool
    {
        return $this->warnings() !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        /** @var array<string, mixed> */
        return Cast::array($this->body, 'meta');
    }

    /**
     * The message IMS stated the failure in, where it stated one.
     */
    public function message(): ?string
    {
        return Cast::string($this->body, 'message');
    }

    /**
     * Field errors, as Laravel states them on a 422.
     *
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        $out = [];

        foreach (Cast::array($this->body, 'errors') as $field => $messages) {
            $out[(string) $field] = array_values(array_map(
                static fn (mixed $message): string => is_scalar($message) ? (string) $message : '',
                is_array($messages) ? $messages : [$messages],
            ));
        }

        return $out;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $values) {
            if (strcasecmp($key, $name) === 0) {
                return $values[0] ?? null;
            }
        }

        return null;
    }

    /**
     * The key's allowance per window, from `X-RateLimit-Limit`.
     */
    public function rateLimit(): ?int
    {
        $value = $this->header('X-RateLimit-Limit');

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * What is left of the allowance, from `X-RateLimit-Remaining`.
     */
    public function rateLimitRemaining(): ?int
    {
        $value = $this->header('X-RateLimit-Remaining');

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * How long IMS asked you to wait, in seconds.
     */
    public function retryAfter(): ?int
    {
        $value = $this->header('Retry-After');

        return is_numeric($value) ? (int) $value : null;
    }

    public function method(): ?string
    {
        return $this->method;
    }

    public function url(): ?string
    {
        return $this->url;
    }
}
