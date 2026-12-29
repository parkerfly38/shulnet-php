<?php

namespace App\Http\Controllers;

use App\Models\AlbumPhoto;
use App\Models\PhotoAlbum;
use App\Services\PhotoAlbums\AlbumAccess;
use App\Services\PhotoAlbums\AlbumPresenter;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Albums as visitors and members see them (/photo-albums), the embeddable album, and private photo files. */
class PublicPhotoAlbumController extends Controller
{
    public function __construct(private readonly AlbumPresenter $presenter) {}

    public function index(Request $request): Response
    {
        return Inertia::render('photo-albums/index', [
            'albums' => $this->presenter->list(AlbumAccess::listedFor($request->user())),
            'offerLogin' => ! $request->user() && PhotoAlbum::where('is_published', true)->where('members_only', true)->exists(),
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $album = PhotoAlbum::where('slug', $slug)->firstOrFail();

        if (! AlbumAccess::canSee($request->user(), $album)) {
            abort_unless($album->is_published, 404);
            // The login page brings a member back here.
            throw_unless($request->user(), new AuthenticationException);
            abort(403, __('This album is for members.'));
        }

        return Inertia::render('photo-albums/show', [
            'album' => $this->presenter->album($album),
            'photos' => $this->presenter->photos($album),
        ]);
    }

    /** An album for an iframe on a web page. Anyone who can't see a members-only album gets a link to log in instead. */
    public function widget(Request $request, string $slug): HttpResponse
    {
        $album = PhotoAlbum::where('slug', $slug)->where('is_published', true)->firstOrFail();
        $allowed = AlbumAccess::canSee($request->user(), $album);
        $limit = max(1, min(100, (int) $request->input('limit', 12)));

        return response()->view('photo-albums.widget', [
            'album' => $album,
            'allowed' => $allowed,
            'photos' => $allowed ? $this->presenter->photos($album, $limit) : collect(),
        ]);
    }

    /** A private photo file. Its address is no secret, so every request is checked. */
    public function file(Request $request, AlbumPhoto $photo, string $size): StreamedResponse
    {
        abort_unless(AlbumAccess::canSee($request->user(), $photo->album), 403);

        $asset = $photo->asset;
        $path = $size === 'thumb' ? $asset->thumb_path : $asset->path;
        abort_unless($path && Storage::disk($asset->disk)->exists($path), 404);

        return Storage::disk($asset->disk)->response($path, null, [
            'Content-Type' => $asset->mime_type,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
