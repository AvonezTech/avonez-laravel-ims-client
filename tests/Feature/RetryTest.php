<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Exceptions\ImsAuthenticationException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsConnectionException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsNotFoundException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsRateLimitException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsServerException;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsValidationException;
use AvonezImsClient\AvonezImsClient\Http\ImsConnection;
use AvonezImsClient\AvonezImsClient\Tests\TestCase;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    config()->set('avonez-ims-laravel-client.retry.times', 3);
    config()->set('avonez-ims-laravel-client.retry.sleep', 100);
    app()->forgetInstance(ImsConnection::class);
    app()->forgetInstance(AvonezImsClient\AvonezImsClient\AvonezImsClient::class);

    Sleep::fake();
});

it('tries again when the allowance has run out, then succeeds', function (): void {
    fakeImsSequence([
        Http::response(['message' => 'Too many.'], 429, ['Retry-After' => '1']),
        Http::response(imsFixture('categories')),
    ]);

    $page = ims()->categories()->list();

    expect($page->isNotEmpty())->toBeTrue()
        ->and(Http::recorded())->toHaveCount(2);
});

it('tries again when IMS itself fails, then succeeds', function (): void {
    fakeImsSequence([
        Http::response(['message' => 'Boom.'], 503),
        Http::response(imsFixture('categories')),
    ]);

    ims()->categories()->list();

    expect(Http::recorded())->toHaveCount(2);
});

it('tries again when the request never arrives, then succeeds', function (): void {
    $sequence = Http::fakeSequence(TestCase::URL.'/*');
    $sequence->pushFailedConnection('Could not resolve host.');
    $sequence->pushResponse(Http::response(imsFixture('categories')));

    $page = ims()->categories()->list();

    expect($page->isNotEmpty())->toBeTrue();
});

it('gives up after the configured number of tries', function (): void {
    fakeIms(['message' => 'Boom.'], 503);

    expect(fn () => ims()->categories()->list())
        ->toThrow(ImsServerException::class);

    expect(Http::recorded())->toHaveCount(3);
});

it('still throws the rate limit once the tries run out', function (): void {
    fakeIms(['message' => 'Too many.'], 429, ['Retry-After' => '2', 'X-RateLimit-Limit' => '600']);

    try {
        ims()->categories()->list();
        $this->fail('The exhausted rate limit did not throw.');
    } catch (ImsRateLimitException $exception) {
        expect($exception->retryAfter())->toBe(2)
            ->and(Http::recorded())->toHaveCount(3);
    }
});

it('never tries a refusal again, because the answer would be the same', function (): void {
    fakeIms('error-422', 422);

    expect(fn () => ims()->categories()->create(['name' => '']))
        ->toThrow(ImsValidationException::class);

    expect(Http::recorded())->toHaveCount(1);
});

it('never tries a 404 again', function (): void {
    fakeIms(['message' => 'Gone.'], 404);

    expect(fn () => ims()->categories()->find(99))
        ->toThrow(ImsNotFoundException::class);

    expect(Http::recorded())->toHaveCount(1);
});

it('never tries a rejected key again', function (): void {
    fakeIms(['message' => 'Bad key.'], 401);

    expect(fn () => ims()->categories()->list())
        ->toThrow(ImsAuthenticationException::class);

    expect(Http::recorded())->toHaveCount(1);
});

it('waits as long as IMS asked on a rate limit', function (): void {
    fakeImsSequence([
        Http::response(['message' => 'Too many.'], 429, ['Retry-After' => '5']),
        Http::response(imsFixture('categories')),
    ]);

    ims()->categories()->list();

    Sleep::assertSlept(fn (CarbonInterval $interval): bool => $interval->totalMilliseconds === 5000.0);
});

it('backs off doubling where IMS said nothing', function (): void {
    fakeImsSequence([
        Http::response(['message' => 'Boom.'], 500),
        Http::response(['message' => 'Boom.'], 500),
        Http::response(imsFixture('categories')),
    ]);

    ims()->categories()->list();

    Sleep::assertSlept(fn (CarbonInterval $interval): bool => $interval->totalMilliseconds === 100.0);
    Sleep::assertSlept(fn (CarbonInterval $interval): bool => $interval->totalMilliseconds === 200.0);
});

it('retries nothing when told not to', function (): void {
    config()->set('avonez-ims-laravel-client.retry.times', 1);
    app()->forgetInstance(ImsConnection::class);
    app()->forgetInstance(AvonezImsClient\AvonezImsClient\AvonezImsClient::class);

    fakeIms(['message' => 'Boom.'], 503);

    expect(fn () => ims()->categories()->list())
        ->toThrow(ImsServerException::class);

    expect(Http::recorded())->toHaveCount(1);
});

it('reports a connection that never recovers', function (): void {
    Http::fake(fn () => throw new ConnectionException('Could not resolve host.'));

    expect(fn () => ims()->categories()->list())->toThrow(ImsConnectionException::class);
});

it('never sends a write again when nobody can tell whether it was recorded', function (): void {
    fakeIms(['message' => 'Boom.'], 503);

    // A POST records something. After a 500 nobody knows whether it did, and
    // asking again can sell the same basket twice.
    expect(fn () => ims()->forBranch(2)->sales()->create(['customer_id' => 1]))
        ->toThrow(ImsServerException::class);

    expect(Http::recorded())->toHaveCount(1);
});

it('sends a write again where the caller made repeating it safe', function (): void {
    fakeImsSequence([
        Http::response(['message' => 'Boom.'], 503),
        Http::response(imsFixture('sale-created'), 201),
    ]);

    $sale = ims()->forBranch(2)->sales()
        ->withIdempotencyKey('till-3-basket-8812')
        ->create(['customer_id' => 1]);

    expect($sale)->not->toBeNull()
        ->and(Http::recorded())->toHaveCount(2);
});

it('does not send a write again when the connection never arrived either', function (): void {
    $sequence = Http::fakeSequence(TestCase::URL.'/*');
    $sequence->pushFailedConnection('Timed out.');
    $sequence->pushResponse(Http::response(imsFixture('sale-created'), 201));

    expect(fn () => ims()->forBranch(2)->sales()->create(['customer_id' => 1]))
        ->toThrow(ImsConnectionException::class);

    expect(Http::recorded())->toHaveCount(1);
});

it('sends a write again when the allowance ran out, because nothing was recorded', function (): void {
    fakeImsSequence([
        Http::response(['message' => 'Too many.'], 429, ['Retry-After' => '1']),
        Http::response(imsFixture('sale-created'), 201),
    ]);

    ims()->forBranch(2)->sales()->create(['customer_id' => 1]);

    expect(Http::recorded())->toHaveCount(2);
});

it('still tries an amendment again, because sending it twice changes nothing', function (): void {
    fakeImsSequence([
        Http::response(['message' => 'Boom.'], 503),
        Http::response(imsFixture('category')),
    ]);

    ims()->categories()->update(4, ['name' => 'Soft drinks']);

    expect(Http::recorded())->toHaveCount(2);
});
