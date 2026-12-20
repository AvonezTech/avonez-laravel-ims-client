<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Exceptions\ImsConfigurationException;
use AvonezImsClient\AvonezImsClient\Http\ImsConnection;
use AvonezImsClient\AvonezImsClient\Tests\TestCase;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;

it('sends and receives JSON through the Guzzle transport', function (): void {
    $request = null;
    Http::globalMiddleware(function (callable $next) use (&$request): callable {
        return function (RequestInterface $sentRequest, array $options) use (&$request) {
            $request = $sentRequest;

            return Create::promiseFor(new Response(201, ['Content-Type' => 'application/json'], '{"data":{"id":42}}'));
        };
    });

    $response = ims()->connection()->post('categories', ['name' => 'Beverages']);

    expect($response->status())->toBe(201)
        ->and($response->data())->toBe(['id' => 42])
        ->and($request)->not->toBeNull();

    assert($request !== null);

    expect($request->getMethod())->toBe('POST')
        ->and((string) $request->getUri())->toBe(TestCase::URL.'/api/v1/categories')
        ->and($request->getHeaderLine('Authorization'))->toBe('Bearer '.TestCase::TOKEN)
        ->and(json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR))
        ->toBe(['name' => 'Beverages']);
});

it('sends the key as a bearer token and asks for JSON', function (): void {
    fakeIms('me');

    ims()->me()->get();

    $request = sentRequest();

    expect($request->hasHeader('Authorization', 'Bearer '.TestCase::TOKEN))->toBeTrue()
        ->and($request->hasHeader('Accept', 'application/json'))->toBeTrue()
        ->and($request->method())->toBe('GET');
});

it('builds the URL from the configured host and prefix', function (): void {
    fakeIms('categories');

    ims()->categories()->list();

    expect(sentRequest()->url())->toStartWith(TestCase::URL.'/api/v1/categories');
});

it('honours a configured prefix', function (): void {
    config()->set('avonez-ims-laravel-client.prefix', 'api/v2');
    fakeIms('categories');

    app()->forgetInstance(ImsConnection::class);
    app()->forgetInstance(AvonezImsClient\AvonezImsClient\AvonezImsClient::class);

    ims()->categories()->list();

    expect(sentRequest()->url())->toStartWith(TestCase::URL.'/api/v2/categories');
});

it('sends no branch or user header by default', function (): void {
    fakeIms('me');

    ims()->me()->get();

    expect(sentRequest()->hasHeader('X-Branch'))->toBeFalse()
        ->and(sentRequest()->hasHeader('X-User'))->toBeFalse();
});

it('sends the branch and the acting user when asked to', function (): void {
    fakeIms('sales');

    ims()->forBranch(2)->asUser(3)->sales()->list();

    expect(sentRequest()->hasHeader('X-Branch', '2'))->toBeTrue()
        ->and(sentRequest()->hasHeader('X-User', '3'))->toBeTrue();
});

it('takes a branch slug as readily as an id', function (): void {
    fakeIms('sales');

    ims()->forBranch('kathmandu')->sales()->list();

    expect(sentRequest()->hasHeader('X-Branch', 'kathmandu'))->toBeTrue();
});

it('sends a default branch from the configuration', function (): void {
    config()->set('avonez-ims-laravel-client.branch', 7);
    app()->forgetInstance(ImsConnection::class);
    app()->forgetInstance(AvonezImsClient\AvonezImsClient\AvonezImsClient::class);

    fakeIms('stock');

    ims()->stock()->levels();

    expect(sentRequest()->hasHeader('X-Branch', '7'))->toBeTrue();
});

it('reads across the whole business when the default branch is dropped', function (): void {
    config()->set('avonez-ims-laravel-client.branch', 7);
    app()->forgetInstance(ImsConnection::class);
    app()->forgetInstance(AvonezImsClient\AvonezImsClient\AvonezImsClient::class);

    fakeIms('stock');

    ims()->acrossBusiness()->stock()->levels();

    expect(sentRequest()->hasHeader('X-Branch'))->toBeFalse();
});

it('never lets a branch leak from one call into the next', function (): void {
    fakeIms('sales');

    $client = ims();
    $branched = $client->forBranch(2);

    $branched->sales()->list();
    $client->sales()->list();

    expect(sentRequest(0)->hasHeader('X-Branch', '2'))->toBeTrue()
        ->and(sentRequest(1)->hasHeader('X-Branch'))->toBeFalse()
        ->and($branched)->not->toBe($client);
});

it('can be pointed at another IMS with another key', function (): void {
    Http::fake(['*' => Http::response(imsFixture('me'))]);

    ims()->withUrl('https://other.example.test')->withToken('ims_anotherkey')->me()->get();

    expect(sentRequest()->url())->toStartWith('https://other.example.test/api/v1/me')
        ->and(sentRequest()->hasHeader('Authorization', 'Bearer ims_anotherkey'))->toBeTrue();
});

it('sends a JSON body on a write', function (): void {
    fakeIms('category', 201);

    ims()->categories()->create(['name' => 'Beverages', 'external_id' => 'SHOP-CAT-9']);

    $request = sentRequest();

    expect($request->method())->toBe('POST')
        ->and($request->url())->toBe(TestCase::URL.'/api/v1/categories')
        ->and($request->data())->toBe(['name' => 'Beverages', 'external_id' => 'SHOP-CAT-9'])
        ->and($request->hasHeader('Content-Type', 'application/json'))->toBeTrue();
});

it('addresses a record by the id your own system knows it by', function (): void {
    fakeIms('category');

    ims()->categories()->findByExternalId('SHOP-CAT-9');

    expect(sentRequest()->url())->toBe(TestCase::URL.'/api/v1/categories/ext:SHOP-CAT-9');
});

it('escapes an external id that is not URL safe', function (): void {
    fakeIms('category');

    ims()->categories()->findByExternalId('SHOP CAT/9');

    expect(sentRequest()->url())->toBe(TestCase::URL.'/api/v1/categories/ext:SHOP%20CAT%2F9');
});

it('refuses to send a request with no key configured', function (): void {
    config()->set('avonez-ims-laravel-client.token', null);
    app()->forgetInstance(ImsConnection::class);
    app()->forgetInstance(AvonezImsClient\AvonezImsClient\AvonezImsClient::class);

    fakeIms('me');

    ims()->me()->get();
})->throws(ImsConfigurationException::class, 'No IMS API token is configured');

it('refuses to send a request with no URL configured', function (): void {
    config()->set('avonez-ims-laravel-client.url', null);
    app()->forgetInstance(ImsConnection::class);
    app()->forgetInstance(AvonezImsClient\AvonezImsClient\AvonezImsClient::class);

    fakeIms('me');

    ims()->me()->get();
})->throws(ImsConfigurationException::class, 'No IMS URL is configured');

it('exposes the connection for an endpoint the package has not wrapped', function (): void {
    fakeIms(['data' => ['anything' => true]]);

    $response = ims()->connection()->get('some/new/endpoint');

    expect($response->successful())->toBeTrue()
        ->and($response->data())->toBe(['anything' => true])
        ->and(sentRequest()->url())->toBe(TestCase::URL.'/api/v1/some/new/endpoint');
});

it('sends an idempotency key, so a write that is retried is not recorded twice', function (): void {
    fakeIms('sale-created');

    ims()->forBranch(2)->sales()->withIdempotencyKey('till-3-basket-8812')->create(['customer_id' => 1]);

    expect(sentRequest()->hasHeader('Idempotency-Key', 'till-3-basket-8812'))->toBeTrue()
        ->and(sentRequest()->hasHeader('X-Branch', '2'))->toBeTrue();
});

it('keeps an idempotency key off the next call', function (): void {
    fakeIms('sale-created');

    $sales = ims()->forBranch(2)->sales();

    $sales->withIdempotencyKey('till-3-basket-8812')->create(['customer_id' => 1]);
    $sales->create(['customer_id' => 1]);

    expect(sentRequest(0)->hasHeader('Idempotency-Key'))->toBeTrue()
        ->and(sentRequest(1)->hasHeader('Idempotency-Key'))->toBeFalse();
});
