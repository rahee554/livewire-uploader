<?php

namespace ArtflowStudio\FileUploader\Console;

use ArtflowStudio\FileUploader\FileUploaderServiceProvider as Provider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use SplFileInfo;

/**
 * Copies the packaged CSS and the built JS into public/vendor/af-uploader.
 *
 * It always overwrites. Skipping files that "looked" current is how a stale
 * controller came to be served beside a newer view, so the comparison is only
 * used to warn about what was out of date before the copy.
 */
class PublishAssetsCommand extends Command
{
    protected $signature = 'af-uploader:publish
                            {--force : Accepted for compatibility; assets are always overwritten}';

    protected $description = 'Publish the AF Uploader CSS and JS into public/vendor/af-uploader';

    public function handle(): int
    {
        $expected = [];

        foreach (Provider::publishableAssets() as $source => $target) {
            $expected += $this->collect($source, basename($target));
        }

        if ($expected === []) {
            $this->components->error('No packaged assets found under '.Provider::packagedAssetPath().'.');

            return self::FAILURE;
        }

        $target = public_path(Provider::ASSET_PATH);

        if ($this->linkedToSource($target)) {
            $this->components->warn(Provider::ASSET_PATH.' is linked to the package itself; nothing to copy. Use `npm run watch -- --copy-to=...` instead of links.');

            return self::SUCCESS;
        }

        [$missing, $outdated] = $this->compare($expected, $target);

        if ($outdated !== []) {
            $this->components->warn(sprintf(
                '%s differed from the installed package (%d outdated, %d missing). Browsers may have been served the old files.',
                Provider::ASSET_PATH,
                count($outdated),
                count($missing),
            ));

            foreach ($outdated as $file) {
                $this->components->twoColumnDetail($file, 'outdated');
            }
        }

        File::ensureDirectoryExists($target);

        foreach ($expected as $relative => $absolute) {
            $destination = $target.'/'.$relative;

            File::ensureDirectoryExists(dirname($destination));
            File::copy($absolute, $destination);
        }

        $this->reportOrphans($target, array_keys($expected));

        $this->components->info(sprintf('Published %d file(s) to %s.', count($expected), Provider::ASSET_PATH));

        return self::SUCCESS;
    }

    /**
     * Whether the published folder (or one of its css / js folders) is a
     * link back into the package. Copying would then write each file onto
     * itself, which truncates it.
     */
    private function linkedToSource(string $target): bool
    {
        $sources = array_filter([
            realpath(Provider::packagedAssetPath().'/dist'),
            realpath(Provider::packagedAssetPath().'/resources'),
        ]);

        foreach ([$target, $target.'/css', $target.'/js'] as $path) {
            $real = realpath($path);

            foreach ($real === false ? [] : $sources as $source) {
                if ($real === $source || str_starts_with($real, $source.DIRECTORY_SEPARATOR)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $expected
     * @return array{0: list<string>, 1: list<string>} [missing, outdated]
     */
    private function compare(array $expected, string $target): array
    {
        $missing = [];
        $outdated = [];

        foreach ($expected as $relative => $absolute) {
            $published = $target.'/'.$relative;

            if (! is_file($published)) {
                $missing[] = $relative;
            } elseif (md5_file($absolute) !== md5_file($published)) {
                $outdated[] = $relative;
            }
        }

        return [$missing, $outdated];
    }

    /**
     * @return array<string, string> relative path => absolute source path
     */
    private function collect(string $directory, string $prefix): array
    {
        if (! File::isDirectory($directory)) {
            return [];
        }

        $files = [];

        /** @var SplFileInfo $file */
        foreach (File::allFiles($directory) as $file) {
            $relative = $prefix.'/'.str_replace('\\', '/', $file->getRelativePathname());
            $files[$relative] = $file->getPathname();
        }

        return $files;
    }

    /**
     * Files in the published folder the package no longer ships.
     *
     * Reported, not deleted. Older chunks are summarised rather than listed:
     * they are unreferenced by the new entry, but a page opened before the
     * deploy may still lazy-load one, so they are safe to keep for a while.
     *
     * @param  list<string>  $expected
     */
    private function reportOrphans(string $target, array $expected): void
    {
        $orphans = [];
        $oldChunks = 0;

        /** @var SplFileInfo $file */
        foreach (File::allFiles($target) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());

            if (in_array($relative, $expected, true)) {
                continue;
            }

            if (str_starts_with($relative, 'js/chunks/')) {
                $oldChunks++;
            } else {
                $orphans[] = Provider::ASSET_PATH.'/'.$relative;
            }
        }

        if ($orphans !== []) {
            $this->newLine();
            $this->components->warn('These files are no longer part of the package and can be deleted:');
            $this->components->bulletList($orphans);
        }

        if ($oldChunks > 0) {
            $this->components->info("{$oldChunks} chunk(s) from an earlier release kept in js/chunks for pages opened before this deploy; delete them whenever you like.");
        }
    }
}
