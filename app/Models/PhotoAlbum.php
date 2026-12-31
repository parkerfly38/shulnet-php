<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A photo album. The rules are in App\Services\PhotoAlbums. */
class PhotoAlbum extends Model
{
    use Auditable;

    protected $fillable = ['title', 'description', 'members_only', 'is_published'];

    protected $casts = ['members_only' => 'boolean', 'is_published' => 'boolean'];

    protected static function booted(): void
    {
        // The address stays the same if the title changes, so links and embedded albums keep working.
        static::creating(function (PhotoAlbum $album) {
            $base = Str::limit(Str::slug($album->title), 200, '') ?: 'album';
            $album->slug = $base;
            for ($n = 2; static::where('slug', $album->slug)->exists(); $n++) {
                $album->slug = "{$base}-{$n}";
            }
        });
    }

    public function photos(): HasMany
    {
        return $this->hasMany(AlbumPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    public function auditLabel(): string
    {
        return 'Photo album '.$this->title;
    }
}
