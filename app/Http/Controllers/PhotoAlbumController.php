<?php

namespace App\Http\Controllers;

use App\Exceptions\PhotoException;
use App\Models\AlbumPhoto;
use App\Models\HtmlAsset;
use App\Models\PhotoAlbum;
use App\Services\PhotoAlbums\AlbumPresenter;
use App\Services\PhotoAlbums\Albums;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The office's side of photo albums: albums, uploads, captions and order. */
class PhotoAlbumController extends Controller
{
    /** Library images copied at once. Each is read, resized and stored again. */
    private const LIBRARY_LIMIT = 20;

    private const MAX_UPLOAD_KB = 20480;

    public function __construct(private readonly Albums $albums, private readonly AlbumPresenter $presenter) {}

    public function index(): Response
    {
        return Inertia::render('admin/photo-albums/index', ['albums' => $this->presenter->list(PhotoAlbum::query())]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/photo-albums/form', ['album' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $album = PhotoAlbum::create($request->validate($this->rules()));

        return redirect()->route('admin.photo-albums.show', $album)->with('success', __('Album created. Now add photos.'));
    }

    public function show(PhotoAlbum $album): Response
    {
        return Inertia::render('admin/photo-albums/show', [
            'album' => $this->presenter->album($album),
            'photos' => $this->presenter->photos($album),
            'links' => [
                'page' => route('photo-albums.show', $album->slug),
                'widget' => route('photo-albums.widget', $album->slug),
            ],
            'filesToMove' => $this->albums->misplaced($album)->count(),
            'maxBytes' => (int) min(self::MAX_UPLOAD_KB * 1024, UploadedFile::getMaxFilesize()),
            'libraryLimit' => self::LIBRARY_LIMIT,
            // Loaded when the library is opened.
            'library' => Inertia::optional(fn () => HtmlAsset::whereDoesntHave('albumPhoto')
                ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
                ->latest('id')->get(['id', 'name', 'url'])),
        ]);
    }

    public function edit(PhotoAlbum $album): Response
    {
        return Inertia::render('admin/photo-albums/form', ['album' => $this->presenter->album($album)]);
    }

    public function update(Request $request, PhotoAlbum $album): RedirectResponse
    {
        $album->update($request->validate($this->rules()));
        $this->albums->moveFiles($album); // the album's page says if any are left

        return redirect()->route('admin.photo-albums.show', $album)->with('success', __('Album saved.'));
    }

    public function moveFiles(PhotoAlbum $album): RedirectResponse
    {
        $left = $this->albums->moveFiles($album);

        return $left === 0
            ? back()->with('success', __('All photo files are moved.'))
            : back()->with('error', __('Photos still to move: :count. Try again to carry on.', ['count' => $left]));
    }

    public function destroy(PhotoAlbum $album): RedirectResponse
    {
        $this->albums->delete($album);

        return redirect()->route('admin.photo-albums.index')->with('success', __('Album and its photos deleted.'));
    }

    /** One photo a request: the page sends many in turn, so PHP's limits on a single upload don't cap an album. */
    public function upload(Request $request, PhotoAlbum $album): JsonResponse
    {
        $request->validate(['photo' => 'required|file|max:'.self::MAX_UPLOAD_KB]);
        $file = $request->file('photo');

        try {
            $photo = $this->albums->addPhoto($album, $file->get(), $file->getClientOriginalName());
        } catch (PhotoException $e) {
            throw ValidationException::withMessages(['photo' => $e->getMessage()]);
        }

        return response()->json(['id' => $photo->id], 201);
    }

    public function addFromLibrary(Request $request, PhotoAlbum $album): RedirectResponse
    {
        $validated = $request->validate([
            'asset_ids' => 'required|array|max:'.self::LIBRARY_LIMIT,
            'asset_ids.*' => 'integer',
        ]);
        $assets = HtmlAsset::whereDoesntHave('albumPhoto')->whereIn('id', $validated['asset_ids'])->orderBy('id')->get();
        $failed = [];

        foreach ($assets as $asset) {
            try {
                $this->albums->addFromLibrary($album, $asset);
            } catch (PhotoException $e) {
                $failed[] = $asset->name.': '.$e->getMessage();
            }
        }

        return $failed === []
            ? back()->with('success', __('Photos added: :count', ['count' => $assets->count()]))
            : back()->with('error', implode(' ', $failed));
    }

    public function updatePhoto(Request $request, PhotoAlbum $album, AlbumPhoto $photo): RedirectResponse
    {
        $photo->update($request->validate(['caption' => 'nullable|string|max:255']));

        return back();
    }

    public function destroyPhoto(PhotoAlbum $album, AlbumPhoto $photo): RedirectResponse
    {
        $this->albums->removePhoto($photo);

        return back();
    }

    public function reorder(Request $request, PhotoAlbum $album): RedirectResponse
    {
        $validated = $request->validate(['photo_ids' => 'required|array', 'photo_ids.*' => 'integer']);
        $this->albums->reorder($album, $validated['photo_ids']);

        return back();
    }

    private function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'members_only' => 'required|boolean',
            'is_published' => 'required|boolean',
        ];
    }
}
