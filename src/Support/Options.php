<?php

namespace ArtflowStudio\FileUploader\Support;

use ArtflowStudio\FileUploader\FileUploaderServiceProvider;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Facades\Storage;

/**
 * The single place where package config and component props are merged,
 * normalised and cast.
 *
 * Everything the browser needs leaves here as one JSON blob written onto the
 * root element. The old build scattered the same settings across an Alpine
 * config object *and* a parallel set of data-af-* attributes, which drifted out
 * of sync in both directions (AUDIT.md, HIGH-05) — three documented features
 * were unreachable as a result.
 */
final class Options
{
    /**
     * @param  array<string, mixed>  $props  Raw prop values straight off the Blade tag.
     * @return array<string, mixed>
     */
    public static function build(string $id, ?string $model, array $props): array
    {
        $config = (array) config('af-uploader', []);
        $defaults = (array) ($config['defaults'] ?? []);
        $image = (array) ($config['image'] ?? []);
        $editor = (array) ($config['editor'] ?? []);

        $editorEnabled = self::bool(
            self::pick($props, ['cropper', 'editor']),
            (bool) ($editor['enabled'] ?? false)
        );

        // The box's own shape, e.g. aspect-ratio="16/9". Free-form means none.
        $boxRatio = self::ratio(self::pick($props, ['aspectRatio', 'aspect']));
        $boxRatio = $boxRatio > 0.0 ? $boxRatio : null;

        // The crop frame follows the box unless the tag gives a ratio, so what
        // is cropped is what the box shows. The config ratio comes last.
        $ratio = self::ratio(self::pick($props, ['ratio']) ?? $boxRatio ?? ($editor['ratio'] ?? null));
        $circle = self::bool(self::pick($props, ['isCircle', 'circle']), (bool) ($editor['circle'] ?? false));

        // A circular mask is only coherent at 1:1, so pin the ratio rather than
        // letting the user pick a rectangle and get an ellipse.
        if ($circle) {
            $ratio = 1.0;
        }

        $lossless = self::bool(self::pick($props, ['lossless']), (bool) ($image['lossless'] ?? false));
        $convert = self::format(self::pick($props, ['convert']) ?? ($image['convert'] ?? null));

        return [
            'id' => $id,
            'model' => $model,
            'api' => FileUploaderServiceProvider::CLIENT_API,

            // Page-wide, but carried on every instance so the first uploader
            // to initialise can start theme syncing without extra plumbing.
            'theme' => self::theme(self::pick($props, ['theme']) ?? $config['theme'] ?? 'auto'),
            'multiple' => self::bool(self::pick($props, ['multiple']), false),
            'accept' => (string) (self::pick($props, ['accept']) ?? $defaults['accept'] ?? 'image/*'),
            'maxSize' => self::float(self::pick($props, ['maxSize']) ?? ($defaults['max_size'] ?? 10)),
            'maxFiles' => self::intOrNull(self::pick($props, ['maxFiles']) ?? ($defaults['max_files'] ?? null)),
            'autoUpload' => self::bool(self::pick($props, ['autoUpload']), (bool) ($defaults['auto_upload'] ?? true)),
            'preview' => self::bool(self::pick($props, ['preview']), (bool) ($defaults['preview'] ?? true)),

            // Opt-in: report what the client-side re-encode saved. Off by
            // default so an ordinary uploader stays a dropzone, not a report.
            'showSavings' => self::bool(
                self::pick($props, ['showSavings']),
                (bool) ($defaults['show_savings'] ?? false)
            ),

            'image' => [
                'convert' => $convert,
                'quality' => $lossless ? 1.0 : self::quality(
                    self::pick($props, ['quality']) ?? ($image['quality'] ?? 0.82)
                ),
                'lossless' => $lossless,
                'maxWidth' => self::intOrNull(self::pick($props, ['maxWidth']) ?? ($image['max_width'] ?? null)),
                'maxHeight' => self::intOrNull(self::pick($props, ['maxHeight']) ?? ($image['max_height'] ?? null)),
                // Two independent ceilings on the encoded output. Either may be
                // given; when both are, the tighter one wins.
                //
                //   target-size="500KB"  an absolute budget
                //   compress="60%"       at most 60% of whatever was picked
                //
                // The percentage can only be resolved in the browser, which is
                // the only place the original byte count is known.
                'targetSize' => self::bytes(
                    self::pick($props, ['targetSize']) ?? ($image['target_size'] ?? null)
                ),
                'compress' => self::percent(
                    self::pick($props, ['compress']) ?? ($image['compress'] ?? null)
                ),
            ],

            // Files that are already saved, shown until the person picks a
            // replacement. Without this the host page had to draw its own
            // preview above an empty dropzone.
            'existing' => self::existing(self::pick($props, ['existing'])),

            // A Livewire method called with the file's URL when a saved file is
            // removed. With none, saved files can be replaced but not removed,
            // because hiding them would only pretend to delete them.
            'onRemove' => self::methodName(self::pick($props, ['onRemove'])),

            // What the server will refuse anyway, so the browser can say why
            // before sending rather than after a generic failure.
            'serverLimits' => ServerLimits::resolve(),

            // Full-screen viewer for picked and saved pictures.
            'lightbox' => self::bool(
                self::pick($props, ['lightbox']),
                (bool) ($defaults['lightbox'] ?? true)
            ),

            // With replace off, a filled single uploader keeps its file: no
            // Replace button, and a click or drop on the box does not swap
            // it. Remove it first to pick another.
            'replace' => self::bool(
                self::pick($props, ['replace']),
                (bool) ($defaults['replace'] ?? true)
            ),

            // The remove buttons: the corner x and the one on each tile.
            // Saved files additionally need on-remove.
            'removable' => self::bool(
                self::pick($props, ['removable']),
                (bool) ($defaults['removable'] ?? true)
            ),

            // The "Saved" badge on a stored file.
            'savedBadge' => self::bool(
                self::pick($props, ['savedBadge']),
                (bool) ($defaults['saved_badge'] ?? true)
            ),

            'boxRatio' => $boxRatio,

            'fit' => self::fit(
                self::pick($props, ['fit']) ?? ($defaults['fit'] ?? null),
                $circle || ($props['variant'] ?? null) === 'circled'
            ),

            // Grow the box to the picture's own proportions. Only when the
            // caller left the height alone and picked no shaped variant.
            'autoHeight' => self::bool(self::pick($props, ['autoHeight']), true)
                && empty($props['height'])
                && $boxRatio === null
                && in_array($props['variant'] ?? 'plain', [null, '', 'plain'], true)
                && ! $circle,

            'editor' => [
                'enabled' => $editorEnabled,
                'ratio' => $ratio,
                'circle' => $circle,
                'lockRatio' => self::bool(self::pick($props, ['lockRatio']), (bool) ($editor['lock_ratio'] ?? false))
                    || $circle,
                'format' => $convert
                    ? 'image/'.$convert
                    : (string) ($editor['format'] ?? 'image/webp'),

                // A Crop button on the picture already in the box, saved or
                // just picked, that reopens the editor and uploads the result.
                // Follows the editor unless set: a field that crops on pick
                // can usually re-crop too.
                'editable' => self::bool(
                    self::pick($props, ['editable']),
                    (bool) ($editor['editable'] ?? $editorEnabled)
                ),
            ],
        ];
    }

    /**
     * Parse a human file size into bytes. Accepts '500KB', '1.5 mb', '400kb',
     * a bare number (treated as bytes) or null.
     */
    public static function bytes(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        if (is_numeric($value)) {
            return (int) $value > 0 ? (int) $value : null;
        }

        if (! preg_match('/^\s*([\d.]+)\s*(b|kb|mb|gb)?\s*$/i', (string) $value, $m)) {
            return null;
        }

        $factor = match (strtolower($m[2] ?? 'b')) {
            'kb' => 1024,
            'mb' => 1024 ** 2,
            'gb' => 1024 ** 3,
            default => 1,
        };

        $bytes = (int) round(((float) $m[1]) * $factor);

        return $bytes > 0 ? $bytes : null;
    }

    /**
     * Normalise the theme mode, falling back to following the host app.
     */
    public static function theme(mixed $value): string
    {
        $mode = strtolower(trim((string) $value));

        return in_array($mode, ['auto', 'system', 'light', 'dark'], true) ? $mode : 'auto';
    }

    /**
     * Parse a compression percentage: how much of the original size the output
     * is allowed to keep.
     *
     * Accepts '60%', '60', or 0.6 — all meaning "at most 60% of the original".
     * Returns null when nothing usable was given, and refuses 100 or more,
     * which would not be a compression instruction at all.
     */
    public static function percent(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        if (! preg_match('/^\s*([\d.]+)\s*%?\s*$/', (string) $value, $m)) {
            return null;
        }

        $number = (float) $m[1];

        // A fraction is the same instruction written differently.
        if ($number > 0 && $number <= 1 && str_contains((string) $value, '.')) {
            $number *= 100;
        }

        $percent = (int) round($number);

        return $percent >= 1 && $percent < 100 ? $percent : null;
    }

    /**
     * Normalise an aspect ratio to a float. Accepts '16/9', '16:9', '1.777',
     * 1, 'free' / '0' (free-form) or null.
     */
    public static function ratio(mixed $value): ?float
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        if (is_string($value) && in_array(strtolower(trim($value)), ['free', 'none', '0'], true)) {
            return 0.0;
        }

        if (is_numeric($value)) {
            return (float) $value > 0 ? (float) $value : 0.0;
        }

        if (preg_match('#^\s*([\d.]+)\s*[/:]\s*([\d.]+)\s*$#', (string) $value, $m)) {
            $w = (float) $m[1];
            $h = (float) $m[2];

            return $h > 0.0 ? $w / $h : null;
        }

        return null;
    }

    /**
     * Accept the string 'false' as false.
     *
     * Blade props arrive as strings unless the caller uses :prop="...", so the
     * old code's `$autoUpload ? 'true' : 'false'` evaluated the string 'false'
     * as truthy and the prop never worked at all (AUDIT.md, CRIT-01).
     */
    public static function bool(mixed $value, bool $default = false): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $normalised = strtolower(trim($value));

            if (in_array($normalised, ['false', '0', 'no', 'off', 'null'], true)) {
                return false;
            }

            if (in_array($normalised, ['true', '1', 'yes', 'on'], true)) {
                return true;
            }

            // A bare attribute (<x-af-uploader multiple />) arrives as the
            // attribute's own name.
            return true;
        }

        return (bool) $value;
    }

    /**
     * Normalise already-saved files into display entries.
     *
     * Accepts a URL, a path relative to the configured disk, a list of
     * either, or arrays carrying url / path / name / size keys. Anything
     * that is neither a usable URL nor a path is dropped.
     *
     * Each entry keeps the value it was built from, so on-remove can hand
     * the host back exactly what it passed in (a path, usually) rather than
     * the URL derived from it.
     *
     * @return list<array{url: string, value: string, name: string, size: string|null}>
     */
    public static function existing(mixed $value): array
    {
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        if ($value === null || $value === '' || $value === false || $value === []) {
            return [];
        }

        // A single descriptor, e.g. ['url' => ..., 'name' => ...].
        if (is_array($value) && (isset($value['url']) || isset($value['path']))) {
            $value = [$value];
        }

        $items = is_array($value) ? array_values($value) : [$value];
        $entries = [];

        foreach ($items as $item) {
            $url = null;
            $name = null;
            $size = null;

            if (is_string($item)) {
                $url = $item;
            } elseif (is_array($item)) {
                $url = $item['url'] ?? $item['path'] ?? null;
                $name = isset($item['name']) ? (string) $item['name'] : null;
                $size = isset($item['size']) ? (string) $item['size'] : null;
            }

            $value = is_string($url) ? $url : null;
            $url = $value !== null ? self::resolveUrl($value) : null;

            if ($url === null) {
                continue;
            }

            $entries[] = [
                'url' => $url,
                'value' => $value,
                'name' => $name ?: self::nameFromUrl($url),
                'size' => $size,
            ];
        }

        return $entries;
    }

    /** The last path segment, or a generic label for inline data. */
    private static function nameFromUrl(string $url): string
    {
        if (str_starts_with($url, 'data:') || str_starts_with($url, 'blob:')) {
            return 'Saved file';
        }

        return rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))) ?: 'Saved file';
    }

    /**
     * Turn a stored path into a URL the browser can load. Absolute URLs,
     * root-relative paths, data: and blob: URLs pass through untouched.
     */
    private static function resolveUrl(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (preg_match('#^(https?:)?//#i', $value) || str_starts_with($value, '/')
            || str_starts_with($value, 'data:') || str_starts_with($value, 'blob:')) {
            return $value;
        }

        $disk = (string) config('af-uploader.disk', 'public');

        try {
            $url = Storage::disk($disk)->url($value);
        } catch (\Throwable) {
            $url = asset($value);
        }

        return self::sameOriginRelative($url);
    }

    /**
     * Drop the scheme and host from a URL on the application's own host.
     *
     * Disk URLs are built from APP_URL, which in local development often
     * names a different port than the one actually serving the page (artisan
     * serve, Herd, a Vite proxy). A root-relative URL loads either way.
     * URLs on any other host, such as a CDN or S3, pass through untouched.
     */
    private static function sameOriginRelative(string $url): string
    {
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $urlHost = parse_url($url, PHP_URL_HOST);

        if (! $appHost || ! $urlHost || strcasecmp($appHost, $urlHost) !== 0) {
            return $url;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return ($path !== '' ? $path : '/').($query ? '?'.$query : '');
    }

    /**
     * How a preview fills the dropzone. contain shows the whole picture;
     * cover fills the box and crops. Round shapes always cover.
     */
    private static function fit(mixed $value, bool $round): string
    {
        $fit = strtolower(trim((string) $value));

        if (in_array($fit, ['cover', 'contain'], true)) {
            return $fit;
        }

        return $round ? 'cover' : 'contain';
    }

    /** Accept only something that can be a PHP method name. */
    private static function methodName(mixed $value): ?string
    {
        $name = trim((string) $value);

        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) ? $name : null;
    }

    private static function format(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        $format = strtolower(trim((string) $value));
        $format = str_replace(['image/', 'jpg'], ['', 'jpeg'], $format);

        return in_array($format, ['webp', 'jpeg', 'png'], true) ? $format : null;
    }

    private static function quality(mixed $value): float
    {
        $quality = (float) $value;

        // Tolerate 0-100 as well as 0-1.
        if ($quality > 1.0) {
            $quality /= 100.0;
        }

        return max(0.05, min(1.0, $quality));
    }

    private static function float(mixed $value): float
    {
        return max(0.0, (float) $value);
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        return (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<string>  $keys
     */
    private static function pick(array $props, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $props) && $props[$key] !== null) {
                return $props[$key];
            }
        }

        return null;
    }
}
