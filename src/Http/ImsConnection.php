<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\Http;

use AvonezImsClient\AvonezImsClient\Exceptions\ImsAuthenticationException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsAuthorizationException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsConfigurationException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsConnectionException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsNotFoundException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsRateLimitException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsServerException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsValidationException;
use AvonezImsClient\AvonezImsClient\Support\Query;
use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * The one place that talks to IMS.
 *
 * It holds the URL, the key and the branch and user a request is attributed
 * to; it retries what is worth retrying; and it turns a refusal into the
 * exception that names it. Everything above it — every ApiHelper — is built
 * on these five methods.
 *
 * It is immutable: `withBranch()`, `asUser()`, `withToken()` and the rest
 * answer a new connection rather than changing this one, so a per-tenant or
 * per-branch call can never leak into the next one.
 */
final class ImsConnection
{
    /**
     * @param  array<string, string>  $headers  Anything else to send on every request.
     */
    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $url,
        private readonly ?string $token,
        private readonly string $prefix = 'api/v1',
        private readonly int|string|null $branch = null,
        private readonly int|string|null $user = null,
        private readonly int $timeout = 30,
        private readonly int $connectTimeout = 10,
        private readonly bool $throw = true,
        private readonly int $retryTimes = 3,
        private readonly int $retrySleep = 500,
        private readonly bool $cacheEnabled = true,
        private readonly ?string $cacheStore = null,
        private readonly string $cachePrefix = 'avonez-ims',
        private readonly int $cacheTtl = 3600,
        private readonly array $headers = [],
    ) {}

    // -----------------------------------------------------------------
    // Shaping a connection
    // -----------------------------------------------------------------

    /**
     * Work in one branch. IMS takes its id or its slug, and requires it on
     * anything that belongs to a single branch — recording a sale, opening a
     * batch, counting stock.
     */
    public function withBranch(int|string|null $branch): self
    {
        return $this->with(['branch' => $branch]);
    }

    /**
     * Attribute what follows to one of the business's users, which is what
     * IMS writes against the movement in its logs.
     */
    public function asUser(int|string|null $user): self
    {
        return $this->with(['user' => $user]);
    }

    public function withToken(string $token): self
    {
        return $this->with(['token' => $token]);
    }

    public function withUrl(string $url): self
    {
        return $this->with(['url' => $url]);
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function withHeaders(array $headers): self
    {
        return $this->with(['headers' => [...$this->headers, ...$headers]]);
    }

    /**
     * Stop throwing on a refusal: a failed call answers the response, and the
     * caller decides what to do with it.
     */
    public function lenient(bool $lenient = true): self
    {
        return $this->with(['throw' => ! $lenient]);
    }

    public function throwing(bool $throw = true): self
    {
        return $this->with(['throw' => $throw]);
    }

    /**
     * Ignore the cache for what follows, and refill it.
     */
    public function fresh(): self
    {
        return $this->with(['cacheEnabled' => false]);
    }

    public function withoutRetrying(): self
    {
        return $this->with(['retryTimes' => 1]);
    }

    public function throwsOnFailure(): bool
    {
        return $this->throw;
    }

    public function branch(): int|string|null
    {
        return $this->branch;
    }

    public function user(): int|string|null
    {
        return $this->user;
    }

    public function url(): string
    {
        return $this->url;
    }

    // -----------------------------------------------------------------
    // Requests
    // -----------------------------------------------------------------

    /**
     * @param  array<string, mixed>|Query  $query
     */
    public function get(string $path, array|Query $query = []): ImsResponse
    {
        return $this->send('GET', $path, query: Query::resolve($query));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|Query  $query
     */
    public function post(string $path, array $payload = [], array|Query $query = []): ImsResponse
    {
        return $this->send('POST', $path, $payload, Query::resolve($query));
    }

    /**
     * Send a file, as the media library wants one: the file itself plus
     * whatever else the endpoint takes, as multipart rather than as JSON.
     *
     * IMS replaces a file with `PUT /media/{id}`, and PHP reads an uploaded
     * file out of a POST and nothing else — so a replacement is sent as a POST
     * carrying `_method`, which is how Laravel has always been asked to do
     * this. `$spoof` is that method; nothing is spoofed where it is null.
     *
     * @param  array<string, mixed>  $payload
     */
    public function postFile(
        string $path,
        string $field,
        string $contents,
        string $filename,
        array $payload = [],
        ?string $spoof = null,
    ): ImsResponse {
        if ($spoof !== null) {
            $payload['_method'] = strtoupper($spoof);
        }

        return $this->sendFile($path, $field, $contents, $filename, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function put(string $path, array $payload = []): ImsResponse
    {
        return $this->send('PUT', $path, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function patch(string $path, array $payload = []): ImsResponse
    {
        return $this->send('PATCH', $path, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function delete(string $path, array $payload = []): ImsResponse
    {
        return $this->send('DELETE', $path, $payload);
    }

    /**
     * Follow a `links.next` IMS gave us, which is already a whole URL.
     */
    public function getAbsolute(string $url): ImsResponse
    {
        return $this->send('GET', $url);
    }

    /**
     * Read something that barely changes — the enumerations, the branches,
     * the units — through the cache, where caching is on.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function getCached(string $path, array|Query $query = [], ?int $ttl = null): ImsResponse
    {
        $parameters = Query::resolve($query);

        if (! $this->cacheEnabled) {
            $response = $this->send('GET', $path, query: $parameters);

            if ($response->successful()) {
                $this->cache()?->put($this->cacheKey($path, $parameters), $response->body(), $ttl ?? $this->cacheTtl);
            }

            return $response;
        }

        $store = $this->cache();

        if (! $store instanceof CacheRepository) {
            return $this->send('GET', $path, query: $parameters);
        }

        $key = $this->cacheKey($path, $parameters);
        $cached = $store->get($key);

        if (is_array($cached)) {
            /** @var array<string, mixed> $cached */
            return new ImsResponse(200, $cached, [], 'GET', $this->absolute($path));
        }

        $response = $this->send('GET', $path, query: $parameters);

        if ($response->successful()) {
            $store->put($key, $response->body(), $ttl ?? $this->cacheTtl);
        }

        return $response;
    }

    /**
     * Forget everything this client has cached.
     */
    public function flushCache(): void
    {
        $store = $this->cache();

        if ($store instanceof CacheRepository) {
            foreach ($this->cacheablePaths() as $path) {
                $store->forget($this->cacheKey($path, []));
            }
        }
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, scalar>  $query
     */
    private function send(string $method, string $path, array $payload = [], array $query = []): ImsResponse
    {
        $url = $this->absolute($path);

        return $this->dispatch($method, $url, function () use ($method, $url, $payload, $query): Response {
            $request = $this->pendingRequest(method: $method);

            return match ($method) {
                'GET' => $request->get($url, $query),
                'POST' => $request->post($query === [] ? $url : $url.'?'.http_build_query($query), $payload),
                'PUT' => $request->put($url, $payload),
                'PATCH' => $request->patch($url, $payload),
                'DELETE' => $request->delete($url, $payload),
                default => throw new ImsException("Unsupported HTTP method [{$method}]."),
            };
        });
    }

    /**
     * One multipart POST: the file, and the rest of the body as form fields.
     *
     * @param  array<string, mixed>  $payload
     */
    private function sendFile(string $path, string $field, string $contents, string $filename, array $payload): ImsResponse
    {
        $url = $this->absolute($path);

        return $this->dispatch('POST', $url, function () use ($url, $field, $contents, $filename, $payload): Response {
            // No JSON content type here: the boundary the client works out is
            // the content type of a multipart body, and stating our own would
            // leave IMS with a body it cannot read.
            $request = $this->pendingRequest(method: 'POST', json: false)
                ->attach($field, $contents, $filename);

            return $request->post($url, $this->formFields($payload));
        });
    }

    /**
     * A multipart body carries strings, not JSON: a boolean sent as `true`
     * arrives as the word, and a null arrives as nothing at all.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function formFields(array $payload): array
    {
        $fields = [];

        foreach ($payload as $key => $value) {
            if ($value === null) {
                continue;
            }

            $fields[$key] = match (true) {
                is_bool($value) => $value ? '1' : '0',
                is_scalar($value) => (string) $value,
                default => (string) json_encode($value),
            };
        }

        return $fields;
    }

    /**
     * Send one request, and turn what comes back — or what never arrives —
     * into this client's answer.
     *
     * @param  Closure(): Response  $send
     */
    private function dispatch(string $method, string $url, Closure $send): ImsResponse
    {
        try {
            $response = $send();
        } catch (ConnectionException $exception) {
            $failure = new ImsConnectionException(
                "Could not reach IMS at {$url}: {$exception->getMessage()}",
                0,
                [],
                [],
                $method,
                $url,
            );

            if ($this->throw) {
                throw $failure;
            }

            return new ImsResponse(0, ['message' => $failure->getMessage()], [], $method, $url);
        }

        $imsResponse = ImsResponse::fromHttpResponse($response, $method, $url);

        if ($imsResponse->failed() && $this->throw) {
            throw $this->exceptionFor($imsResponse);
        }

        return $imsResponse;
    }

    private function pendingRequest(string $method = 'GET', bool $json = true): PendingRequest
    {
        if ($this->url === '') {
            throw ImsConfigurationException::missingUrl();
        }

        if ($this->token === null || $this->token === '') {
            throw ImsConfigurationException::missingToken();
        }

        $headers = [
            'Accept' => 'application/json',
            ...($json ? ['Content-Type' => 'application/json'] : []),
            ...$this->headers,
        ];

        if ($this->branch !== null && $this->branch !== '') {
            $headers['X-Branch'] = (string) $this->branch;
        }

        if ($this->user !== null && $this->user !== '') {
            $headers['X-User'] = (string) $this->user;
        }

        $request = $this->http
            ->withToken($this->token)
            ->withHeaders($headers)
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout)
            ->acceptJson();

        if ($json) {
            $request = $request->asJson();
        }

        if ($this->retryTimes > 1) {
            $request = $request->retry(
                times: $this->retryTimes,
                sleepMilliseconds: $this->backoff(),
                when: $this->shouldRetry($method),
                throw: false,
            );
        }

        return $request;
    }

    /**
     * Wait as IMS asked where it said, and back off doubling where it did not.
     *
     * @return Closure(int, Throwable): int
     */
    private function backoff(): Closure
    {
        $base = $this->retrySleep;

        return static function (int $attempt, Throwable $exception) use ($base): int {
            $retryAfter = null;

            if ($exception instanceof RequestException) {
                $header = $exception->response->header('Retry-After');
                $retryAfter = is_numeric($header) ? (int) $header : null;
            }

            if ($retryAfter !== null && $retryAfter > 0) {
                return min($retryAfter, 60) * 1000;
            }

            return $base * (2 ** max(0, $attempt - 1));
        };
    }

    /**
     * Retry what a second attempt could fix: the allowance running out, IMS
     * itself failing, the request never arriving. Never a refusal — a 422 is
     * IMS's answer, and asking again gets the same one.
     *
     * A POST is the exception, because a POST records something. IMS either
     * refused the request or it did not, and after a timeout or a 500 nobody
     * knows which: asking again can sell the same basket twice. So a POST is
     * only tried again where repeating it is safe — when it was sent with an
     * `Idempotency-Key`, which is exactly what makes a repeat answer with the
     * first attempt's answer rather than recording a second sale.
     *
     * A 429 is different: the allowance is counted before the request reaches
     * anything that writes, so nothing was recorded and a POST may be sent
     * again whatever it carries.
     *
     * @return Closure(Throwable): bool
     */
    private function shouldRetry(string $method): Closure
    {
        $repeatable = $method !== 'POST' || $this->hasIdempotencyKey();

        return static function (Throwable $exception) use ($repeatable): bool {
            if ($exception instanceof ConnectionException) {
                return $repeatable;
            }

            if (! $exception instanceof RequestException) {
                return false;
            }

            $status = $exception->response->status();

            if ($status === 429) {
                return true;
            }

            return $status >= 500 && $repeatable;
        };
    }

    /**
     * Whether this connection carries a key that makes repeating a write safe.
     */
    private function hasIdempotencyKey(): bool
    {
        foreach ($this->headers as $name => $value) {
            if (strcasecmp($name, 'Idempotency-Key') === 0 && $value !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Why a lenient call did not go through, for a helper to keep.
     */
    public function failureFor(ImsResponse $response): ImsFailure
    {
        return ImsFailure::fromResponse($response, $this->exceptionFor($response));
    }

    private function exceptionFor(ImsResponse $response): ImsException
    {
        $status = $response->status();
        $message = $response->message() ?? $this->defaultMessage($status);
        $errors = $response->errors();
        $body = $response->body();
        $method = $response->method();
        $url = $response->url();

        return match (true) {
            $status === 0 => new ImsConnectionException($message, $status, $body, $errors, $method, $url),
            $status === 401 => new ImsAuthenticationException($message, $status, $body, $errors, $method, $url),
            $status === 403 => new ImsAuthorizationException($message, $status, $body, $errors, $method, $url),
            $status === 404 => new ImsNotFoundException($message, $status, $body, $errors, $method, $url),
            $status === 422 => new ImsValidationException($message, $status, $body, $errors, $method, $url),
            $status === 429 => new ImsRateLimitException(
                $message,
                $status,
                $body,
                $errors,
                $method,
                $url,
                $response->retryAfter(),
                $response->rateLimit(),
                $response->rateLimitRemaining(),
            ),
            $status >= 500 => new ImsServerException($message, $status, $body, $errors, $method, $url),
            default => new ImsException($message, $status, $body, $errors, $method, $url),
        };
    }

    private function defaultMessage(int $status): string
    {
        return match (true) {
            $status === 401 => 'IMS did not accept the API key.',
            $status === 403 => 'The API key may not do this, or the plan does not include it.',
            $status === 404 => 'IMS has nothing of that kind to read.',
            $status === 422 => 'IMS refused the request.',
            $status === 429 => 'The API key has used its allowance. Wait, then try again.',
            $status >= 500 => 'IMS failed to answer the request.',
            $status === 0 => 'The request never reached IMS.',
            default => "IMS answered {$status}.",
        };
    }

    private function absolute(string $path): string
    {
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return rtrim($this->url, '/').'/'.trim($this->prefix, '/').'/'.ltrim($path, '/');
    }

    private function cache(): ?CacheRepository
    {
        try {
            return Cache::store($this->cacheStore);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Where one answer is kept.
     *
     * The url and the token are part of the key, so two businesses, or two
     * keys into the same business, never read each other's answers; so is the
     * branch, because most answers differ by branch. They are digested rather
     * than written out, to keep a token out of the cache store's key space.
     *
     * @param  array<string, scalar>  $query
     */
    private function cacheKey(string $path, array $query): string
    {
        ksort($query);

        return implode(':', [
            $this->cachePrefix,
            $this->digest($this->url.'|'.(string) $this->token),
            (string) ($this->branch ?? 'all'),
            trim($path, '/'),
            $query === [] ? 'base' : $this->digest((string) json_encode($query)),
        ]);
    }

    /**
     * A short, stable digest for a cache key. Nothing here is a secret being
     * protected, only a long value being shortened, so speed is what matters.
     */
    private function digest(string $value): string
    {
        return hash('xxh128', $value);
    }

    /**
     * The endpoints `getCached()` is used on, which is what `flushCache()`
     * has to clear.
     *
     * @return list<string>
     */
    private function cacheablePaths(): array
    {
        return ['me', 'branches', 'measurement-units', 'currencies', 'fiscal-years', 'settings', 'enums', 'reports'];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        /** @var array<string, string> $headers */
        $headers = $changes['headers'] ?? $this->headers;

        return new self(
            http: $this->http,
            url: is_string($changes['url'] ?? null) ? $changes['url'] : $this->url,
            token: array_key_exists('token', $changes) && is_string($changes['token']) ? $changes['token'] : $this->token,
            prefix: $this->prefix,
            branch: array_key_exists('branch', $changes) ? $this->scalarOrNull($changes['branch']) : $this->branch,
            user: array_key_exists('user', $changes) ? $this->scalarOrNull($changes['user']) : $this->user,
            timeout: $this->timeout,
            connectTimeout: $this->connectTimeout,
            throw: is_bool($changes['throw'] ?? null) ? $changes['throw'] : $this->throw,
            retryTimes: is_int($changes['retryTimes'] ?? null) ? $changes['retryTimes'] : $this->retryTimes,
            retrySleep: $this->retrySleep,
            cacheEnabled: is_bool($changes['cacheEnabled'] ?? null) ? $changes['cacheEnabled'] : $this->cacheEnabled,
            cacheStore: $this->cacheStore,
            cachePrefix: $this->cachePrefix,
            cacheTtl: $this->cacheTtl,
            headers: $headers,
        );
    }

    private function scalarOrNull(mixed $value): int|string|null
    {
        return is_int($value) || is_string($value) ? $value : null;
    }
}
