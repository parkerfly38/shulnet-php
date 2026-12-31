<?php

namespace App\Services\AssetLibrary;

use App\Exceptions\PhotoException;
use App\Models\HtmlAsset;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Puts asset library files where Settings → Image & File Storage says, and finds them again.
 *
 * Amazon S3 and CloudFlare R2 both use the "s3" disk: R2 speaks S3, with its own AWS_ENDPOINT. AWS_URL is the address
 * visitors load files from, such as a CDN. Azure isn't supported yet, so its files stay on this server.
 *
 * Private files have no public address. On this server they are outside the web folder; in a bucket they are under
 * PRIVATE_FOLDER, which must not be readable by the public.
 */
class AssetStorage
{
    public const PUBLIC_FOLDER = 'html-assets';

    public const PRIVATE_FOLDER = 'members-only';

    /**
     * Store a new file.
     *
     * @return array{disk: string, storage_provider: string, path: string, url: string, is_private: bool} HtmlAsset attributes
     */
    public function put(string $contents, string $name, bool $private = false): array
    {
        $provider = $this->provider();
        $disk = $provider === 'local' ? $this->localDisk($private) : 's3';
        $path = $this->write($disk, $contents, $name, $private);

        return [
            'disk' => $disk,
            'storage_provider' => $provider,
            'path' => $path,
            'url' => $private ? '' : $this->url($disk, $path),
            'is_private' => $private,
        ];
    }

    /** Store a file beside one that put() stored, such as its thumbnail. Returns its path. */
    public function putBeside(array $stored, string $contents, string $name): string
    {
        return $this->write($stored['disk'], $contents, $name, $stored['is_private']);
    }

    public function url(string $disk, string $path): string
    {
        return Storage::disk($disk)->url($path);
    }

    /** Make an asset private or public. Its files get new names, so an address someone kept stops working. */
    public function setPrivate(HtmlAsset $asset, bool $private): void
    {
        $from = $asset->disk;
        $disk = $from === 's3' ? 's3' : $this->localDisk($private);
        $old = array_values(array_filter([$asset->path, $asset->thumb_path]));
        $new = [];

        try {
            foreach ($old as $path) {
                $new[] = $this->write($disk, $this->read($from, $path), Str::random(40).'.'.pathinfo($path, PATHINFO_EXTENSION), $private);
            }
            $asset->update([
                'disk' => $disk,
                'path' => $new[0],
                'thumb_path' => $new[1] ?? null,
                'url' => $private ? '' : $this->url($disk, $new[0]),
                'is_private' => $private,
            ]);
        } catch (Throwable $e) {
            $this->remove($disk, $new);
            throw $e;
        }

        $this->remove($from, $old);
    }

    public function read(string $disk, string $path): string
    {
        try {
            $contents = Storage::disk($disk)->get($path);
        } catch (Throwable $e) {
            report($e);
            $contents = null;
        }

        return $contents ?? throw new PhotoException(__('The file could not be read from storage.'));
    }

    /** Delete an asset's files. The caller deletes the record. */
    public function delete(HtmlAsset $asset): void
    {
        $this->remove($asset->disk, array_filter([$asset->path, $asset->thumb_path]));
    }

    public function remove(string $disk, array $paths): void
    {
        foreach ($paths as $path) {
            try {
                $removed = Storage::disk($disk)->delete($path);
            } catch (Throwable $e) {
                report($e);
                $removed = true; // already reported
            }
            if (! $removed) {
                logger()->warning("Could not delete {$path} from the {$disk} disk.");
            }
        }
    }

    /** Where new files go: "local", "s3" or "cloudflare". */
    private function provider(): string
    {
        $setting = Setting::get('asset_storage_provider', 'local');
        $hasBucket = filled(config('filesystems.disks.s3.bucket'));

        if ($setting === 's3' && ! $hasBucket) {
            throw new PhotoException(__('Amazon S3 is chosen in Settings, but no bucket is set up on the server.'));
        }

        return match (true) {
            $setting === 's3' => 's3',
            // Installs that chose CloudFlare before it worked keep their files on this server.
            $setting === 'cloudflare' && $hasBucket => 'cloudflare',
            default => 'local',
        };
    }

    private function localDisk(bool $private): string
    {
        return $private ? 'local' : 'public';
    }

    private function write(string $disk, string $contents, string $name, bool $private): string
    {
        $path = ($private ? self::PRIVATE_FOLDER : self::PUBLIC_FOLDER).'/'.$name;

        try {
            $written = Storage::disk($disk)->put($path, $contents);
        } catch (Throwable $e) {
            report($e);
            $written = false;
        }

        // The disks don't throw, so a wrong key or full disk only shows here.
        return $written ? $path : throw new PhotoException(__('The file could not be saved to storage. Check the storage settings.'));
    }
}
