<?php

namespace ArtflowStudio\FileUploader;

use ArtflowStudio\FileUploader\Console\InstallCommand;
use ArtflowStudio\FileUploader\Console\PublishAssetsCommand;
use ArtflowStudio\FileUploader\Livewire\UploaderTestbed;
use ArtflowStudio\FileUploader\Support\InstanceIdHook;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Js;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class FileUploaderServiceProvider extends ServiceProvider
{
    public const VIEW_NAMESPACE = 'af-uploader';

    /** Where published assets land under public/. */
    public const ASSET_PATH = 'vendor/af-uploader';

    /** Package release; kept equal to composer.json's "version" by a test. */
    public const VERSION = '0.5.1';

    /**
     * The contract between the Blade view and uploader.js — which getters and
     * methods the markup calls. Must equal CLIENT_API in resources/js/uploader.js;
     * bump both when that contract changes.
     */
    public const CLIENT_API = 2;

    /** @var array<string, array{0: int, 1: string}> path => [mtime, hash] */
    private static array $hashes = [];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/uploader.php', 'af-uploader');

        // Restarts the per-component id counters on every render so instance
        // ids reproduce exactly. See Support/InstanceIdHook.
        Livewire::componentHook(InstanceIdHook::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', self::VIEW_NAMESPACE);

        Blade::component(self::VIEW_NAMESPACE.'::components.uploader', 'af-uploader');

        Blade::directive(
            'afUploaderAssets',
            fn () => '<?php echo \\'.self::class.'::assetTags(); ?>'
        );

        $this->registerPublishing();
        $this->registerTestbed();

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                PublishAssetsCommand::class,
            ]);
        }
    }

    /**
     * Markup emitted by the @afUploaderAssets directive.
     *
     * Both files carry ?id=<hash of their contents>. uploader.js is a bundle
     * whose only imports are chunks named by their own content hash, so this
     * one query versions the whole module graph: an upgrade changes every URL
     * that changed, and no browser or CDN cache needs purging.
     */
    public static function assetTags(): string
    {
        return sprintf(
            '<link rel="stylesheet" href="%s">'."\n".'<script type="module" src="%s"></script>',
            e(self::assetUrl('css/uploader.css')),
            e(self::assetUrl('js/uploader.js')),
        );
    }

    public static function assetUrl(string $file): string
    {
        $relative = self::ASSET_PATH.'/'.ltrim($file, '/');

        return asset($relative).'?id='.self::assetVersion(public_path($relative));
    }

    /**
     * A short hash of the file's contents, or the package version when the
     * file has not been published (the URL is still versioned, and changes
     * with the release).
     *
     * A content hash rather than the mtime: deploys that copy files keep or
     * reset mtimes unpredictably, and identical bytes should share a URL.
     * Hashed once per mtime, so a long-lived worker notices a republish.
     */
    public static function assetVersion(string $absolute): string
    {
        if (! is_file($absolute)) {
            return self::VERSION;
        }

        $mtime = (int) filemtime($absolute);

        if (! isset(self::$hashes[$absolute]) || self::$hashes[$absolute][0] !== $mtime) {
            self::$hashes[$absolute] = [$mtime, substr((string) md5_file($absolute), 0, 12)];
        }

        return self::$hashes[$absolute][1];
    }

    /**
     * The x-data expression for an uploader root.
     *
     * Checks the client API uploader.js announced before calling into it. When
     * the script is missing or from another release, a self-contained stand-in
     * runs instead: one console message, a short notice in place of the field,
     * and Alpine kept out of the markup — rather than an error for every
     * getter the loaded controller lacks.
     *
     * @param  array<string, mixed>  $config
     */
    public static function alpineData(array $config, ?string $entangle = null): string
    {
        $call = 'afUploader('.Js::from($config).($entangle ? ', '.$entangle : '').')';

        $message = 'af-uploader: stale assets, republish and clear cache. This view needs client API '.self::CLIENT_API
            .', but the loaded uploader.js reports \' + (window.afUploaderApi ?? \'none (missing, or older than 0.5.1)\') + \'.'
            .' Check that @afUploaderAssets is in the layout, run php artisan af-uploader:publish, then reload.';

        // Alpine queues the subtree's directives before x-data runs, so the
        // markup is evaluated whatever init() does. The stand-in claims every
        // name and answers with an inert value, so nothing is "not defined".
        // Mirrors staleUploader() in resources/js/uploader.js.
        $inert = "new Proxy(function () {}, { get: (t, k) => k === Symbol.toPrimitive ? () => '' : k === Symbol.iterator ? [][Symbol.iterator].bind([]) : window.afUploaderInert, apply: () => window.afUploaderInert, set: () => true })";

        // The markup is hidden, never removed: a detached child loses the
        // scope above it and Alpine would report its names after all.
        $init = 'init() { const el = this.$el; setTimeout(() => {'
            ." for (const child of el.children) child.style.setProperty('display', 'none', 'important');"
            ." const note = document.createElement('p'); note.className = 'af-stale-notice';"
            ." note.textContent = 'The file uploader could not start. Reload the page; if this keeps happening, let the site administrator know.';"
            ." el.prepend(note); el.removeAttribute('x-cloak'); });"
            ." if (window.afUploaderStaleWarned) return; window.afUploaderStaleWarned = true; console.error('{$message}'); }";

        // String keys only: answering Symbol.unscopables would make Alpine's
        // `with (scope)` skip the stand-in for every name.
        $fallback = "new Proxy({ {$init} }, { has: (t, k) => typeof k === 'string',"
            ." get: (t, k) => typeof k !== 'string' || k in t ? t[k] : (window.afUploaderInert ??= {$inert}) })";

        return 'window.afUploaderApi === '.self::CLIENT_API." ? {$call} : {$fallback}";
    }

    /**
     * Packaged asset directories => where they are published.
     *
     * Both come from dist/, the build output: the JS bundle (never the
     * unbundled resources/js modules, which are what let stale modules be
     * cached) and a copy of resources/css/uploader.css.
     *
     * @return array<string, string>
     */
    public static function publishableAssets(): array
    {
        return [
            self::packagedAssetPath('css') => public_path(self::ASSET_PATH.'/css'),
            self::packagedAssetPath('js') => public_path(self::ASSET_PATH.'/js'),
        ];
    }

    /**
     * Absolute path inside the package's built assets (dist/), or the
     * package root when called without an argument.
     */
    public static function packagedAssetPath(string $file = ''): string
    {
        $root = dirname(__DIR__);
        $file = ltrim($file, '/');

        return $file === '' ? $root : $root.'/dist/'.$file;
    }

    /**
     * The exercise page at /af-uploader/testbed.
     *
     * Off unless af-uploader.testbed.enabled says otherwise, and that defaults
     * to local and testing only — a demo route reachable in production is how
     * the previous build shipped its test components to consumers.
     */
    private function registerTestbed(): void
    {
        $enabled = config('af-uploader.testbed.enabled');

        if ($enabled === null) {
            $enabled = $this->app->environment('local', 'testing');
        }

        if (! $enabled) {
            return;
        }

        Livewire::component('af-uploader-testbed', UploaderTestbed::class);

        $path = (string) config('af-uploader.testbed.path', 'af-uploader/testbed');

        Route::middleware('web')
            ->get($path, UploaderTestbed::class)
            ->name('af-uploader.testbed');
    }

    private function registerPublishing(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/uploader.php' => config_path('af-uploader.php'),
        ], 'af-uploader-config');

        // Also under Laravel's own "laravel-assets" tag: new applications run
        // `vendor:publish --tag=laravel-assets --force` on every composer
        // update, so the published copy follows the installed release.
        $this->publishes(self::publishableAssets(), ['af-uploader-assets', 'laravel-assets']);

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/af-uploader'),
        ], 'af-uploader-views');
    }
}
