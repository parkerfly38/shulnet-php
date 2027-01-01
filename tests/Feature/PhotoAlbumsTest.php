<?php

namespace Tests\Feature;

use App\Exceptions\PhotoException;
use App\Models\AlbumPhoto;
use App\Models\HtmlAsset;
use App\Models\Member;
use App\Models\PhotoAlbum;
use App\Models\Setting;
use App\Models\User;
use App\Services\PhotoAlbums\Albums;
use App\Services\PhotoAlbums\PhotoMaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhotoAlbumsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeStorage('public');
        $this->fakeStorage('local');
        $this->fakeStorage('s3', ['url' => 'https://cdn.example.org']);
        config(['filesystems.disks.s3.bucket' => null]);
    }

    private function admin(): User
    {
        return User::factory()->create(['roles' => ['admin']]);
    }

    private function memberUser(): User
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        return $user;
    }

    private function album(array $attributes = []): PhotoAlbum
    {
        return PhotoAlbum::create(['title' => 'Purim 5787', 'members_only' => true, 'is_published' => true, ...$attributes]);
    }

    private function add(PhotoAlbum $album, string $name = 'a.jpg'): AlbumPhoto
    {
        return app(Albums::class)->addPhoto($album, UploadedFile::fake()->image($name, 900, 600)->getContent(), $name);
    }

    private function upload(PhotoAlbum $album, UploadedFile $file): TestResponse
    {
        return $this->postJson("/admin/photo-albums/{$album->id}/photos", ['photo' => $file]);
    }

    private function useBucket(string $provider): void
    {
        Setting::set('asset_storage_provider', $provider);
        config(['filesystems.disks.s3.bucket' => 'shul']);
    }

    /** A wide JPEG, red on the left, whose EXIF data says how to turn it. */
    private function turnedJpeg(int $orientation): string
    {
        $image = imagecreatetruecolor(400, 200);
        imagefilledrectangle($image, 0, 0, 199, 199, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 200, 0, 399, 199, imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();
        $exif = "Exif\0\0MM\0*".pack('N', 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, $orientation, 0).pack('N', 0);

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    public function test_bulk_upload_makes_a_thumbnail_and_library_record_for_each_photo(): void
    {
        $album = $this->album(['members_only' => false]);
        $this->actingAs($this->admin());

        foreach (['one.jpg', 'two.png', 'three.webp'] as $name) {
            $this->upload($album, UploadedFile::fake()->image($name, 3000, 2000))->assertCreated();
        }

        $photos = $album->photos()->with('asset')->get();
        $this->assertSame(['one.jpg', 'two.png', 'three.webp'], $photos->pluck('asset.name')->all());
        foreach ($photos as $photo) {
            $asset = $photo->asset;
            Storage::disk('public')->assertExists([$asset->path, $asset->thumb_path]);
            $this->assertSame([600, 400], array_slice(getimagesizefromstring(Storage::disk('public')->get($asset->thumb_path)), 0, 2));
            $this->assertSame(2560, $asset->width);
            $this->assertSame('local', $asset->storage_provider);
            $this->assertStringContainsString($asset->path, $asset->url);
        }
    }

    public function test_uploads_that_are_not_photos_are_refused_and_leave_nothing_behind(): void
    {
        $album = $this->album();
        $this->actingAs($this->admin());

        $this->upload($album, UploadedFile::fake()->createWithContent('page.jpg', '<html>no</html>'))->assertJsonValidationErrorFor('photo');
        $this->upload($album, UploadedFile::fake()->createWithContent('cut.jpg', substr(UploadedFile::fake()->image('a.png', 50, 50)->getContent(), 0, 40)))->assertJsonValidationErrorFor('photo');
        $this->upload($album, UploadedFile::fake()->image('a.gif'))->assertJsonValidationErrorFor('photo');
        $this->upload($album, UploadedFile::fake()->create('big.jpg', 20481, 'image/jpeg'))->assertJsonValidationErrorFor('photo');

        $this->assertSame(0, HtmlAsset::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_huge_picture_is_refused_before_it_is_opened(): void
    {
        // A PNG header claiming 20000 x 20000.
        $header = 'IHDR'.pack('NN', 20000, 20000)."\x08\x02\0\0\0";
        $this->expectException(PhotoException::class);
        $this->expectExceptionMessage('60 megapixels');
        app(PhotoMaker::class)->make("\x89PNG\r\n\x1a\n".pack('N', 13).$header.pack('N', crc32($header)));
    }

    /** Where the red half ends up once the photo is upright. */
    public static function orientations(): array
    {
        return [[1, 'left'], [2, 'right'], [3, 'right'], [4, 'left'], [5, 'top'], [6, 'top'], [7, 'bottom'], [8, 'bottom']];
    }

    #[DataProvider('orientations')]
    public function test_photos_are_turned_upright_and_lose_camera_details(int $orientation, string $redSide): void
    {
        $made = app(PhotoMaker::class)->make($this->turnedJpeg($orientation));

        $this->assertStringNotContainsString('Exif', $made['photo'].$made['thumb']);
        $image = imagecreatefromstring($made['photo']);
        [$w, $h] = [imagesx($image), imagesy($image)];
        $this->assertSame($orientation >= 5 ? [200, 400] : [400, 200], [$w, $h]);
        [$x, $y] = match ($redSide) {
            'left' => [10, $h / 2], 'right' => [$w - 10, $h / 2], 'top' => [$w / 2, 10], 'bottom' => [$w / 2, $h - 10],
        };
        $this->assertGreaterThan(200, imagecolorat($image, (int) $x, (int) $y) >> 16 & 0xFF);
        $this->assertLessThan(60, imagecolorat($image, (int) ($w - 1 - $x), (int) ($h - 1 - $y)) >> 16 & 0xFF);
    }

    public function test_members_only_albums_and_their_files_require_a_members_login(): void
    {
        $album = $this->album();
        $photo = $this->add($album);
        $page = "/photo-albums/{$album->slug}";
        $files = ["/photo-albums/files/{$photo->id}/thumb", "/photo-albums/files/{$photo->id}/full"];

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertCount(2, Storage::disk('local')->allFiles('members-only'));

        // Nobody logged in: the login page leads back to the album.
        $this->get($page)->assertRedirect('/login');
        $this->assertSame(url($page), session('url.intended'));
        $this->get('/photo-albums')->assertInertia(fn (Assert $p) => $p->has('albums', 0)->where('offerLogin', true));
        $this->get("{$page}/widget")->assertOk()->assertSee('Log in to see it')->assertDontSee($album->title)->assertDontSee('/files/');
        foreach ($files as $file) {
            $this->get($file)->assertForbidden();
        }

        // An account that isn't a member's.
        $this->actingAs(User::factory()->create());
        $this->get($page)->assertForbidden();
        $this->get($files[0])->assertForbidden();
        $this->get('/photo-albums')->assertInertia(fn (Assert $p) => $p->has('albums', 0));

        $this->actingAs($this->memberUser());
        $this->get($page)->assertOk()->assertInertia(fn (Assert $p) => $p->component('photo-albums/show')->where('photos.0.thumb', url($files[0])));
        $this->get('/photo-albums')->assertInertia(fn (Assert $p) => $p->has('albums', 1)->where('albums.0.cover', url($files[0]))->where('albums.0.photos_count', 1));
        $this->get("{$page}/widget")->assertSee($files[0]);
        foreach ($files as $file) {
            $response = $this->get($file)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
            $this->assertNotFalse(getimagesizefromstring($response->streamedContent()));
        }
    }

    public function test_anyone_can_see_a_public_album_and_embed_it(): void
    {
        $album = $this->album(['members_only' => false]);
        $photo = $this->add($album);
        $this->add($album, 'b.jpg');
        $thumb = Storage::disk('public')->url($photo->asset->thumb_path);

        $this->get("/photo-albums/{$album->slug}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('photos.0.thumb', $thumb));
        $this->get('/photo-albums')->assertInertia(fn (Assert $p) => $p->has('albums', 1)->where('offerLogin', false));
        $this->assertSame(1, substr_count($this->get("/photo-albums/{$album->slug}/widget?limit=1")->assertSee($thumb)->getContent(), '<img'));
    }

    public function test_only_content_staff_see_an_unpublished_album(): void
    {
        $album = $this->album(['is_published' => false]);
        $photo = $this->add($album);
        $urls = ["/photo-albums/{$album->slug}", "/photo-albums/{$album->slug}/widget"];

        $this->actingAs($this->memberUser());
        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->get("/photo-albums/files/{$photo->id}/full")->assertForbidden();
        $this->get('/photo-albums')->assertInertia(fn (Assert $p) => $p->has('albums', 0));

        $this->actingAs($this->admin());
        $this->get($urls[0])->assertOk();
        $this->get("/photo-albums/files/{$photo->id}/full")->assertOk();
    }

    public function test_changing_who_can_see_an_album_moves_its_files(): void
    {
        $album = $this->album(['members_only' => false]);
        $photo = $this->add($album);
        $old = $photo->asset->path;
        $this->actingAs($this->admin());
        $form = ['title' => 'Purim', 'description' => null, 'is_published' => true];

        $this->put("/admin/photo-albums/{$album->id}", [...$form, 'members_only' => true])->assertRedirect();
        $this->assertSame([], Storage::disk('public')->allFiles());
        $asset = $photo->asset->fresh();
        $this->assertTrue($asset->is_private);
        $this->assertSame('', $asset->url);
        Storage::disk('local')->assertExists([$asset->path, $asset->thumb_path]);

        $this->put("/admin/photo-albums/{$album->id}", [...$form, 'members_only' => false]);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertCount(2, Storage::disk('public')->allFiles());
        $this->assertNotSame($old, $photo->asset->fresh()->path);
        $this->assertSame('purim-5787', $album->fresh()->slug);
    }

    public function test_files_that_could_not_be_moved_are_reported_and_can_be_tried_again(): void
    {
        $album = $this->album(['members_only' => false]);
        $photo = $this->add($album);
        $path = $photo->asset->path;
        $contents = Storage::disk('public')->get($path);
        Storage::disk('public')->delete($path);
        $album->update(['members_only' => true]);
        $this->actingAs($this->admin());

        $this->post("/admin/photo-albums/{$album->id}/move-files")->assertSessionHas('error');
        $this->get("/admin/photo-albums/{$album->id}")->assertInertia(fn (Assert $p) => $p->where('filesToMove', 1));
        $this->assertSame([], Storage::disk('local')->allFiles());

        Storage::disk('public')->put($path, $contents);
        $this->post("/admin/photo-albums/{$album->id}/move-files")->assertSessionHas('success');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public static function buckets(): array
    {
        return [['s3'], ['cloudflare']];
    }

    #[DataProvider('buckets')]
    public function test_albums_use_the_bucket_and_cdn_chosen_in_settings(string $provider): void
    {
        $this->useBucket($provider);
        $public = $this->add($this->album(['members_only' => false]));
        $private = $this->add($this->album());

        $this->assertSame([$provider, 's3'], [$public->asset->storage_provider, $public->asset->disk]);
        $this->assertStringStartsWith('html-assets/', $public->asset->path);
        $this->assertSame('https://cdn.example.org/'.$public->asset->path, $public->asset->url);
        $this->assertStringStartsWith('members-only/', $private->asset->path);
        $this->assertCount(4, Storage::disk('s3')->allFiles());
        $this->assertSame([], [...Storage::disk('public')->allFiles(), ...Storage::disk('local')->allFiles()]);

        $this->get("/photo-albums/files/{$private->id}/thumb")->assertForbidden();
        $this->actingAs($this->memberUser())->get("/photo-albums/files/{$private->id}/thumb")->assertOk();

        // The setting only decides where new files go.
        Setting::set('asset_storage_provider', 'local');
        $this->get("/photo-albums/files/{$private->id}/full")->assertOk();
        app(Albums::class)->delete($private->album);
        app(Albums::class)->delete($public->album);
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_s3_without_a_bucket_is_explained_and_cloudflare_without_one_stays_local(): void
    {
        $album = $this->album();
        $this->actingAs($this->admin());

        Setting::set('asset_storage_provider', 's3');
        $this->upload($album, UploadedFile::fake()->image('a.jpg'))->assertJsonValidationErrors(['photo' => 'no bucket']);
        $this->post('/admin/html-assets', ['file' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasErrors('file');

        Setting::set('asset_storage_provider', 'cloudflare');
        $this->upload($album, UploadedFile::fake()->image('a.jpg'))->assertCreated();
        $this->assertSame('local', HtmlAsset::sole()->storage_provider);
    }

    public function test_library_images_are_copied_and_the_library_keeps_its_own(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/html-assets', ['file' => UploadedFile::fake()->image('hall.jpg', 800, 600), 'alt_text' => 'The hall'])->assertSessionHasNoErrors();
        $asset = HtmlAsset::sole();
        Storage::disk('public')->assertExists($asset->path);
        $album = $this->album();

        $this->post("/admin/photo-albums/{$album->id}/library", ['asset_ids' => [$asset->id]])->assertSessionHas('success');

        $photo = $album->photos()->sole();
        $this->assertNotSame($asset->id, $photo->html_asset_id);
        $this->assertSame('The hall', $photo->asset->alt_text);
        $this->assertTrue($photo->asset->is_private);
        $this->assertFalse($asset->fresh()->is_private);
        // Album photos aren't mixed in with the library's files.
        $this->get('/admin/html-assets')->assertInertia(fn (Assert $p) => $p->has('assets', 1));

        $this->delete("/admin/html-assets/{$asset->id}");
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(1, $album->photos()->count());
    }

    public function test_captions_order_and_deleting(): void
    {
        $album = $this->album();
        [$a, $b, $c] = [$this->add($album, 'a.jpg'), $this->add($album, 'b.jpg'), $this->add($album, 'c.jpg')];
        $other = $this->add($this->album());
        $this->actingAs($this->admin());
        $base = "/admin/photo-albums/{$album->id}";

        $this->put("{$base}/photos/{$b->id}", ['caption' => 'Costumes'])->assertRedirect();
        $this->put("{$base}/photos/{$other->id}", ['caption' => 'No'])->assertNotFound();
        $this->delete("{$base}/photos/{$other->id}")->assertNotFound();
        $this->put("{$base}/order", ['photo_ids' => [$c->id, $a->id, $other->id]])->assertRedirect();
        $this->assertSame([$c->id, $a->id, $b->id], $album->photos()->pluck('id')->all());
        $this->assertSame('Costumes', $b->fresh()->caption);

        $this->delete("{$base}/photos/{$c->id}");
        Storage::disk('local')->assertMissing([$c->asset->path, $c->asset->thumb_path]);

        $this->delete($base)->assertRedirect('/admin/photo-albums');
        $this->assertSame([$other->id], AlbumPhoto::pluck('id')->all());
        $this->assertSame(1, HtmlAsset::count());
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_managing_albums_needs_the_content_permission(): void
    {
        $album = $this->album();
        $this->actingAs($this->memberUser());

        $this->get('/admin/photo-albums')->assertForbidden();
        $this->upload($album, UploadedFile::fake()->image('a.jpg'))->assertForbidden();
        $this->delete("/admin/photo-albums/{$album->id}")->assertForbidden();
    }

    public function test_addresses_are_unique_and_titles_without_latin_letters_get_one(): void
    {
        $this->assertSame('purim-5787', $this->album()->slug);
        $this->assertSame('purim-5787-2', $this->album()->slug);
        $this->assertNotSame('', $this->album(['title' => '!!!'])->slug);
        $this->actingAs($this->admin())->post('/admin/photo-albums', ['title' => 'Picnic', 'members_only' => true, 'is_published' => false])
            ->assertRedirect('/admin/photo-albums/'.PhotoAlbum::where('slug', 'picnic')->sole()->id);
    }
}
