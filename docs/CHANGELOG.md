# Changelog

All notable changes to `artflow-studio/uploader` are recorded here.

---

## [0.5.4] — 2026-12-12

### Added

- **Switches for every part of a filled uploader.** `replace`, `removable` and
  `saved-badge` join `preview`, `lightbox`, `editor` and `editable`; each has
  a config default under `defaults`. With `replace="false"` a click or drop no
  longer swaps the file either, and with `removable="false"` the × only
  dismisses messages.
- **`aspect-ratio` for the box**, e.g. `aspect-ratio="16/9"`. The crop frame
  follows it unless `ratio` is set, so what is cropped is what the box shows.

### Fixed

- `width` sized only the box, so on a narrow uploader the × button and the
  error text sat at the far edge of the page column. It now sizes the whole
  uploader.
- Crop showed only with `preview` on; it now follows the file's kind.
- Narrow boxes (260px and under) show icon-only buttons and drop the caption
  they overlapped.
- `CLIENT_API` is now 3. 0.5.2 added markup (`canCrop`, `cropCurrent`) that an
  older `uploader.js` does not have without bumping it, so a stale script
  threw Alpine errors instead of showing the stale-assets notice.

---

## [0.5.3] — 2026-12-12

### Removed

- The editor's Fit width and Fit height buttons added in 0.5.2. Fit, zoom and
  the frame clamp cover the same ground.

---

## [0.5.2] — 2026-12-12

### Added

- **Crop a picture that is already in the box.** A Crop button sits beside
  Preview and Replace on a single picture, whether it is saved or was just
  picked. It reopens the editor on that picture and uploads the result in its
  place, through the same Livewire property as a new pick, so the host saves
  it the same way. A picked file is re-cropped from the original, not from its
  last crop. A saved file is downloaded first; one on another host needs CORS
  headers that allow the site, and the uploader says so when it cannot read it.
  Cancelling the editor changes nothing; clearing the cropped version brings
  the saved file back.
- `editable` prop and `af-uploader.editor.editable` config key. They default to
  following `editor`, so every uploader that crops on pick can re-crop; set
  `editable` alone to offer Crop without cropping every pick, or
  `editable="false"` to hide it.
- **Fit width and Fit height in the editor.** Two buttons beside Fit scale the
  picture so its width, or its height, exactly spans the crop frame. Removed
  again in 0.5.3.
- **The picture stays on the crop frame.** It can no longer be dragged off the
  frame or zoomed out past fitting whole inside it: a picture larger than the
  frame always covers it, and a smaller one stays within it.

### Changed

- **The client is a single file.** `dist/js/uploader.js` now holds the editor
  and lightbox too, instead of an entry plus three chunks (63 KB, against
  72 KB for the four files before). One `?id=` versions all of it. Chunks a
  0.5.1 publish left in `public/vendor/af-uploader/js/chunks` are unused;
  `af-uploader:publish` reports them, and they can be deleted.

---

## [0.5.1] — 2026-12-12

### Fixed

- **Stale modules after an upgrade.** Only `uploader.js` and `uploader.css`
  carried a `?id=` version; the modules `uploader.js` imported (controller,
  file helpers, transcoder, theme) and the lazy editor and lightbox were
  fetched at bare URLs. Browsers and CDNs (Cloudflare's 4-hour `max-age`) kept
  serving the old controller beside the new view, throwing "showingExisting /
  canClear / canAddMore / badgeFor / canReplace / canPreview is not defined"
  and breaking the uploader. The JS is now one esbuild bundle in `dist/js`:
  the entry is versioned by a hash of its contents, and the editor, lightbox
  and shared code are chunks named by their own content hash. No CDN purge is
  needed after an upgrade.
- `?id=` is now a content hash rather than the mtime (deploys reset mtimes),
  and falls back to the package version when a file is unpublished.

### Changed

- `af-uploader:publish` always overwrites, warns when `public/vendor/af-uploader`
  differed from the package, and refuses a target linked back into the package.
- The assets are also published under Laravel's `laravel-assets` tag, so apps
  that run it on `composer update` stay current without a manual step.

### Added

- A guard for mismatched releases. The view checks the client API the loaded
  script announces (`FileUploaderServiceProvider::CLIENT_API`); on a mismatch
  either side shows a short notice in place of the uploader and logs one
  message — "af-uploader: stale assets, republish and clear cache" — instead
  of an Alpine error for every missing name.
- `AssetVersioningTest` renders `@afUploaderAssets`, walks the published module
  graph, and fails on any URL without a version.
- CI checks that the committed `dist/` matches a fresh build.

## [0.5.0] — 2026-12-12

### Added

- **Saved files.** `existing` shows a file that is already stored — URL, disk
  path, or a list — inside the uploader, marked *Saved*, with a **Replace**
  button. Clearing a replacement restores it, and it follows the server when
  `existing` changes (after a save, say). `on-remove` names the Livewire method
  that deletes a saved file and receives back exactly the value passed in.
- `fit` (`contain` / `cover`) and auto-height: an unsized plain uploader takes
  the picture's proportions, capped by `--af-preview-max-height`.
- A single picture now fills the box, with its name on a caption bar and
  Replace always visible, instead of a thumbnail above a separate text row.
- Reasons for failed uploads. Files over the server's real limits (Livewire's
  temporary-upload `max:`, PHP `upload_max_filesize`, `post_max_size`) are
  refused before sending with the size and the limit; 422 responses show the
  server's validation message; other failures say the request did not arrive;
  offline is detected.
- Inline variant: progress inside the row (slim bar, percent, cancel) and
  messages as a chip, rather than a blurred overlay that hid the file.
- File icons rebuilt: one page glyph tinted by kind, with the real extension
  on a badge (the PDF icon used to read "PD"). Status messages carry icons.
- Gallery: larger tiles, a "+" tile, *Saved* labels on stored files.
- **Full-screen preview** (`lightbox`, on by default). Clicking a picture — the
  single preview, a gallery tile, or the expand button beside Replace — opens
  a dependency-free lightbox: wheel / pinch / double-tap zoom, pan, arrows and
  swipe between pictures, thumbnails, counter, download, Fullscreen API,
  swipe down or Esc to close, focus trapped and restored. Lazy-loaded from
  `resources/js/lightbox/Lightbox.js`. Emits `af-uploader:preview`.
- Testbed Simulations panel: inject generated files by picker or drop, throttle
  or fail the network, change server state, scripted scenarios, event log.
- A Laravel Boost skill at `resources/boost/skills/af-uploader-development`.
- Laravel 13 and PHP 8.5 support.

### Fixed

- **Images that could not be decoded failed the whole upload.** Browsers other
  than Safari cannot read HEIC/HEIF, and none read TIFF, PSD or RAW, so those
  files always failed while JPG/PNG worked. They are now sent as-is with a
  note explaining why; the editor names the format and how to convert it.
- Cancelling an upload threw a TypeError and left the upload promise pending:
  Livewire calls the cancelled callback unconditionally and none was passed.
- A failed upload left the failed file in the box looking uploaded.
- A single-file uploader with a file in it could not be clicked to replace it.
- Same-host preview URLs are emitted root-relative, so they load when
  `APP_URL` names a different port than the one serving the page.

---

## [0.2.0] — 2026-08-24

A rebuild of the Blade and JavaScript layers. The public API is unchanged:
`<x-af-uploader>`, `@afUploaderAssets` and `Traits\WithAFuploader` all still
work. See `AUDIT.md` for the findings behind each change.

### Breaking

- **Assets moved.** `css/main.css` + `js/index.js` became `css/uploader.css` +
  `js/uploader.js`. Run `php artisan af-uploader:publish --force`; it lists the
  stale files it can no longer manage.
- **`auto-upload="false"` now works.** It was inert before, so any uploader
  passing it starts waiting for the Upload button.
- **Removed:** `uploader-v2.blade.php`, the `laravel/` prototype, the `html/`
  demo, `UploaderTest1-6`, and the `af-uploader:test` / `af-uploader:update-assets`
  commands. None were reachable or documented.

### Fixed

- Instance ids are stable across Livewire updates. They previously hashed the
  request URI, which is the page URL on first render and `/livewire/update`
  afterwards, so the `wire:key` changed on the first interaction.
- Two components binding the same property name no longer overwrite each
  other's preview. The page-global cache keyed on that name is gone.
- One click on a dropzone opens one file dialog, not two.
- Cancelling an upload aborts the request instead of only changing the label.
- Clearing a dropzone releases the temporary file *and* its `.json` sidecar.
- Removing one file from a multi-file property names the file the *server*
  knows about, so the right upload is released.
- "Uploaded" clears after one second instead of lingering over the file it
  refers to.
- `convert`, `target-size` and the physical-unit props reach the encoder; they
  were emitted as `data-af-*` attributes nothing read.
- EXIF orientation is applied, so portrait phone photos crop upright.
- `.json` files can be uploaded.
- `height` renders the height you asked for — the stylesheet set no
  `box-sizing`, so padding added 66px to every box.
- Duplicate `isImageFile`, and four conflicting `.af-dz-circled` rules, removed.

### Added

- `config/af-uploader.php` — disk, directory, component defaults, image
  pipeline, editor and validation rules.
- Server-side validation in `storeUpload()`: size ceiling, accept matching, an
  extension blocklist covering double extensions, and SVG blocked by default.
- `deleteStoredUpload()` refuses absolute paths, foreign URLs and traversal
  segments. Its predecessor did not.
- `compress="40%"` — a size budget expressed as a share of the original,
  alongside the absolute `target-size`. Set either or both; the tighter applies.
- The encoder now trades resolution as well as quality to reach a size budget.
  Quality alone cannot shrink a detailed photo far enough, and the old pass
  returned whatever it had and reported the shortfall as a success.
- `show-savings` reports `1.4 MB → 220 KB (−84%)` after re-encoding. Opt-in, and
  marks the badge amber when a budget could not be reached.
- `multiple` renders a scrollable tile grid: every file visible, each removable
  on its own, with the count and combined size in the caption. It previously
  showed one preview and the words "3 files".
- A progress rail along the bottom edge, and a single-row status layout for
  dropzones under 120px tall — the 54px progress ring overflowed an inline
  uploader and was clipped.
- `storeUploads()` for batches; returns stored paths and rejection messages.
- Dark mode that adapts to the host. `core/theme.js` reads Bootstrap's
  `data-bs-theme`, Tailwind's `.dark`, `data-theme`, `data-color-mode` and the
  rest from `<html>` or `<body>`, falls back to the OS only when the app is
  silent, and keeps watching so an in-page toggle carries the uploader with it.
  Resolved to `data-af-theme`, which is all the stylesheet reads. Overridable
  with the `theme` config key or `window.AFUploaderTheme.set()`.
- Motion: the clear button spins on hover, previews fade up, the drag arrow
  floats. All disabled under `prefers-reduced-motion`.
- `/af-uploader/testbed` — every configuration on one page, local and testing
  only, switchable via config.
- `af-uploader:install`, and `af-uploader:publish` which walks the asset
  directory and names orphaned files.
- `CONTRIBUTING.md`, `SECURITY.md`, issue and pull-request templates, and a CI
  matrix across PHP 8.2-8.4, Laravel 11-12 and Livewire 3-4.
- A test suite that runs: 96 tests on Testbench.

### Changed

- Livewire 3 and 4 are both supported; `illuminate/support` is bounded to
  `^11.0|^12.0`.
- The editor owns its DOM, is dynamically imported on first use, and returns a
  promise rather than dispatching global window events.
- `Concerns\WithUploader` is the canonical trait. `Traits\WithAFuploader`
  remains as a deprecated shim.

---

## [0.1.2] — Unreleased

### Cropper Modal Visibility Fix (Critical)

#### Fixed
- **Cropper modal invisible when uploader is inside a hidden tab** — `#af-modal` has `position: fixed; inset: 0` but `position: fixed` does not escape a `display: none` ancestor. When the uploader was rendered inside a tab container hidden via `x-show` (e.g. `x-show="$wire.contentType === 'image'"`), the modal was trapped and never visible, even with the `active` class applied.

  **Root cause:** `@once` renders the modal alongside the first uploader component in the template. In `AddScreenContent`, the first uploader is the video uploader inside `<div ... x-show="$wire.contentType === 'video'">`. When the Image tab was active (not Video), this parent had `display: none`, making the modal invisible.

  **Fix in `index.js`:**
  1. In `CropperApp` constructor, immediately after acquiring the `#af-modal` reference, move it to `document.body` via `document.body.appendChild(this.modal)`. This is done once and ensures the modal is never inside any conditionally-hidden container.
  2. In `openModal()`, repeat the body-move guard (in case the modal was re-inserted by a Livewire re-render) before adding the `active` class.
  3. In `openModal()`, moved `engine.setImage(img)` into a double `requestAnimationFrame` callback. This ensures the browser has completed at least one full layout + paint cycle after making the modal visible, so the canvas wrapper has real pixel dimensions before `setImage` tries to call `reset()`.

---

## [0.1.1] — Unreleased

### WebP & File Validation

#### Added
- `convert` prop: set `convert="webp"` to auto-convert all uploaded images to WebP before upload (non-cropped images). Cropped images were already exported as WebP.
- `lossless` prop: set `lossless="true"` to use lossless WebP compression (quality = 1.0).
- `isTypeAccepted()` helper on the Alpine component — validates a `File` against an `accept` attribute string (handles MIME types, wildcards `image/*`, and extensions `.jpg`).
- `convertToWebp()` async helper on the Alpine component — converts any browser-displayable image to WebP via an off-screen Canvas, with fallback to the original file on error.
- File type validation in `onInputFileChange()` — shows `handleError('Unsupported file type: EXT')` instead of silently doing nothing when a disallowed file type is selected or dragged in.
- File type validation in `onExternalFileSelected()` — same protection for the AF_Cropper drag-and-drop path.

#### Changed
- Default crop quality lowered from `0.92` → `0.80` (WebP at 80% is visually lossless for typical screen content and roughly 30% smaller).
- `quality` prop now defaults to `null` (unset). The effective default is computed in PHP: `0.80` when `convert` is set, `1.0` when `lossless="true"`, `0.92` otherwise.
- `confirmCrop()` no longer reads the unused `ds.afFormat` attribute; format is always `image/webp`. Lossless mode (`data-af-lossless="true"`) sets quality to `1.0`.

---

## [0.1.0] — 2026-03-24

### Initial publishable release

This version consolidates all development work from the prototype phase into a stable, production-ready package.

#### Added
- `WithAFUploader` PHP trait with Livewire 4-compatible property management
- Stable deterministic instance IDs (replaces fragile `uniqid()` approach)
- `storeAFUpload()` — stores temp upload + cleans up `.json` metadata file
- `revertUpload()` — discards temp upload + cleans up `.json` metadata file
- `removeUpload()` — removes permanently stored file from disk
- `dispatchUploadSuccess()` / `af-upload-error` event support
- `AssetUpdateCommand` artisan command (`af-uploader:update-assets`)
- `@afUploaderAssets` Blade directive
- Test components: `TestUploader`, `TabsUploaderTest`, `UploaderTest1–6`
- PHPUnit test suite with feature tests for component rendering, isolation, and asset publishing
- Docs folder with Architecture, JavaScript, Integration, Changelog, and Audit

#### Changed
- Package renamed from `artflow-studio/file-uploader` → `artflow-studio/uploader`
- PHP minimum requirement raised from `^8.1` → `^8.2`
- Laravel requirement narrowed from `^10|^11|^12` → `^11|^12`
- Livewire requirement narrowed from `^3|^4` → `^4`
- Replaced `LivewireManager::updateProperty()` (LW3) with direct property assignment (`$this->{$property} = $value`) throughout `WithAFUploader`
- Fixed duplicate if/elseif branches in `revertUpload()` — both branches did identical work
- Renamed trait class `WithAFuploader` → `WithAFUploader` (consistent PascalCase)
- Updated `UploaderTest1–6` to use `WithAFUploader` instead of bare `WithFileUploads`
- Removed empty `register()` method from `FileUploaderServiceProvider`
- Removed unused `validateAFUpload()` stub method
- Removed unused `setAFPropertyValue()` helper (replaced by direct assignment)
- Removed `LivewireManager` import from trait

---

## [Pre-release Development History]

### 2026-01-23 — v2 Refactor (Instance Isolation + UI)

**Issues fixed:**
- Multiple uploaders on same page shared Alpine state ("LOADED" status appeared in all instances)
- File previews leaked across component boundaries
- UI was boxy/squared with inconsistently sized icons
- Component UI broke on Livewire morph / page refresh
- File dialog opened automatically on page load (5+ times) — critical bug

**Solutions implemented:**
- Unique instance IDs scoped per event `@af-status-update-{id}.window`
- `wire:key` + `wire:ignore` for Livewire morph survival
- Drag-drop logic moved inline to Alpine (removed external JS dependency for this)
- FilePond-inspired glassmorphic preview cards with image thumbnails
- Circular progress spinner with percentage readout
- CSS keyframe animations: `af-fade-in`, `af-pop`, `af-pulse`, `af-spin`
- Clear button repositioned outside dropzone (always accessible, not clipped)
- `syncInitialState()` restores preview from existing Livewire model value

### Initial Development — JS Engine

**Implemented:**
- `CanvasEngine`: HTML5 Canvas rendering, pointer-based zoom/pan/rotate
- `ExportEngine`: OffscreenCanvas → Blob pipeline with iterative compression
- `ImageLoader`: `createImageBitmap()` async decode
- `TransformEngine`: gesture math for pinch-to-zoom
- `LivewireAdapter`: `livewire:init`, `livewire:navigated`, `morph.updated` hooks
- Circle masking (visual overlay + exported mask)
- Physical unit support for print-precision crop dimensions (`mm`, `cm`, `in`)
- `wire:navigate` / Turbolinks compatible re-initialisation
