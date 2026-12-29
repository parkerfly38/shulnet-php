<?php

namespace App\Services\PhotoAlbums;

use App\Exceptions\PhotoException;

/**
 * Makes the two files kept for each photo: a web-size copy and a thumbnail.
 *
 * Both are drawn again from the pixels, which leaves behind the camera's hidden details, including where the photo was
 * taken. Photos are turned upright first, since that is one of those details.
 */
class PhotoMaker
{
    public const PHOTO_SIZE = 2560;

    public const THUMB_SIZE = 600;

    /** Larger pictures would take too much memory to open. */
    private const MAX_PIXELS = 60_000_000;

    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** @return array{photo: string, thumb: string, extension: string, mime_type: string, width: int, height: int} */
    public function make(string $contents): array
    {
        $info = @getimagesizefromstring($contents);
        $mime = $info['mime'] ?? '';

        if (! $info || ! isset(self::EXTENSIONS[$mime])) {
            throw new PhotoException(__('This is not a JPEG, PNG or WebP photo.'));
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new PhotoException(__('This photo is too large. The limit is 60 megapixels.'));
        }

        $this->allowMemory($info[0] * $info[1]);
        $image = @imagecreatefromstring($contents);

        if (! $image) {
            throw new PhotoException(__('This photo could not be opened. It may be damaged.'));
        }

        $orientation = $mime === 'image/jpeg' ? $this->orientation($contents) : 1;
        $photo = $this->upright($this->fit($image, self::PHOTO_SIZE), $orientation);
        unset($image);
        $thumb = $this->fit($photo, self::THUMB_SIZE);

        return [
            'photo' => $this->encode($photo, $mime, 85),
            'thumb' => $this->encode($thumb, $mime, 78),
            'extension' => self::EXTENSIONS[$mime],
            'mime_type' => $mime,
            'width' => imagesx($photo),
            'height' => imagesy($photo),
        ];
    }

    /** A copy no larger than $size on its longer side. Small pictures keep their size. */
    private function fit(\GdImage $image, int $size): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $size / max($width, $height));
        $copy = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $image, 0, 0, 0, 0, imagesx($copy), imagesy($copy), $width, $height);

        return $copy;
    }

    private function orientation(string $contents): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $contents);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        return (int) ($exif['Orientation'] ?? 1);
    }

    /** Undo the EXIF orientation. imagerotate turns counterclockwise. */
    private function upright(\GdImage $image, int $orientation): \GdImage
    {
        $image = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, 270, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    private function encode(\GdImage $image, string $mime, int $quality): string
    {
        ob_start();
        $made = match ($mime) {
            'image/jpeg' => imagejpeg($image, null, $quality),
            'image/png' => imagepng($image),
            'image/webp' => imagewebp($image, null, $quality),
        };
        $contents = ob_get_clean();

        return $made && $contents ? $contents : throw new PhotoException(__('A thumbnail could not be made for this photo.'));
    }

    /** An open picture takes about five bytes a pixel, more than PHP's usual limit for a phone photo. */
    private function allowMemory(int $pixels): void
    {
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        $needed = memory_get_usage() + $pixels * 5 + 128 * 1024 * 1024;

        if ($limit > 0 && $limit < $needed) {
            ini_set('memory_limit', (string) $needed);
        }
    }
}
