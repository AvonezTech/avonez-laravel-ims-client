<?php

declare(strict_types=1);

namespace AvonezImsClient\AvonezImsClient\ApiHelpers\Media;

use AvonezImsClient\AvonezImsClient\ApiHelpers\ApiHelper;
use AvonezImsClient\AvonezImsClient\Data\Media\Media;
use AvonezImsClient\AvonezImsClient\Exceptions\ImsException;
use AvonezImsClient\AvonezImsClient\Support\DeleteResult;
use AvonezImsClient\AvonezImsClient\Support\Paginated;
use AvonezImsClient\AvonezImsClient\Support\Query;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use SplFileInfo;

/**
 * The business's media library: the pictures and documents its records show.
 *
 * A file is uploaded once and pointed at from everywhere it belongs — the
 * product, the variants sold from it, the bundle it goes into — by id, with
 * `media` on that record:
 *
 * ```php
 * $photo = Ims::media()->upload('/tmp/bottle.jpg');
 *
 * Ims::products()->update(11, ['media' => [
 *     Media::attachment($photo->id),
 * ]]);
 * ```
 *
 * Three things follow from the library being shared, and a client that does
 * not know them will surprise somebody:
 *
 * 1. **Replacing the file replaces it everywhere.** `replace()` keeps the
 *    record, its id and its name, and puts a new file behind them — which is
 *    the point of a library, and why there is no way to replace one "just
 *    here". To change the picture on one product alone, upload another file
 *    and attach that instead.
 * 2. **Sending `media` replaces the list.** A record keeps exactly the files
 *    you name; an empty list takes them all off, and leaving the key out
 *    keeps what is there.
 * 3. **Deleting is final.** There is no soft delete: the file comes off the
 *    disk and every record showing it stops showing it, because a row whose
 *    file has gone points at nothing.
 *
 * A record's `url` is `GET /media/{id}/download` on this same API rather than
 * a public link, so it answers only to a caller holding the key. `download()`
 * fetches those bytes; an application showing a picture in a page has to serve
 * them from its own route rather than point a browser at IMS.
 *
 * IMS accepts jpeg, png, webp, gif, svg and pdf, up to 12 MB, and reads the
 * mime type, the size and a picture's dimensions off the file itself.
 *
 * Filters this endpoint understands:
 *
 * - `mime_type` — An exact type, or a prefix such as `image/`.
 * - `branch_id` — The branch a file was kept for.
 */
final class MediaApiHelper extends ApiHelper
{
    private const string PATH = 'media';

    /**
     * One page of files.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Media>
     */
    public function list(array|Query $query = []): Paginated
    {
        return $this->page(self::PATH, $query, Media::from(...));
    }

    /**
     * Every file in one answer. A library grows, so prefer `lazy()`.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Collection<int, Media>
     */
    public function all(array|Query $query = []): Collection
    {
        return $this->collectAll(self::PATH, $query, Media::from(...));
    }

    /**
     * Every file, a page at a time, fetched only as you walk it.
     *
     * @param  array<string, mixed>|Query  $query
     * @return LazyCollection<int, Media>
     */
    public function lazy(array|Query $query = []): LazyCollection
    {
        return $this->walk(self::PATH, $query, Media::from(...));
    }

    /**
     * Walk every file, a page at a time, handing each to the callback.
     *
     * @param  callable(Media): mixed  $callback
     * @param  array<string, mixed>|Query  $query
     */
    public function each(callable $callback, array|Query $query = []): void
    {
        $this->lazy($query)->each($callback);
    }

    /**
     * Partial match on the display name or the name the file arrived under.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Media>
     */
    public function search(string $term, array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->search($term));
    }

    /**
     * Only the pictures, which is what a gallery wants.
     *
     * @param  array<string, mixed>|Query  $query
     * @return Paginated<Media>
     */
    public function images(array|Query $query = []): Paginated
    {
        return $this->list(Query::make($query)->filter('mime_type', 'image/'));
    }

    /**
     * One file by its IMS id. A file has no `external_id`, so this is the only
     * way to address one.
     *
     * @param  array<string, mixed>|Query  $query
     */
    public function find(int|string $id, array|Query $query = []): ?Media
    {
        return $this->one(self::PATH.'/'.$this->key($id), $query, Media::from(...));
    }

    /**
     * The bytes behind a file.
     *
     * The answer is the file itself, served under its own content type, and
     * not a record about it. Nothing about a file is public, so this carries
     * the key like every other call — which is why an application showing one
     * in a page serves it from a route of its own:
     *
     * ```php
     * Route::get('/photo/{id}', function (int $id) {
     *     $file = Ims::media()->find($id);
     *
     *     return response(Ims::media()->download($id), 200, [
     *         'Content-Type' => $file->mimeType,
     *     ]);
     * });
     * ```
     *
     * Answers null where throwing is off and IMS refused — a file this
     * business does not have, or one whose bytes have gone from the disk.
     */
    public function download(int|string $id): ?string
    {
        return $this->bytes(self::PATH.'/'.$this->key($id).'/download');
    }

    /**
     * Put a file in the library.
     *
     * Takes an `UploadedFile` straight off a request, a path on disk, or any
     * `SplFileInfo`. Without a `$name` IMS uses the file name without its
     * extension.
     *
     * ```php
     * Ims::media()->upload($request->file('photo'), name: 'Bottle, 750ml');
     * ```
     */
    public function upload(UploadedFile|SplFileInfo|string $file, ?string $name = null): ?Media
    {
        [$contents, $filename] = $this->read($file);

        return $this->sendFile(
            self::PATH,
            'file',
            $contents,
            $filename,
            ['name' => $name],
            Media::from(...),
        );
    }

    /**
     * Put a file in the library from bytes you already hold — one your
     * application rendered, rather than one somebody uploaded.
     */
    public function uploadContents(string $contents, string $filename, ?string $name = null): ?Media
    {
        return $this->sendFile(
            self::PATH,
            'file',
            $contents,
            $filename,
            ['name' => $name],
            Media::from(...),
        );
    }

    /**
     * Put a new file behind an existing record.
     *
     * Everywhere the old file was shown now shows the new one, and the old one
     * comes off the disk. The record keeps its id and its name unless you send
     * another.
     */
    public function replace(int|string $id, UploadedFile|SplFileInfo|string $file, ?string $name = null): ?Media
    {
        [$contents, $filename] = $this->read($file);

        return $this->sendFile(
            self::PATH.'/'.$this->key($id),
            'file',
            $contents,
            $filename,
            ['name' => $name],
            Media::from(...),
            spoof: 'PUT',
        );
    }

    /**
     * Rename a file. The file itself is untouched, so nothing showing it
     * changes.
     */
    public function rename(int|string $id, string $name): ?Media
    {
        return $this->write('PUT', self::PATH.'/'.$this->key($id), ['name' => $name], Media::from(...));
    }

    /**
     * Take a file out of the library, for good.
     *
     * There is no soft delete and no `restore()`: the file comes off the disk
     * and every record that was showing it stops showing it.
     */
    public function delete(int|string $id): ?DeleteResult
    {
        return $this->remove(self::PATH.'/'.$this->key($id));
    }

    /**
     * The bytes to send, and the name to send them under.
     *
     * @return array{0: string, 1: string}
     */
    private function read(UploadedFile|SplFileInfo|string $file): array
    {
        $path = $file instanceof SplFileInfo ? $file->getPathname() : $file;

        $filename = $file instanceof UploadedFile
            ? $file->getClientOriginalName()
            : basename($path);

        if (! is_file($path) || ! is_readable($path)) {
            throw new ImsException("There is no readable file at [{$path}] to send to IMS.");
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new ImsException("The file at [{$path}] could not be read.");
        }

        return [$contents, $filename];
    }
}
