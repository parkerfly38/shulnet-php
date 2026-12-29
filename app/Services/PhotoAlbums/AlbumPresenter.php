<?php

namespace App\Services\PhotoAlbums;

use App\Models\AlbumPhoto;
use App\Models\PhotoAlbum;
use App\Services\AssetLibrary\AssetStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Albums and photos as the pages show them. */
class AlbumPresenter
{
    public function __construct(private readonly AssetStorage $storage) {}

    /** @return Collection<int, array> newest first, with a cover and photo count */
    public function list(Builder $albums): Collection
    {
        return $albums->withCount('photos')->with(['photos' => fn ($photos) => $photos->with('asset')->limit(1)])
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (PhotoAlbum $album) => $this->album($album) + [
                'photos_count' => (int) $album->photos_count,
                'cover' => $album->photos->first() ? $this->url($album->photos->first(), 'thumb') : null,
            ]);
    }

    public function album(PhotoAlbum $album): array
    {
        return $album->only(['id', 'title', 'slug', 'description', 'members_only', 'is_published']);
    }

    /** @return Collection<int, array> */
    public function photos(PhotoAlbum $album, ?int $limit = null): Collection
    {
        return $album->photos()->with('asset')->when($limit, fn ($photos) => $photos->limit($limit))->get()
            ->map(fn (AlbumPhoto $photo) => [
                'id' => $photo->id,
                'name' => $photo->asset->name,
                'caption' => $photo->caption,
                'alt' => $photo->caption ?? $photo->asset->alt_text ?? '',
                'width' => $photo->asset->width,
                'height' => $photo->asset->height,
                'thumb' => $this->url($photo, 'thumb'),
                'full' => $this->url($photo, 'full'),
            ]);
    }

    /** Public files load straight from storage or its CDN. Private ones go through the application, which checks access. */
    private function url(AlbumPhoto $photo, string $size): string
    {
        $asset = $photo->asset;

        return $asset->is_private
            ? route('photo-albums.file', [$photo->id, $size])
            : $this->storage->url($asset->disk, $size === 'thumb' ? $asset->thumb_path : $asset->path);
    }
}
