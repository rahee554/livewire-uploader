<p align="center">
  <img src="art/logo.svg" alt="ArtFlow Uploader" width="640">
</p>

<p align="center">
  <img alt="PHP 8.2+" src="https://img.shields.io/badge/PHP-8.2%2B-777bb4?style=flat-square">
  <img alt="Laravel 11 · 12 · 13" src="https://img.shields.io/badge/Laravel-11%20%C2%B7%2012%20%C2%B7%2013-ff2d20?style=flat-square">
  <img alt="Livewire 3 · 4" src="https://img.shields.io/badge/Livewire-3%20%C2%B7%204-fb70a9?style=flat-square">
  <img alt="MIT" src="https://img.shields.io/badge/license-MIT-3b82f6?style=flat-square">
</p>

# ArtFlow Uploader

A Livewire file uploader with a built-in image editor, client-side re-encoding,
and genuine per-instance isolation.

```blade
<x-af-uploader wire:model="photo" editor ratio="16/9" convert="webp" />
```

- **Shows what is already saved.** Pass `existing` and the stored image appears
  in the box with a Replace button — no hand-built preview above an empty
  dropzone. It follows the server after you save.
- **Says why an upload failed** — the size and the server limit, the server's
  validation message, a dropped connection — instead of "Upload failed".
- **Full-screen preview.** Click a picture, or its expand button, to open it in
  a built-in lightbox: zoom with the wheel, pinch or double-tap, pan, arrow or
  swipe through a gallery, thumbnails, download, real full screen. No extra
  dependency; it loads only when first opened.
- **Crop, rotate, zoom** in a canvas editor that opens over the page.
- **Re-encodes before uploading** — convert to WebP, cap the dimensions, or aim
  for a target file size. The network only ever carries the final bytes.
- **Respects EXIF orientation**, so portrait phone photos do not crop sideways.
- **Server-side validation** is the enforcement boundary; the browser checks are
  a convenience.
- **Temporary files are cleaned up**, including the `.json` sidecar Livewire
  leaves behind.
- **No build step.** Plain ES modules and one stylesheet.

Requires PHP 8.2+, Laravel 11, 12 or 13, Livewire 3 or 4.

---

## Install

```bash
composer require artflow-studio/uploader
php artisan af-uploader:install
```

Add the assets to your layout `<head>`:

```blade
@afUploaderAssets
```

### Upgrading and caching

The published files follow the installed release by themselves: they are also
registered under Laravel's `laravel-assets` tag, which new Laravel apps publish
on every `composer update`. If your app's `composer.json` lacks that
`post-update-cmd`, run `php artisan af-uploader:publish` after upgrading.

**No Cloudflare or CDN purge is needed after an upgrade** (from 0.5.1 on). The
script is one file, editor and lightbox included, loaded as
`uploader.js?id=<hash of its contents>`. A new release means a new URL, so a
cache can never pair a new view with an old script. Long `max-age` headers are
safe.

If a page ever does end up with a view and a script from different releases (a
page cache serving old HTML, or views published to `resources/views/vendor`
and never refreshed), the uploader shows a short notice instead of breaking,
and the console says once: `af-uploader: stale assets, republish and clear
cache`.

Add the trait to any Livewire component that holds an upload:

```php
use ArtflowStudio\FileUploader\Concerns\WithUploader;

class ProfileForm extends Component
{
    use WithUploader;

    public $photo;

    public function save()
    {
        $path = $this->storeUpload($this->photo, 'avatars');
    }
}
```

To customise defaults:

```bash
php artisan vendor:publish --tag=af-uploader-config
```

---

## Props

Every prop falls back to `config/af-uploader.php`, so set your defaults once and
override per uploader.

| Prop | Type | Default | What it does |
| --- | --- | --- | --- |
| `wire:model` | string | — | The bound Livewire property. Required for uploads. |
| `accept` | string | `image/*` | MIME families (`video/*`), types (`application/pdf`) or extensions (`.csv`). |
| `max-size` | number | `10` | Megabytes. `0` disables the check. |
| `max-files` | number | `null` | Cap for `multiple`. |
| `multiple` | bool | `false` | Accept several files at once. |
| `auto-upload` | bool | `true` | `false` shows an Upload button instead. |
| `label` | string | `Drop file or click` | Placeholder text. |
| `variant` | string | `plain` | `plain` · `squared` · `rect` · `circled` · `inline` |
| `width` / `height` | string | `null` | Bare numbers become pixels; units pass through. `width` sizes the whole uploader, so the remove button and error text line up with the box. |
| `aspect-ratio` | string | `null` | The box's shape: `16/9`, `4:3`, `1`. The crop frame follows it unless `ratio` is set. Turns `auto-height` off. |
| `preview` | bool | `true` | Show a thumbnail once a file is picked. |
| `show-savings` | bool | `false` | Report `1.4 MB → 220 KB (−84%)` after re-encoding. |
| `existing` | string \| array | `null` | Files already saved: a URL, a disk path, or a list of either (see below). |
| `on-remove` | string | `null` | Livewire method called to delete a saved file. Without it, saved files can be replaced but not removed. |
| `fit` | string | `contain` | `contain` shows the whole picture; `cover` fills and crops. Round shapes always cover. |
| `auto-height` | bool | `true` | An unsized plain uploader grows to the picture's proportions, up to `--af-preview-max-height` (360px). |
| `replace-label` | string | `Replace` | Text on the Replace button over a filled single-file uploader. |
| `lightbox` | bool | `true` | Open pictures full screen on click. With `false`, clicking a filled box opens the file picker as before. |
| `replace` | bool | `true` | The Replace button. With `false`, a filled single uploader also ignores clicks and drops: remove the file first to pick another. |
| `removable` | bool | `true` | The remove (×) buttons. Saved files also need `on-remove`. With `false`, the × only dismisses messages. |
| `saved-badge` | bool | `true` | The "Saved" badge on a stored file. |

Every switch above (and `lightbox`, `preview`, `editable`) has a matching key
under `defaults` in `config/af-uploader.php` (`saved_badge` for `saved-badge`),
so a whole app can turn a part off once and back on per uploader.

### Image processing

| Prop | Type | Default | What it does |
| --- | --- | --- | --- |
| `convert` | string | `null` | `webp` · `jpeg` · `png`. `null` keeps the source format. |
| `quality` | number | `0.82` | `0`–`1`, or `0`–`100` as a percentage. |
| `lossless` | bool | `false` | Pins quality to 1. |
| `max-width` | number | `2000` | Downscale beyond this width. |
| `max-height` | number | `null` | Downscale beyond this height. |
| `target-size` | string | `null` | Absolute budget: `500KB`, `1.5MB`. |
| `compress` | string | `null` | Relative budget: `40%` — keep at most this share of the original. |

#### Two ways to cap the size

`target-size` is an absolute ceiling; `compress` is a share of whatever was
picked. Give either, or both — when both are set the **tighter one applies**, so
this keeps thumbnails small without bloating an already-small file:

```blade
<x-af-uploader wire:model="photo" convert="webp" compress="50%" target-size="300KB" />
```

A 4MB photo is held to 300KB. A 200KB photo is held to 100KB.

The encoder trades quality first and resolution second — if quality alone
cannot reach the budget it steps the dimensions down and tries again. When even
that falls short, `show-savings` marks the badge amber and its tooltip names the
budget it could not reach, rather than reporting the shortfall as a success.

### Editor

| Prop | Type | Default | What it does |
| --- | --- | --- | --- |
| `editor` | bool | `false` | Open the crop editor for images. (`cropper` is accepted as an alias.) |
| `ratio` | string | `null` | `16/9`, `4:3`, `1`, or `free`. |
| `is-circle` | bool | `false` | Circular mask. Pins the ratio to 1:1. |
| `lock-ratio` | bool | `false` | Hide the ratio buttons. |
| `editable` | bool | follows `editor` | Show a **Crop** button on the picture in the box, saved or just picked. It reopens the editor and uploads the result in its place. |

Booleans accept `true`/`false`, `"true"`/`"false"`, `1`/`0`, or the bare
attribute (`<x-af-uploader multiple />`).

---

## Showing a file that is already saved

Pass what is stored to `existing`. The uploader shows it in place, marked
**Saved**, with a **Replace** button; picking or dropping a new file replaces
it, and clearing that new file puts the saved one back.

```blade
<x-af-uploader
    wire:model="background"
    :existing="$certificate->background_path"
    on-remove="removeBackground"
    accept="image/*"
/>
```

```php
public $background;            // the new upload, if any

public function save(): void
{
    if ($this->background) {
        $this->certificate->update([
            'background_path' => $this->storeUpload($this->background, 'certificates'),
        ]);

        $this->background = null;   // the uploader now shows the newly saved file
    }
}

public function removeBackground(string $path): void
{
    Storage::disk('public')->delete($path);
    $this->certificate->update(['background_path' => null]);
}
```

- `existing` takes a disk-relative path (resolved through `af-uploader.disk`), an
  absolute URL, or a list of either. Arrays with `url` or `path` and optional
  `name` / `size` keys are accepted too; with `multiple`, saved files appear as
  tiles ahead of new ones.
- `on-remove` receives back **exactly the value you passed in** — the path, not
  the URL derived from it.
- The uploader follows `existing` as it changes on the server, so after `save()`
  it shows the new file without a reload.
- URLs on your own host are emitted root-relative (`/storage/...`), so previews
  load even when `APP_URL` names a different port than the one serving the page.
- With `editor` (or `editable` on its own), a saved picture gets a **Crop**
  button. The cropped version uploads to the same property as a new pick, so
  the `save()` above stores it with no extra code. A saved file on another host
  (S3, a CDN) needs CORS headers that allow your site, or the browser cannot
  read it back to crop.

---

## When an upload fails

The uploader says why, rather than "Upload failed":

| Situation | What the person sees |
| --- | --- |
| Over the server's limit | `photo.jpg is 13 MB. The server accepts files up to 2.0 MB.` — checked *before* sending, against Livewire's `temporary_file_upload.rules` `max:` (12 MB by default), PHP's `upload_max_filesize`, and `post_max_size` for several files at once. The setting to change is logged to the console. |
| Server validation (422) | The server's own message, e.g. `The background field must be an image.` |
| Request failed (connection, 413 from the web server, expired session, 500) | That the upload didn't reach the server, and what to try. |
| Offline | `You're offline. Reconnect and try again.` |

A file that fails leaves the box, so it is never mistaken for an uploaded one,
and any saved file comes back.

**"Could not be decoded" only ever affected some files.** Re-encoding needs the
browser to read the image, and Chrome, Edge and Firefox cannot read HEIC/HEIF
(iPhone photos), TIFF, PSD or camera RAW. Those files are now sent unoptimised
with a note saying why, instead of being rejected. The editor still needs to
read the image to crop it, so there the message names the format and how to
convert it.

---

## Full-screen preview

Click a picture to see it full screen: the single preview, any gallery tile, or
the expand button beside **Replace**. In a gallery every picture in that
uploader is reachable from the viewer. Nothing extra to install; the viewer is
loaded the first time it opens.

| Action | Mouse / keyboard | Touch |
| --- | --- | --- |
| Zoom | Wheel, double-click, `+` / `-`, `0` to reset | Pinch, double-tap |
| Pan when zoomed | Drag | Drag |
| Next / previous | `→` / `←`, side arrows, thumbnails | Swipe left / right |
| Full screen | `f` or the expand button | Expand button |
| Close | `Esc`, close button, click the backdrop | Swipe down, tap the backdrop |

Focus stays inside the viewer while it is open and returns to the uploader
when it closes. Turn it off with `lightbox="false"` (one uploader) or
`'lightbox' => false` under `defaults` in `config/af-uploader.php`; clicking a
filled box then opens the file picker instead.

## Examples

**Avatar** — circular crop, compressed under 200KB:

```blade
<x-af-uploader
    wire:model="avatar"
    editor
    is-circle
    variant="circled"
    target-size="200KB"
/>
```

**Gallery** — up to eight images, converted to WebP:

```blade
<x-af-uploader wire:model="gallery" multiple max-files="8" convert="webp" height="220" />
```

With `multiple`, the dropzone becomes a scrollable tile grid. Each tile carries
its own remove button and releases only that file server-side; the caption shows
the count and combined size.

**Attachment** — a single row inside a form:

```blade
<x-af-uploader
    wire:model="attachment"
    variant="inline"
    accept=".pdf,.docx"
    max-size="25"
    label="Attach a document"
/>
```

**Deliberate upload** — nothing leaves the browser until the button is pressed:

```blade
<x-af-uploader wire:model="scan" auto-upload="false" show-savings />
```

---

## Server API

`WithUploader` adds five methods.

### `storeUpload($file, $directory = null, $disk = null, $name = null, $accept = null, $maxSize = null): string`

Validates, then writes the file and releases the temporary copy. Returns a path
relative to the disk root.

```php
$path = $this->storeUpload($this->photo, 'avatars', accept: 'image/*', maxSize: 5);
```

Throws `UploadRejected` when the file fails validation — catch it to show the
message, or let your handler render it.

### `storeUploads($files, ...): array`

The batch form. Returns `[$storedPaths, $rejectionMessages]`; a bad file is
skipped rather than aborting the batch.

```php
[$paths, $errors] = $this->storeUploads($this->gallery, 'gallery');
```

### `discardUpload(string $property, ?string $filename = null): void`

Drops a pending upload and deletes its temporary file. The component calls this
itself when someone clears the dropzone, so `livewire-tmp` does not fill up.

### `deleteStoredUpload(string $property, string $path, ?string $disk = null): bool`

Deletes a file that was already persisted. `$path` must be disk-relative;
absolute paths, URLs and traversal segments are refused.

### `purgeTemporaryFile(TemporaryUploadedFile $file): void`

`protected`. Deletes a temporary upload *and* its `.json` sidecar — Livewire
writes both but only removes the first.

---

## Browser events

Dispatched from the uploader's root element, so `@af-uploader:uploaded` on any
ancestor will catch them.

| Event | Payload |
| --- | --- |
| `af-uploader:uploaded` | `{ id, model }` |
| `af-uploader:failed` | `{ id, model, error }` |
| `af-uploader:cleared` | `{ id, model }`, plus `file` when a single tile was removed |
| `af-uploader:removed` | `{ id, model, url, value, existing: true }` when a saved file is removed |
| `af-uploader:preview` | `{ id, model, index }` when the full-screen preview opens |

To clear an uploader from outside it, dispatch `af-uploader:clear` at it:

```blade
<button @click="$dispatch('af-uploader:clear')">Reset</button>
```

---

## Styling

Every class is namespaced `af-*`, and the palette is custom properties. Override
them on your own `:root`:

```css
:root {
    --af-accent: #7c3aed;
    --af-radius: 16px;
}
```

All motion is disabled under `prefers-reduced-motion: reduce`.

### Dark mode

Nothing to configure. The uploader reads whichever convention your application
already uses, on `<html>` or `<body>`, and follows it live:

| Framework | What it sets |
| --- | --- |
| Tailwind (class strategy) | `.dark` |
| Bootstrap 5.3 | `data-bs-theme="dark"` / `"light"` |
| DaisyUI, Flowbite | `data-theme="dark"` / `"light"` |
| Primer | `data-color-mode` |
| Others | `data-mode`, `data-color-scheme`, `.dark-mode`, `.theme-dark` |

When your app expresses no preference, the operating system setting decides. A
theme toggle is picked up as soon as it runs — no page reload, no wiring.

This is resolved in JavaScript rather than CSS on purpose. Tailwind expresses
light mode as the *absence* of `.dark`, which to a stylesheet is
indistinguishable from an app that never configured theming — so a plain
`prefers-color-scheme` rule turns the uploader dark inside light pages on a
dark-mode machine. The resolved answer is written to `data-af-theme` on
`<html>`, and that attribute is the only thing the stylesheet keys off.

To override, set `theme` in `config/af-uploader.php`:

```php
'theme' => 'auto',   // follow the host, then the OS  (default)
'theme' => 'system', // ignore the host, follow the OS only
'theme' => 'light',  // always light
'theme' => 'dark',   // always dark
```

Or drive it from your own toggle at runtime:

```js
window.AFUploaderTheme.set('dark');   // 'dark' | 'light' | 'system' | 'auto'
window.AFUploaderTheme.resolved;      // 'dark' | 'light'
```

---

## Testbed

In `local` and `testing`, `/af-uploader/testbed` renders every configuration on
one page — useful for checking a theme override or reproducing a bug. Control it
with `af-uploader.testbed.enabled`; set it to `false` to remove the route
entirely.

Its **Simulations** panel drives the real uploaders without a file dialog:

- **Inject** generated landscape / portrait / square images, a PDF, a HEIC
  photo, a corrupt JPG, an oversized file or a blocked `.exe` into any uploader,
  by picker or by drag and drop.
- **Network**: throttle uploads to four seconds (to watch progress or cancel) or
  fail the next one.
- **Server**: swap, clear or restore the saved file, or drop a pending upload,
  to watch the uploader follow Livewire.
- **Scenarios**: replace-and-save, slow upload then cancel, failed upload.
- An event log of every `af-uploader:*` event.

The same helpers are scriptable from a browser test: `window.afSim.inject('af-cover', 'heic')`.

---

## AI assistants

An agent skill teaches AI assistants how to use the uploader correctly — the
saved-file pattern, storing uploads, and diagnosing failed uploads.

| Where | For |
| --- | --- |
| [`skills/af-uploader-development/SKILL.md`](skills/af-uploader-development/SKILL.md) | Installing from GitHub with a skills installer, or copying by hand into your agent's skills folder (for Claude Code, `.claude/skills/`). |
| `resources/boost/skills/af-uploader-development/SKILL.md` | [Laravel Boost](https://laravel.com/docs/boost) installs it automatically on `php artisan boost:install` / `boost:update`. |
| [`AGENTS.md`](AGENTS.md) | Agents working on the package itself. |

---

## Commands

| Command | Purpose |
| --- | --- |
| `af-uploader:install` | Publish assets and print the setup steps. |
| `af-uploader:publish` | Copy the CSS and JS into `public/vendor/af-uploader`, always overwriting, and warn about anything that was out of date. |

---

## Upgrading from 0.1.x

The old API still works. `ArtflowStudio\FileUploader\Traits\WithAFuploader`
forwards to the new trait, and `storeAFUpload()`, `revertUpload()` and
`removeUpload()` remain as deprecated aliases.

Two things need attention:

1. **Re-publish the assets.** The layout changed from `css/main.css` +
   `js/index.js` to `css/uploader.css` + `js/uploader.js`.
   `php artisan af-uploader:publish` reports the stale files.
2. **`auto-upload="false"` now works.** It never did before, so any uploader
   that passed it will start waiting for the button.

See `AUDIT.md` for what changed and why.

---

## Contributing

Issues and pull requests are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md)
for how to get set up and what makes a report actionable. Security problems go
through [SECURITY.md](SECURITY.md) rather than a public issue.

<https://github.com/rahee554/livewire-uploader>

## License

MIT. See [LICENSE](LICENSE).
