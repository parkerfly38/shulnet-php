<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo's place in an album. Its files are an HtmlAsset that belongs to this photo alone. */
class AlbumPhoto extends Model
{
    protected $fillable = ['photo_album_id', 'html_asset_id', 'caption', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    public function album(): BelongsTo
    {
        return $this->belongsTo(PhotoAlbum::class, 'photo_album_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(HtmlAsset::class, 'html_asset_id');
    }
}
