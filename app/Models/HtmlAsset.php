<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class HtmlAsset extends Model
{
    protected $fillable = [
        'name',
        'filename',
        'path',
        'url',
        'storage_provider',
        'disk',
        'is_private',
        'thumb_path',
        'mime_type',
        'file_size',
        'width',
        'height',
        'alt_text',
    ];

    protected $casts = ['is_private' => 'boolean'];

    /** Set when the file is a photo in an album. */
    public function albumPhoto(): HasOne
    {
        return $this->hasOne(AlbumPhoto::class);
    }

    /**
     * Get the full URL for the asset
     */
    public function getFullUrlAttribute(): string
    {
        return $this->url;
    }

    /**
     * Check if asset is an image
     */
    public function isImage(): bool
    {
        return str_starts_with($this->mime_type ?? '', 'image/');
    }
}
