<?php

namespace App\Services\PhotoAlbums;

use App\Models\AlbumPhoto;
use App\Models\HtmlAsset;
use App\Models\PhotoAlbum;
use App\Services\AssetLibrary\AssetStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Adds and removes photos, and keeps a members-only album's files private. */
class Albums
{
    public function __construct(private readonly AssetStorage $storage, private readonly PhotoMaker $maker) {}

    /** Throws PhotoException when the file isn't a usable photo or can't be stored. */
    public function addPhoto(PhotoAlbum $album, string $contents, string $name, ?string $altText = null): AlbumPhoto
    {
        $made = $this->maker->make($contents);
        $file = Str::random(40).'.'.$made['extension'];
        $stored = $this->storage->put($made['photo'], $file, $album->members_only);

        try {
            $stored['thumb_path'] = $this->storage->putBeside($stored, $made['thumb'], Str::random(40).'.'.$made['extension']);

            $photo = DB::transaction(function () use ($album, $made, $stored, $file, $name, $altText) {
                $asset = HtmlAsset::create([
                    ...$stored,
                    'name' => Str::limit($name, 250, ''),
                    'filename' => $file,
                    'mime_type' => $made['mime_type'],
                    'file_size' => strlen($made['photo']),
                    'width' => $made['width'],
                    'height' => $made['height'],
                    'alt_text' => $altText,
                ]);

                return $album->photos()->create([
                    'html_asset_id' => $asset->id,
                    'sort_order' => (int) AlbumPhoto::where('photo_album_id', $album->id)->max('sort_order') + 1,
                ]);
            });
        } catch (Throwable $e) {
            $this->storage->remove($stored['disk'], array_filter([$stored['path'], $stored['thumb_path'] ?? null]));
            throw $e;
        }

        // Someone may have changed who can see the album while this photo was being stored.
        $membersOnly = $album->refresh()->members_only;
        if ($photo->asset->is_private !== $membersOnly) {
            $this->storage->setPrivate($photo->asset, $membersOnly);
        }

        return $photo;
    }

    /** Copies a library image into the album. The library keeps its own, at the same address as before. */
    public function addFromLibrary(PhotoAlbum $album, HtmlAsset $asset): AlbumPhoto
    {
        return $this->addPhoto($album, $this->storage->read($asset->disk, $asset->path), $asset->name, $asset->alt_text);
    }

    public function removePhoto(AlbumPhoto $photo): void
    {
        $asset = $photo->asset;
        $asset->delete(); // and with it the photo
        $this->storage->delete($asset);
    }

    public function delete(PhotoAlbum $album): void
    {
        $assets = $album->photos()->with('asset')->get()->pluck('asset');

        DB::transaction(function () use ($album, $assets) {
            $assets->each->delete();
            $album->delete();
        });
        $assets->each(fn (HtmlAsset $asset) => $this->storage->delete($asset));
    }

    /** Photos whose files are still where they were before the album changed between public and members-only. */
    public function misplaced(PhotoAlbum $album): Builder
    {
        return HtmlAsset::where('is_private', ! $album->members_only)
            ->whereHas('albumPhoto', fn (Builder $photo) => $photo->where('photo_album_id', $album->id));
    }

    /**
     * Move files to suit who can see the album, for up to $seconds so a big album doesn't time out.
     * Returns how many are left; calling again carries on.
     */
    public function moveFiles(PhotoAlbum $album, int $seconds = 20): int
    {
        $stopAt = microtime(true) + $seconds;

        foreach ($this->misplaced($album)->orderBy('id')->get() as $asset) {
            if (microtime(true) >= $stopAt) {
                break;
            }
            try {
                $this->storage->setPrivate($asset, $album->members_only);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->misplaced($album)->count();
    }

    /** @param  list<int>  $ids  photo IDs in their new order; photos not listed go last */
    public function reorder(PhotoAlbum $album, array $ids): void
    {
        $place = array_flip(array_values($ids));

        DB::transaction(fn () => $album->photos()->get()
            ->sortBy(fn (AlbumPhoto $photo) => $place[$photo->id] ?? PHP_INT_MAX)
            ->values()
            ->each(fn (AlbumPhoto $photo, int $index) => $photo->update(['sort_order' => $index + 1])));
    }
}
