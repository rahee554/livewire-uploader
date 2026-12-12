---
name: af-uploader-development
description: Build and debug file uploads with artflow-studio/uploader (<x-af-uploader>) in Livewire — single and multiple uploads, showing and replacing already-saved files, image cropping and compression, storing uploads, and diagnosing failed uploads.
---

# AF Uploader Development

## When to use this skill

Use it whenever a Livewire component needs a file or image upload, when you see
`<x-af-uploader>`, `@afUploaderAssets`, `WithUploader` / `WithAFuploader`, or
`af-uploader` config, and when an upload "fails", "doesn't show the existing
image", or "can't be decoded".

## Setup checklist

1. `@afUploaderAssets` in the layout `<head>` (CSS + one ES module holding the
   whole client, both versioned by content hash, so no CDN purge is ever
   needed).
2. The Livewire component uses `ArtflowStudio\FileUploader\Concerns\WithUploader`
   (it already includes Livewire's `WithFileUploads`; do not add both).
3. `php artisan storage:link` when files go to the `public` disk.
4. After upgrading the package: `php artisan af-uploader:publish` (always
   overwrites). Apps that run `vendor:publish --tag=laravel-assets` on
   `composer update` get this automatically. A console message
   "af-uploader: stale assets, republish and clear cache" means the page's view
   and script come from different releases: republish, `php artisan view:clear`,
   and republish any views copied into `resources/views/vendor/af-uploader`.

## The canonical pattern: a field that may already have a file

Keep **two** things apart: the new upload (a public property bound with
`wire:model`) and what is already stored (usually a model column holding a
disk path). Pass the stored value to `existing`.

```blade
<x-af-uploader
    wire:model="background"
    :existing="$certificate->background_path"
    on-remove="removeBackground"
    accept="image/*"
/>
```

```php
use ArtflowStudio\FileUploader\Concerns\WithUploader;
use Illuminate\Support\Facades\Storage;

public $background; // new upload only — never pre-fill it with the stored path

public function save(): void
{
    $this->validate(['background' => 'nullable|image|max:4096']);

    if ($this->background) {
        $old = $this->certificate->background_path;

        $this->certificate->update([
            'background_path' => $this->storeUpload($this->background, 'certificates', accept: 'image/*'),
        ]);

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        $this->background = null; // the uploader now shows the newly saved file
    }
}

public function removeBackground(string $path): void
{
    // Receives exactly what was passed to :existing (the path, not a URL).
    Storage::disk('public')->delete($path);
    $this->certificate->update(['background_path' => null]);
}
```

Rules that matter:

- `existing` accepts a disk-relative path (resolved via `config('af-uploader.disk')`),
  an absolute URL, a list of either, or arrays with `url`/`path` and optional
  `name`/`size`. With `multiple`, pass an array; saved files appear as tiles.
- Without `on-remove`, saved files can be **replaced but not removed** — by design,
  since hiding a file would only pretend to delete it.
- The uploader follows `existing` as it changes server-side. Do not wrap it in
  extra `wire:key` tricks or re-mount it after saving.
- Do **not** draw your own `<img>` preview above the uploader; that was the old
  workaround and produces a duplicate image plus an empty dropzone.

## Props (all optional except wire:model)

| Prop | Notes |
| --- | --- |
| `accept` | `image/*`, `application/pdf`, `.csv`, comma-separated. Default `image/*`. |
| `max-size` | MB; `0` disables the client check (server limits still apply). |
| `multiple`, `max-files` | Multi-file grid with per-tile remove and a "+" tile. |
| `auto-upload="false"` | Shows an Upload button instead of uploading immediately. |
| `variant` | `plain` (default), `squared`, `rect`, `circled`, `inline` (one row, for forms). |
| `width` / `height` | Bare numbers are px. Leave `height` off a plain uploader to let it size to the picture. `width` sizes the whole uploader. |
| `aspect-ratio` | Box shape (`16/9`, `1`). The crop frame follows it unless `ratio` is set. |
| `fit` | `contain` (default) or `cover`. Round shapes always cover. |
| `editor` / `cropper`, `ratio`, `is-circle`, `lock-ratio` | Crop/rotate modal before upload. |
| `editable` | Crop button on the picture already in the box (saved or picked); uploads the re-crop to the same property. Follows `editor` unless set. Saved files on another host need CORS. |
| `convert`, `quality`, `lossless`, `max-width`, `max-height`, `target-size`, `compress` | Client-side re-encoding before upload. |
| `show-savings` | Shows "1.4 MB → 220 KB (−84%)". |
| `label`, `replace-label` | Copy. |
| `lightbox` | Default `true`: clicking a picture opens it full screen (zoom, gallery navigation). `false` restores click-to-pick. |
| `replace`, `removable`, `saved-badge` | Default `true`. Switch off the Replace button (plus click/drop swapping), the × buttons, the "Saved" badge. Config: `defaults.replace`, `defaults.removable`, `defaults.saved_badge`. |
| `id` | Fixes the instance id (`af-<id>`); otherwise ids are derived and stable. |

Bare boolean attributes work (`<x-af-uploader multiple />`), and `"false"`
strings are false.

## Storing

- `storeUpload($file, $directory, $disk = null, $name = null, $accept = null, $maxSize = null): string`
  validates (size, accept, blocked extensions, SVG blocked by default), stores,
  and deletes the temp file **and** its `.json` sidecar. Returns the disk path.
- `storeUploads($files, ...)` returns `[$paths, $rejectionMessages]`.
- `discardUpload($property, $filename = null)` releases temp uploads (the clear
  button calls it).
- `deleteStoredUpload($property, $path, $disk = null)` is browser-callable and
  refuses traversal, absolute paths and foreign URLs.

Prefer these over `$file->store()`: they clean up Livewire's temp directory.

## Diagnosing failed uploads

The uploader reports the actual reason. When asked "why does upload fail":

1. **Size limits** — the most common cause. Three ceilings apply, the tightest wins:
   Livewire `livewire.temporary_file_upload.rules` `max:` (12 MB default),
   PHP `upload_max_filesize` (often only 2 MB), and `post_max_size` for the
   whole request. The browser console logs which one tripped. Fix the
   setting, or set `target-size` / `max-width` so images shrink below it.
2. **Validation (422)** — the server's message is shown verbatim and also
   rendered under the uploader from `$errors`.
3. **"Didn't reach the server"** — connection drop, web-server body limit
   (nginx `client_max_body_size` → 413), expired session (419) or a 500.
   Check the network tab and `storage/logs/laravel.log`.
4. **"Can't be decoded" / "Sent as-is"** — only for formats the browser cannot
   read: HEIC/HEIF (iPhone; only Safari reads them), TIFF, PSD, RAW, or a
   damaged/mislabelled file. These upload unoptimised with a note. In the
   editor they cannot be cropped; the message says how to convert them. If the
   server must accept HEIC, make sure `accept` and your validation allow it and
   convert server-side (e.g. Imagick).
5. **Preview missing after save** — the stored URL doesn't load. Same-host
   disk URLs are emitted root-relative, so check `php artisan storage:link`
   and the disk's `url`.

## Events and control

Dispatched from the uploader root (bubbling): `af-uploader:uploaded`,
`af-uploader:failed`, `af-uploader:cleared`, `af-uploader:removed`
(`{ id, model, url, value, existing: true }`), `af-uploader:preview`
(`{ id, model, index }`). Clear from outside with
`$dispatch('af-uploader:clear')` inside the uploader's subtree.

## Testing

- Feature-test the Livewire side with `Livewire::test()` and
  `UploadedFile::fake()->image('a.jpg')`, setting the property directly, then
  call the save action and assert on `Storage::fake('public')`.
- For the UI, the package testbed (`/af-uploader/testbed`, local/testing only)
  has a Simulations panel. From a browser test:
  `window.afSim.inject('af-cover', 'landscape' | 'portrait' | 'square' | 'three' | 'pdf' | 'heic' | 'corrupt' | 'huge' | 'blocked', 'pick' | 'drop')`,
  `afSim.slowMs = 4000` to throttle, `afSim.failNext = true` to fail the next upload.
- The bound instance's state is readable with
  `Alpine.$data(document.querySelector('[wire\\:key="af-<id>"]'))`.

## Theming

All classes are `af-*`; colours are `--af-*` custom properties on `:root`.
Dark mode follows the host (`.dark`, `data-bs-theme`, `data-theme`) or the OS;
force it with `theme="dark"` or `window.AFUploaderTheme.set('dark')`.
`--af-preview-max-height` caps how tall an auto-sized preview grows.
