<?php

namespace App\Services\PhotoAlbums;

use App\Enums\Permission;
use App\Models\PhotoAlbum;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who can see an album. Anyone can register an account, so a login alone isn't enough for a members-only album:
 * the account must belong to a member. Staff who manage website content see every album, including unpublished ones.
 */
class AlbumAccess
{
    public static function isMember(?User $user): bool
    {
        return $user !== null && ($user->member !== null || self::isEditor($user));
    }

    public static function canSee(?User $user, PhotoAlbum $album): bool
    {
        if (! $album->is_published) {
            return self::isEditor($user);
        }

        return ! $album->members_only || self::isMember($user);
    }

    /** Published albums this visitor can open. */
    public static function listedFor(?User $user): Builder
    {
        return PhotoAlbum::where('is_published', true)
            ->when(! self::isMember($user), fn (Builder $query) => $query->where('members_only', false));
    }

    private static function isEditor(?User $user): bool
    {
        return $user !== null && $user->hasPermission(Permission::Content);
    }
}
