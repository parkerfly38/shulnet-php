<?php

namespace Database\Seeders;

use App\Models\PhotoAlbum;
use App\Services\PhotoAlbums\Albums;
use Illuminate\Database\Seeder;

/** A public and a members-only album. The pictures are drawn here, so no photo of a real person or place is needed. */
class PhotoAlbumSeeder extends Seeder
{
    private const ALBUMS = [
        [
            'title' => 'Around Our Building',
            'description' => 'Our sanctuary and grounds through the year.',
            'members_only' => false,
            'photos' => [
                'Spring morning' => [[255, 214, 165], [160, 196, 255], [96, 153, 102]],
                'Summer afternoon' => [[189, 224, 254], [90, 160, 230], [64, 120, 70]],
                'First snow' => [[226, 234, 244], [150, 170, 200], [240, 244, 250]],
            ],
        ],
        [
            'title' => 'Community Picnic',
            'description' => 'Pictures from this year\'s picnic, for members.',
            'members_only' => true,
            'photos' => [
                'Setting up' => [[255, 236, 179], [255, 183, 77], [124, 179, 66]],
                'Sunset over the field' => [[255, 171, 145], [126, 87, 194], [62, 84, 60]],
            ],
        ],
    ];

    public function run(Albums $albums): void
    {
        foreach (self::ALBUMS as $details) {
            if (PhotoAlbum::where('title', $details['title'])->exists()) {
                continue;
            }

            $album = PhotoAlbum::create(array_diff_key($details, ['photos' => null]) + ['is_published' => true]);

            foreach ($details['photos'] as $caption => [$horizon, $sky, $ground]) {
                $albums->addPhoto($album, $this->draw($horizon, $sky, $ground), $caption.'.jpg', 'Drawing of a synagogue: '.$caption)
                    ->update(['caption' => $caption]);
            }
        }
    }

    /**
     * A simple landscape with a building, as a JPEG.
     *
     * @param  array{int, int, int}  $horizon
     * @param  array{int, int, int}  $sky
     * @param  array{int, int, int}  $ground
     */
    private function draw(array $horizon, array $sky, array $ground): string
    {
        [$width, $height, $line] = [1200, 800, 560];
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $line; $y++) {
            $color = array_map(fn (int $from, int $to) => (int) round($from + ($to - $from) * $y / $line), $sky, $horizon);
            imageline($image, 0, $y, $width, $y, imagecolorallocate($image, ...$color));
        }

        $wall = imagecolorallocate($image, 235, 222, 200);
        $roof = imagecolorallocate($image, 120, 72, 60);
        $glass = imagecolorallocate($image, 70, 100, 150);

        imagefilledellipse($image, 950, 170, 120, 120, imagecolorallocate($image, 255, 248, 220));
        imagefilledrectangle($image, 0, $line, $width, $height, imagecolorallocate($image, ...$ground));
        imagefilledrectangle($image, 340, 340, 800, 620, $wall);
        imagefilledpolygon($image, [310, 340, 570, 200, 830, 340], $roof);
        imagefilledrectangle($image, 530, 490, 610, 620, $roof);
        foreach ([400, 470, 670, 740] as $x) {
            imagefilledrectangle($image, $x - 20, 430, $x + 20, 540, $glass);
            imagefilledellipse($image, $x, 430, 40, 40, $glass);
        }

        ob_start();
        imagejpeg($image, null, 85);

        return ob_get_clean();
    }
}
