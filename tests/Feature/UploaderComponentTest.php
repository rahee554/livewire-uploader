<?php

namespace ArtflowStudio\FileUploader\Tests\Feature;

use ArtflowStudio\FileUploader\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\Test;

class UploaderComponentTest extends TestCase
{
    private function render(string $template, array $data = []): string
    {
        return Blade::render($template, $data);
    }

    /**
     * Js::from() serialises to JSON.parse('...') and escapes every double
     * quote as a unicode escape so the payload is safe inside an HTML
     * attribute. Undo that one substitution so assertions below can be written
     * against readable JSON.
     */
    private function config(string $html): string
    {
        $escapedQuote = '\\'.'u0022';

        return str_replace($escapedQuote, '"', $html);
    }

    #[Test]
    public function it_renders(): void
    {
        $html = $this->render('<x-af-uploader wire:model="photo" label="Pick a photo" />');

        $this->assertStringContainsString('af-uploader-wrapper', $html);
        $this->assertStringContainsString('af-dropzone', $html);
        $this->assertStringContainsString('Pick a photo', $html);
        $this->assertStringContainsString('type="file"', $html);
    }

    #[Test]
    public function two_instances_get_different_ids(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-af-uploader wire:model="photo" />
            <x-af-uploader wire:model="photo" />
        BLADE);

        preg_match_all('/wire:key="(af-[a-z0-9]+)"/', $html, $matches);

        $this->assertCount(2, $matches[1]);
        $this->assertNotSame($matches[1][0], $matches[1][1]);
    }

    #[Test]
    public function an_explicit_id_is_used_verbatim(): void
    {
        $html = $this->render('<x-af-uploader wire:model="photo" id="avatar" />');

        $this->assertStringContainsString('wire:key="af-avatar"', $html);
        $this->assertStringContainsString('id="af-avatar"', $html);
    }

    #[Test]
    public function options_are_serialised_into_x_data(): void
    {
        $html = $this->render('<x-af-uploader wire:model="photo" max-size="4" accept="image/png" />');

        $this->assertStringContainsString('afUploader(', $html);
        $this->assertStringContainsString('"maxSize":4', $this->config($html));
        $this->assertStringContainsString('"model":"photo"', $this->config($html));
        $this->assertStringContainsString('accept="image/png"', $html);
    }

    #[Test]
    public function auto_upload_false_is_serialised_as_false(): void
    {
        $html = $this->render('<x-af-uploader wire:model="photo" auto-upload="false" />');

        $this->assertStringContainsString('"autoUpload":false', $this->config($html));
    }

    #[Test]
    public function multiple_puts_the_attribute_on_the_input(): void
    {
        $html = $this->render('<x-af-uploader wire:model="files" multiple />');

        $this->assertMatchesRegularExpression('/<input[^>]*\smultiple[\s>]/s', $html);
        $this->assertStringContainsString('"multiple":true', $this->config($html));
    }

    #[Test]
    public function the_input_never_carries_a_wire_model(): void
    {
        // Livewire would bind the input itself and race the Alpine uploader.
        $html = $this->render('<x-af-uploader wire:model="photo" />');

        preg_match('/<input[^>]*type="file".*?>/s', $html, $input);

        $this->assertNotEmpty($input);
        $this->assertStringNotContainsString('wire:model', $input[0]);
    }

    #[Test]
    public function no_stale_data_attribute_channel_remains(): void
    {
        // The old build carried a parallel data-af-* config that drifted out
        // of sync with the Alpine options (AUDIT.md, HIGH-05).
        $html = $this->render('<x-af-uploader wire:model="photo" cropper ratio="16/9" target-size="500KB" />');

        $this->assertStringNotContainsString('data-af-', $html);
    }

    #[Test]
    public function the_variant_prop_selects_a_class(): void
    {
        $this->assertStringContainsString(
            'af-dz-circled',
            $this->render('<x-af-uploader wire:model="photo" variant="circled" />')
        );

        $this->assertStringContainsString(
            'af-dz-plain',
            $this->render('<x-af-uploader wire:model="photo" />')
        );
    }

    #[Test]
    public function dimensions_gain_a_pixel_unit_when_bare(): void
    {
        $html = $this->render('<x-af-uploader wire:model="photo" height="180" width="50%" />');

        $this->assertStringContainsString('height: 180px;', $html);
        $this->assertStringContainsString('width: 50%;', $html);
    }

    #[Test]
    public function it_renders_without_a_bound_model(): void
    {
        $html = $this->render('<x-af-uploader />');

        $this->assertStringContainsString('af-dropzone', $html);
        $this->assertStringNotContainsString('entangle', $html);
    }

    #[Test]
    public function the_assets_directive_emits_both_tags(): void
    {
        $html = Blade::render('@afUploaderAssets');

        $this->assertStringContainsString('vendor/af-uploader/css/uploader.css', $html);
        $this->assertStringContainsString('vendor/af-uploader/js/uploader.js', $html);
        $this->assertStringContainsString('type="module"', $html);
    }

    #[Test]
    public function existing_files_reach_the_config_and_the_sync_marker(): void
    {
        $html = $this->render(
            '<x-af-uploader wire:model="background" id="bg" :existing="$url" on-remove="deleteBackground" />',
            ['url' => 'https://cdn.example.com/bg.png'],
        );

        $config = $this->config($html);

        $this->assertStringContainsString('"existing":[{"url":', $config);
        $this->assertStringContainsString('cdn.example.com', $config);
        $this->assertStringContainsString('"onRemove":"deleteBackground"', $config);

        // The marker sits outside the wire:ignore root, so Livewire keeps it
        // current and the component can follow server-side changes.
        $this->assertMatchesRegularExpression('/data-uploader-sync="af-bg"\s+data-value="\[\{&quot;url&quot;/', $html);
        $this->assertStringContainsString('data-error=""', $html);
    }

    #[Test]
    public function a_replace_control_and_saved_badge_are_rendered(): void
    {
        $html = $this->render('<x-af-uploader wire:model="photo" replace-label="Change photo" />');

        $this->assertStringContainsString('af-replace-btn', $html);
        $this->assertStringContainsString('Change photo', $html);
        $this->assertStringContainsString('af-saved-chip', $html);
    }

    #[Test]
    public function the_fit_class_follows_the_option(): void
    {
        $this->assertStringContainsString('af-fit-contain', $this->render('<x-af-uploader wire:model="a" />'));
        $this->assertStringContainsString('af-fit-cover', $this->render('<x-af-uploader wire:model="b" fit="cover" />'));
        $this->assertStringContainsString('af-fit-cover', $this->render('<x-af-uploader wire:model="c" variant="circled" />'));
    }

    #[Test]
    public function the_full_screen_preview_is_on_by_default_and_can_be_turned_off(): void
    {
        $on = $this->render('<x-af-uploader wire:model="photo" />');

        $this->assertStringContainsString('"lightbox":true', $this->config($on));
        $this->assertStringContainsString('af-lightbox-on', $on);
        $this->assertStringContainsString('af-preview-btn', $on);

        $off = $this->render('<x-af-uploader wire:model="photo" lightbox="false" />');

        $this->assertStringContainsString('"lightbox":false', $this->config($off));
        $this->assertStringNotContainsString('af-lightbox-on', $off);
    }

    #[Test]
    public function the_box_takes_a_width_height_and_aspect_ratio(): void
    {
        $html = $this->render('<x-af-uploader wire:model="photo" width="320" aspect-ratio="4/3" />');

        $this->assertStringContainsString('style="width: 320px; max-width: 100%;"', $html);
        $this->assertMatchesRegularExpression('~class="af-dropzone[^"]*"\s+style="width: 320px; aspect-ratio: 1\.33333\d* / 1;"~', $html);

        $sized = $this->render('<x-af-uploader wire:model="photo" width="50%" height="200" />');

        $this->assertStringContainsString('style="width: 50%; height: 200px;"', $sized);
    }

    #[Test]
    public function a_saved_picture_can_be_cropped_again(): void
    {
        $html = $this->render('<x-af-uploader wire:model="photo" editable existing="/storage/photo.jpg" />');

        $this->assertStringContainsString('"editable":true', $this->config($html));
        $this->assertStringContainsString('af-crop-btn', $html);
        $this->assertStringContainsString('cropCurrent()', $html);
    }

    #[Test]
    public function the_full_screen_preview_default_comes_from_config(): void
    {
        config()->set('af-uploader.defaults.lightbox', false);

        $this->assertStringContainsString('"lightbox":false', $this->config($this->render('<x-af-uploader wire:model="photo" />')));
    }

    #[Test]
    public function server_limits_are_handed_to_the_browser(): void
    {
        config()->set('livewire.temporary_file_upload.rules', ['file', 'max:2048']);

        $config = $this->config($this->render('<x-af-uploader wire:model="photo" />'));

        $this->assertMatchesRegularExpression('/"serverLimits":\{"file":\d+/', $config);
    }
}
