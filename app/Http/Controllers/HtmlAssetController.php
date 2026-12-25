<?php

namespace App\Http\Controllers;

use App\Exceptions\PhotoException;
use App\Models\HtmlAsset;
use App\Services\AssetLibrary\AssetStorage;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HtmlAssetController extends Controller
{
    public function __construct(private readonly AssetStorage $storage) {}

    public function index()
    {
        // Photos in albums are managed on the album's page.
        $assets = HtmlAsset::whereDoesntHave('albumPhoto')->orderBy('created_at', 'desc')->get();

        return Inertia::render('html-publisher/assets/index', [
            'assets' => $assets,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'file' => 'required|file|max:10240', // 10MB max
            'alt_text' => 'nullable|string',
        ]);

        $file = $request->file('file');
        $filename = time() . '_' . $file->getClientOriginalName();

        try {
            $stored = $this->storage->put($file->get(), $file->hashName());
        } catch (PhotoException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        // Get image dimensions if it's an image
        $width = null;
        $height = null;
        if (str_starts_with($file->getMimeType(), 'image/')) {
            try {
                $imageSize = getimagesize($file->getRealPath());
                if ($imageSize) {
                    $width = $imageSize[0];
                    $height = $imageSize[1];
                }
            } catch (\Exception $e) {
                // Ignore if we can't get dimensions
            }
        }

        $asset = HtmlAsset::create([
            'name' => $file->getClientOriginalName(),
            'filename' => $filename,
            ...$stored,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'width' => $width,
            'height' => $height,
            'alt_text' => $validated['alt_text'] ?? null,
        ]);

        return back()->with('success', 'Asset uploaded successfully.');
    }

    public function update(Request $request, HtmlAsset $htmlAsset)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'alt_text' => 'nullable|string',
        ]);

        $htmlAsset->update($validated);

        return back()->with('success', 'Asset updated successfully.');
    }

    public function destroy(HtmlAsset $htmlAsset)
    {
        $this->storage->delete($htmlAsset);
        $htmlAsset->delete();

        return back()->with('success', 'Asset deleted successfully.');
    }
}
