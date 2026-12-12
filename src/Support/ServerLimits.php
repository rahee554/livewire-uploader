<?php

namespace ArtflowStudio\FileUploader\Support;

/**
 * The upload ceilings the server will actually enforce, so the browser can
 * refuse an oversized file with a real reason before sending it.
 *
 * Three independent limits apply to a Livewire upload:
 *
 *   livewire   the max: rule in livewire.temporary_file_upload.rules
 *              (12 MB when the app sets none)
 *   php        upload_max_filesize, per file
 *   post       post_max_size, for the whole request; several files picked
 *              together travel in one request
 *
 * When any of them is exceeded the request fails with nothing more specific
 * than "failed to upload", which is what people used to see.
 */
final class ServerLimits
{
    /**
     * @return array{file: ?int, fileSource: ?string, request: ?int}
     */
    public static function resolve(): array
    {
        $file = [];

        $livewire = self::livewireMax();

        if ($livewire !== null) {
            $file['livewire'] = $livewire;
        }

        // Uploads that go straight to S3 by signed URL never pass through PHP.
        $direct = self::uploadsDirectToCloud();

        $php = $direct ? null : self::iniBytes((string) ini_get('upload_max_filesize'));

        if ($php !== null) {
            $file['php'] = $php;
        }

        $post = $direct ? null : self::iniBytes((string) ini_get('post_max_size'));

        if ($file === []) {
            return ['file' => null, 'fileSource' => null, 'request' => $post];
        }

        $source = array_keys($file, min($file), true)[0];

        return ['file' => min($file), 'fileSource' => $source, 'request' => $post];
    }

    /** The max: rule Livewire validates temporary uploads against, in bytes. */
    public static function livewireMax(): ?int
    {
        $rules = config('livewire.temporary_file_upload.rules');

        if ($rules === null) {
            $rules = ['required', 'file', 'max:12288'];
        }

        if (is_string($rules)) {
            $rules = explode('|', $rules);
        }

        foreach ((array) $rules as $rule) {
            if (is_string($rule) && preg_match('/^max:(\d+)$/', trim($rule), $m)) {
                return (int) $m[1] * 1024;
            }
        }

        return null;
    }

    /**
     * Parse php.ini shorthand ("2M", "512K", "1G"). Zero and negative values
     * mean "no limit" and come back as null.
     */
    public static function iniBytes(string $value): ?int
    {
        $value = trim($value);

        if ($value === '' || ! preg_match('/^(-?\d+)\s*([kmg])?$/i', $value, $m)) {
            return null;
        }

        $bytes = (int) $m[1];

        if ($bytes <= 0) {
            return null;
        }

        return $bytes * match (strtolower($m[2] ?? '')) {
            'k' => 1024,
            'm' => 1024 ** 2,
            'g' => 1024 ** 3,
            default => 1,
        };
    }

    private static function uploadsDirectToCloud(): bool
    {
        $disk = config('livewire.temporary_file_upload.disk') ?: config('filesystems.default');

        return config("filesystems.disks.{$disk}.driver") === 's3';
    }
}
