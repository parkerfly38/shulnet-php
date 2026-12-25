# Photo albums

Albums of photos kept in the HTML Publisher asset library, public or members-only (issue #103).

| File | What it does |
|------|--------------|
| `Albums` | Adds, orders and removes photos; moves files when an album changes between public and members-only |
| `PhotoMaker` | Makes the web-size copy and thumbnail of each photo |
| `AlbumAccess` | Who can see an album |
| `AlbumPresenter` | Albums and photos as the pages show them, with the address of each file |
| `../AssetLibrary/AssetStorage` | Puts files on this server, S3 or CloudFlare R2, as chosen in Settings |

Tables: `photo_albums`, `album_photos` (order and caption), and `html_assets` (the files: `disk`, `path`, `thumb_path`,
`is_private`).

## Rules

- **Members-only** means the account belongs to a member. A login alone isn't enough, since anyone can register. Staff with the
  Content permission see every album, including unpublished ones.
- **Files follow the album.** A public album's files load straight from storage or its CDN. A members-only album's files have
  no public address and are sent by `PublicPhotoAlbumController::file`, which checks every request.
- **Each photo has its own asset.** Adding a library image copies it, so making an album private never breaks a web page, and
  the library's own copy stays public. The asset library page leaves album photos out.
- **Changing who can see an album** moves its files under new names, so old addresses stop working. Moving stops after 20
  seconds to avoid a timeout. The album page says how many are left and has a button to carry on. Files are written, recorded,
  then deleted from the old place, so an interruption loses nothing.
- **Originals aren't kept.** Photos are redrawn at up to 2560 pixels, with a 600-pixel thumbnail. That drops the camera's hidden
  details, such as where the photo was taken.
- **The first photo is the cover.**
- An album's address comes from its first title and doesn't change.
- The browser uploads one photo per request, so PHP's limits on a single upload don't limit an album.

## Storage

| Setting | Where files go |
|---------|----------------|
| Local | `storage/app/public/html-assets`; private files in `storage/app/private/members-only` |
| Amazon S3, CloudFlare R2 | The `s3` disk: `html-assets/` and `members-only/` in the bucket |
| Azure | This server. Azure isn't supported yet |

In a bucket, visitors must be able to read `html-assets/*` but **not** `members-only/*`. `AWS_URL` is the address public files
load from. Each asset remembers its disk, so changing the setting only affects new files.

Tests: `tests/Feature/PhotoAlbumsTest.php`.
