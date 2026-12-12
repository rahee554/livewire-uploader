<?php

namespace ArtflowStudio\FileUploader\Tests\Unit;

use ArtflowStudio\FileUploader\Support\Options;
use ArtflowStudio\FileUploader\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

class ExistingFilesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.url', 'http://app.test');
        $app['config']->set('filesystems.disks.public.url', 'http://app.test/storage');
    }

    #[Test]
    public function nothing_given_means_no_existing_files(): void
    {
        $this->assertSame([], Options::existing(null));
        $this->assertSame([], Options::existing(''));
        $this->assertSame([], Options::existing([]));
    }

    #[Test]
    public function an_absolute_url_passes_through_and_names_itself(): void
    {
        $entries = Options::existing('https://cdn.example.com/certs/background%20v2.png');

        $this->assertSame('https://cdn.example.com/certs/background%20v2.png', $entries[0]['url']);
        $this->assertSame('background v2.png', $entries[0]['name']);
    }

    #[Test]
    public function a_disk_path_resolves_to_a_root_relative_url_and_keeps_its_value(): void
    {
        // APP_URL often names a different port than the one serving the page
        // in local development, so same-host URLs come out root-relative.
        $entries = Options::existing('certificates/bg.jpg');

        $this->assertSame('/storage/certificates/bg.jpg', $entries[0]['url']);
        $this->assertSame('certificates/bg.jpg', $entries[0]['value']);
        $this->assertSame('bg.jpg', $entries[0]['name']);
    }

    #[Test]
    public function descriptors_and_lists_are_accepted(): void
    {
        $entries = Options::existing([
            ['path' => 'a.png', 'name' => 'Front', 'size' => '1.2 MB'],
            'https://cdn.example.com/b.png',
            ['nothing' => 'usable'],
        ]);

        $this->assertCount(2, $entries);
        $this->assertSame('Front', $entries[0]['name']);
        $this->assertSame('1.2 MB', $entries[0]['size']);
        $this->assertSame('a.png', $entries[0]['value']);
        $this->assertSame('b.png', $entries[1]['name']);
    }

    #[Test]
    public function a_single_descriptor_is_not_mistaken_for_a_list(): void
    {
        $entries = Options::existing(['url' => 'https://cdn.example.com/x.png', 'name' => 'X']);

        $this->assertCount(1, $entries);
        $this->assertSame('X', $entries[0]['name']);
    }

    #[Test]
    public function inline_data_gets_a_readable_name(): void
    {
        $entries = Options::existing('data:image/svg+xml;charset=utf-8,%3Csvg%2F%3E');

        $this->assertSame('Saved file', $entries[0]['name']);
    }

    #[Test]
    public function on_remove_accepts_only_a_method_name(): void
    {
        $this->assertSame('deleteBackground', Options::build('af-1', 'bg', ['onRemove' => 'deleteBackground'])['onRemove']);
        $this->assertNull(Options::build('af-1', 'bg', ['onRemove' => 'alert(1)'])['onRemove']);
        $this->assertNull(Options::build('af-1', 'bg', [])['onRemove']);
    }

    #[Test]
    public function previews_contain_by_default_but_round_shapes_cover(): void
    {
        $this->assertSame('contain', Options::build('af-1', 'bg', [])['fit']);
        $this->assertSame('cover', Options::build('af-1', 'bg', ['variant' => 'circled'])['fit']);
        $this->assertSame('cover', Options::build('af-1', 'bg', ['isCircle' => true])['fit']);
        $this->assertSame('cover', Options::build('af-1', 'bg', ['fit' => 'cover'])['fit']);
    }

    #[Test]
    public function auto_height_only_applies_to_an_unsized_plain_box(): void
    {
        $this->assertTrue(Options::build('af-1', 'bg', [])['autoHeight']);
        $this->assertFalse(Options::build('af-1', 'bg', ['height' => 200])['autoHeight']);
        $this->assertFalse(Options::build('af-1', 'bg', ['variant' => 'squared'])['autoHeight']);
        $this->assertFalse(Options::build('af-1', 'bg', ['autoHeight' => 'false'])['autoHeight']);
    }
}
