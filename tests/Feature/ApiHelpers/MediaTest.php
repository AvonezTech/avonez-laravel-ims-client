<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsException;
use AvonezImsClient\AvonezImsClient\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

it('lists the files in the library', function (): void {
    fakeIms('media');

    $page = ims()->media()->list();

    expect($page)->toHaveCount(1)
        ->and($page->first())->toBeInstanceOf(Media::class)
        ->and($page->first()->name)->toBe('product-photo')
        ->and($page->first()->fileName)->toBe('IMG_1234.jpg')
        ->and($page->first()->mimeType)->toBe('image/jpeg')
        ->and($page->first()->size)->toBe(245760)
        ->and($page->first()->width)->toBe(1920)
        ->and($page->first()->isImage)->toBeTrue()
        ->and($page->first()->readableSize)->toBe('240 KB')
        ->and($page->first()->branchId)->toBe(5)
        ->and($page->first()->sortOrder)->toBeNull()
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/media?per_page=100');
});

it('narrows the library to the pictures', function (): void {
    fakeIms('media');

    ims()->media()->images();

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/media?filter%5Bmime_type%5D=image%2F&per_page=100');
});

it('reads one file by its id', function (): void {
    fakeIms('media-file');

    expect(ims()->media()->find(123)?->id)->toBe(123)
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/media/123');
});

it('downloads the bytes behind a file, under the key like everything else', function (): void {
    Http::fake([
        TestCase::URL.'/*' => Http::response('%PDF-1.7 the bytes', 200, ['Content-Type' => 'application/pdf']),
    ]);

    expect(ims()->media()->download(123))->toBe('%PDF-1.7 the bytes')
        ->and(sentRequest()->method())->toBe('GET')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/media/123/download')
        ->and(sentRequest()->header('Authorization'))->toBe(['Bearer '.TestCase::TOKEN]);
});

it('answers nothing for a file whose bytes have gone, where throwing is off', function (): void {
    fakeIms(['message' => 'The file behind media 123 is no longer on the disk.'], 404);

    expect(ims()->lenient()->media()->download(123))->toBeNull();
});

it('uploads a file as multipart, under the name it arrived with', function (): void {
    fakeIms('media-file');

    $path = sys_get_temp_dir().'/avonez-ims-upload-test.txt';
    file_put_contents($path, 'the bytes');

    $file = ims()->media()->upload($path, name: 'Bottle, 750ml');

    expect($file)->toBeInstanceOf(Media::class)
        ->and(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/media')
        ->and(sentRequest()->isMultipart())->toBeTrue()
        ->and(sentRequest()->header('Content-Type')[0] ?? '')->toStartWith('multipart/form-data');

    $sent = collect(sentRequest()->data())->keyBy('name');

    expect($sent->get('file')['filename'])->toBe('avonez-ims-upload-test.txt')
        ->and($sent->get('file')['contents'])->toBe('the bytes')
        ->and($sent->get('name')['contents'])->toBe('Bottle, 750ml');

    unlink($path);
});

it('uploads a file straight off a request', function (): void {
    fakeIms('media-file');

    ims()->media()->upload(UploadedFile::fake()->createWithContent('photo.jpg', 'jpeg bytes'));

    $sent = collect(sentRequest()->data())->keyBy('name');

    expect($sent->get('file')['filename'])->toBe('photo.jpg')
        ->and($sent->get('file')['contents'])->toBe('jpeg bytes');
});

it('uploads bytes the application made itself', function (): void {
    fakeIms('media-file');

    ims()->media()->uploadContents('rendered pdf', 'label.pdf');

    $sent = collect(sentRequest()->data())->keyBy('name');

    expect($sent->get('file')['filename'])->toBe('label.pdf')
        ->and($sent->has('name'))->toBeFalse();
});

it('says so rather than sending nothing when the file is not there', function (): void {
    fakeIms('media-file');

    ims()->media()->upload('/no/such/file.jpg');
})->throws(ImsException::class, 'There is no readable file at [/no/such/file.jpg]');

it('replaces a file as a POST that names the method IMS routes it under', function (): void {
    fakeIms('media-file');

    ims()->media()->replace(123, UploadedFile::fake()->createWithContent('new.jpg', 'new bytes'));

    $sent = collect(sentRequest()->data())->keyBy('name');

    // PHP reads an uploaded file out of a POST and nothing else, so a PUT is
    // sent the way Laravel has always been asked to send one.
    expect(sentRequest()->method())->toBe('POST')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/media/123')
        ->and($sent->get('_method')['contents'])->toBe('PUT')
        ->and($sent->get('file')['filename'])->toBe('new.jpg');
});

it('renames a file without touching the file itself', function (): void {
    fakeIms('media-file');

    ims()->media()->rename(123, 'bottle-front');

    expect(sentRequest()->method())->toBe('PUT')
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/media/123')
        ->and(sentRequest()->data())->toBe(['name' => 'bottle-front']);
});

it('deletes a file for good', function (): void {
    fakeIms(['message' => 'Media 123 deleted.', 'restorable' => false]);

    $result = ims()->media()->delete(123);

    expect($result?->message)->toBe('Media 123 deleted.')
        ->and($result?->restorable)->toBeFalse()
        ->and(sentRequest()->method())->toBe('DELETE');
});

it('reads where a file sits among the files of a record', function (): void {
    expect(Media::from([
        'id' => 123,
        'name' => 'front',
        'pivot' => ['sort_order' => 2],
    ])->sortOrder)->toBe(2);
});

it('states how a record points at a file', function (): void {
    expect(Media::attachment(123))->toBe(['id' => 123, 'sort_order' => 0])
        ->and(Media::attachment(123, 3))->toBe(['id' => 123, 'sort_order' => 3]);
});
