<?php

namespace ArtflowStudio\FileUploader\Tests\Feature;

use ArtflowStudio\FileUploader\FileUploaderServiceProvider as Provider;
use ArtflowStudio\FileUploader\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Every URL the browser fetches for the uploader must change when its
 * contents change. Before 0.5.1 only uploader.js was versioned and the
 * modules it imported were cached independently, so a new view ran against
 * an old controller.
 */
class AssetVersioningTest extends TestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(public_path(Provider::ASSET_PATH));

        parent::tearDown();
    }

    #[Test]
    public function no_module_url_in_the_published_graph_is_unversioned(): void
    {
        $this->artisan('af-uploader:publish')->assertSuccessful();

        $tags = Blade::render('@afUploaderAssets');

        $this->assertMatchesRegularExpression('~<link rel="stylesheet" href="[^"]+/css/uploader\.css\?id=[0-9a-f]{12}">~', $tags);
        $this->assertSame(1, preg_match('~<script type="module" src="([^"]+)"></script>~', $tags, $match));

        $entry = html_entity_decode($match[1]);
        $this->assertMatchesRegularExpression('~/js/uploader\.js\?id=[0-9a-f]{12}$~', $entry);

        $base = public_path(Provider::ASSET_PATH.'/js');
        $visited = [];
        $queue = ['uploader.js'];

        while ($queue !== []) {
            $file = array_shift($queue);

            if (isset($visited[$file])) {
                continue;
            }

            $visited[$file] = true;
            $path = $base.'/'.$file;

            $this->assertFileExists($path, "{$file} is imported but was not published.");

            foreach ($this->importsOf((string) file_get_contents($path)) as $specifier) {
                $this->assertStringStartsWith('./', $specifier, "{$file} imports a bare specifier: {$specifier}");

                $target = $this->resolve(dirname($file), $specifier);

                $this->assertMatchesRegularExpression(
                    '~(^|/)chunks/[\w.]+-[A-Z0-9]{8}\.js$~',
                    $target,
                    "{$file} imports {$specifier}, whose URL carries no version."
                );

                $queue[] = $target;
            }
        }

        // From 0.5.2 the whole client is one file, so the walk ends at the
        // entry. Should a chunk ever come back, the walk above versions it.
        $this->assertSame(['uploader.js'], array_keys($visited), 'The client should build to a single uploader.js.');

        $published = collect(File::allFiles($base))
            ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
            ->sort()->values()->all();

        $this->assertSame($published, collect(array_keys($visited))->sort()->values()->all());
    }

    #[Test]
    public function the_entry_version_follows_its_contents(): void
    {
        $this->artisan('af-uploader:publish')->assertSuccessful();

        $path = public_path(Provider::ASSET_PATH.'/js/uploader.js');
        $before = Provider::assetUrl('js/uploader.js');

        file_put_contents($path, file_get_contents($path)."\n// changed\n");
        touch($path, time() + 5);
        clearstatcache();

        $this->assertNotSame($before, Provider::assetUrl('js/uploader.js'));
    }

    #[Test]
    public function unpublished_assets_are_still_versioned_by_release(): void
    {
        $this->assertStringEndsWith('/js/uploader.js?id='.Provider::VERSION, Provider::assetUrl('js/uploader.js'));
    }

    #[Test]
    public function publishing_always_overwrites_and_warns_about_a_stale_copy(): void
    {
        $this->artisan('af-uploader:publish')->assertSuccessful();

        $published = public_path(Provider::ASSET_PATH.'/js/uploader.js');
        file_put_contents($published, '// stale');

        $this->artisan('af-uploader:publish')
            ->expectsOutputToContain('differed from the installed package')
            ->assertSuccessful();

        $this->assertFileEquals(Provider::packagedAssetPath('js/uploader.js'), $published);
    }

    #[Test]
    public function assets_publish_with_laravels_own_asset_tag(): void
    {
        $paths = ServiceProvider::pathsToPublish(Provider::class, 'laravel-assets');

        $this->assertSame(Provider::publishableAssets(), $paths);
        $this->assertStringEndsWith('dist/js', str_replace('\\', '/', array_keys($paths)[1]));
    }

    #[Test]
    public function the_release_and_client_api_agree_everywhere(): void
    {
        $composer = json_decode((string) file_get_contents(Provider::packagedAssetPath().'/composer.json'), true);

        $this->assertSame($composer['version'], Provider::VERSION);

        foreach (['resources/js/uploader.js', 'dist/js/uploader.js'] as $script) {
            $source = (string) file_get_contents(Provider::packagedAssetPath().'/'.$script);

            $this->assertMatchesRegularExpression(
                '~CLIENT_API\s*=\s*'.Provider::CLIENT_API.'\b~',
                $source,
                "{$script} does not declare client API ".Provider::CLIENT_API.' (rebuild with npm run build).'
            );
        }
    }

    #[Test]
    public function the_view_checks_the_loaded_script_before_calling_it(): void
    {
        $html = Blade::render('<x-af-uploader />');
        $html = html_entity_decode($html, ENT_QUOTES);

        $this->assertStringContainsString('window.afUploaderApi === '.Provider::CLIENT_API.' ? afUploader(', $html);
        $this->assertStringContainsString('af-uploader: stale assets, republish and clear cache', $html);
        // Js::from() writes every double quote as a " escape.
        $this->assertStringContainsString('"api":'.Provider::CLIENT_API, str_replace('\\'.'u0022', '"', $html));
    }

    /**
     * Static (`from"./x.js"`) and dynamic (`import("./x.js")`) specifiers.
     *
     * @return list<string>
     */
    private function importsOf(string $source): array
    {
        preg_match_all('~(?:\bfrom\s*|\bimport\s*\(\s*|\bimport\s*)["\']([^"\']+\.js)["\']~', $source, $matches);

        return array_values(array_unique($matches[1]));
    }

    private function resolve(string $directory, string $specifier): string
    {
        $parts = $directory === '.' ? [] : explode('/', $directory);

        foreach (explode('/', $specifier) as $segment) {
            if ($segment === '..') {
                array_pop($parts);
            } elseif ($segment !== '.' && $segment !== '') {
                $parts[] = $segment;
            }
        }

        return implode('/', $parts);
    }
}
