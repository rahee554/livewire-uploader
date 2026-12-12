<?php

namespace ArtflowStudio\FileUploader\Livewire;

use ArtflowStudio\FileUploader\Concerns\WithUploader;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * A live exercise page for every uploader configuration.
 *
 * Reachable at /af-uploader/testbed in local and testing environments only —
 * see FileUploaderServiceProvider::registerTestbed(). It is the page the
 * browser tests drive, and it doubles as a manual smoke check.
 *
 * Every panel exposes its state in a [data-testid] element so assertions can
 * read the server-side truth rather than scraping the UI.
 */
class UploaderTestbed extends Component
{
    use WithUploader;

    /** Every single-file property, in the order the page lays them out. */
    private const SINGLE_PROPERTIES = [
        'simple', 'manual', 'cropped', 'avatar', 'document',
        'inline', 'squared', 'rect', 'tiny', 'shrink',
        'videoOnly', 'sized', 'percent', 'both',
    ];

    /** Every multi-file property. */
    private const ARRAY_PROPERTIES = ['gallery', 'imagesOnly', 'manyFiles'];

    public $simple;

    public $manual;

    public $cropped;

    public $avatar;

    public $document;

    public $inline;

    public $squared;

    public $rect;

    public $tiny;

    public $shrink;

    public $videoOnly;

    public $sized;

    public $percent;

    public $both;

    /** @var array<int, mixed> */
    public array $imagesOnly = [];

    /** @var array<int, mixed> */
    public array $manyFiles = [];

    /** @var array<int, mixed> */
    public array $gallery = [];

    /** @var array<int, mixed> */
    public array $loopFiles = [null, null, null];

    /** A replacement for the saved cover, while one is being picked. */
    public $cover;

    /** Same saved cover, shown in a fixed-height box with no remove. */
    public $coverReplaceOnly;

    /** The "Switches and box shape" panel. */
    public $shapeWide;

    public $shapeSquare;

    public $locked;

    /** The saved cover: what the page would read off a model. */
    public ?string $savedCover = null;

    /** @var array<int, mixed> */
    public array $album = [];

    /** @var list<string> */
    public array $savedAlbum = [];

    /** Bumped to force a re-render, so ids can be checked for stability. */
    public int $renders = 0;

    /** @var list<string> */
    public array $saved = [];

    /** @var list<string> */
    public array $errors = [];

    public function mount(): void
    {
        $this->savedCover = self::placeholder('Certificate background', 1600, 1130, '#0f766e');
        $this->savedAlbum = [
            self::placeholder('Saved 1', 800, 800, '#7c3aed'),
            self::placeholder('Saved 2', 800, 800, '#db2777'),
        ];
    }

    /** Store the replacement and make it the saved cover. */
    public function saveCover(): void
    {
        if (! $this->cover) {
            return;
        }

        // A disk-relative path, as a model column would hold it. The
        // uploader resolves it to a URL itself.
        $this->savedCover = $this->storeUpload($this->cover, 'testbed');
        $this->cover = null;
    }

    /** Called by the uploader's on-remove with the value it was given. */
    public function removeSavedCover(string $value): void
    {
        if ($value === $this->savedCover) {
            $this->savedCover = null;
        }
    }

    /*
     * Server-side simulations: change what the page passes as existing, or
     * the bound property, without touching the uploader, so its sync with
     * Livewire can be watched.
     */

    public function simulateSwapSavedCover(): void
    {
        $palette = ['#b45309', '#1d4ed8', '#be123c', '#15803d', '#6d28d9'];

        $this->savedCover = self::placeholder(
            'Changed on the server',
            1600,
            900,
            $palette[array_rand($palette)],
        );
    }

    public function simulateClearSavedCover(): void
    {
        $this->savedCover = null;
    }

    public function simulateRestoreSavedCover(): void
    {
        $this->savedCover = self::placeholder('Certificate background', 1600, 1130, '#0f766e');
    }

    public function simulateDropPendingCover(): void
    {
        if ($this->cover) {
            $this->discardUpload('cover');
        }
    }

    public function saveAlbum(): void
    {
        [$stored] = $this->storeUploads($this->album, 'testbed');

        $this->savedAlbum = [...$this->savedAlbum, ...$stored];

        $this->album = [];
    }

    public function removeFromAlbum(string $value): void
    {
        $this->savedAlbum = array_values(array_filter($this->savedAlbum, fn (string $item) => $item !== $value));
    }

    /** A self-contained stand-in image, so the page needs no fixtures. */
    private static function placeholder(string $text, int $width, int $height, string $colour): string
    {
        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d">'
            .'<rect width="100%%" height="100%%" fill="#f8fafc"/>'
            .'<rect x="24" y="24" width="%3$d" height="%4$d" fill="none" stroke="%5$s" stroke-width="18"/>'
            .'<text x="50%%" y="50%%" font-family="Georgia,serif" font-size="%6$d" fill="%5$s" text-anchor="middle" dominant-baseline="middle">%7$s</text>'
            .'</svg>',
            $width,
            $height,
            $width - 48,
            $height - 48,
            $colour,
            (int) round($width / 14),
            e($text),
        );

        return 'data:image/svg+xml;charset=utf-8,'.rawurlencode($svg);
    }

    public function rerender(): void
    {
        $this->renders++;
    }

    public function save(): void
    {
        $this->saved = [];
        $this->errors = [];

        foreach (self::SINGLE_PROPERTIES as $property) {
            if (! $this->{$property}) {
                continue;
            }

            try {
                $this->saved[] = $this->storeUpload($this->{$property}, 'testbed');
            } catch (\Throwable $e) {
                $this->errors[] = $e->getMessage();
            }
        }

        foreach (self::ARRAY_PROPERTIES as $property) {
            if ($this->{$property} === []) {
                continue;
            }

            [$stored, $rejected] = $this->storeUploads($this->{$property}, 'testbed');

            $this->saved = [...$this->saved, ...$stored];
            $this->errors = [...$this->errors, ...$rejected];
        }
    }

    public function reset_all(): void
    {
        foreach (self::SINGLE_PROPERTIES as $property) {
            $this->discardUpload($property);
        }

        foreach (self::ARRAY_PROPERTIES as $property) {
            $this->discardUpload($property);
        }

        $this->saved = [];
        $this->errors = [];
    }

    /** Reported back to the page so tests can assert on the bound state. */
    public function getStateProperty(): array
    {
        $state = [
            'gallery' => count($this->gallery),
            'imagesOnly' => count($this->imagesOnly),
            'manyFiles' => count($this->manyFiles),
        ];

        foreach (self::SINGLE_PROPERTIES as $property) {
            $state[$property] = $this->describe($this->{$property});
        }

        return $state;
    }

    private function describe(mixed $value): string
    {
        if ($value === null) {
            return 'empty';
        }

        return method_exists($value, 'getClientOriginalName')
            ? $value->getClientOriginalName()
            : 'set';
    }

    public function render(): View
    {
        return view('af-uploader::testbed.page')
            ->layout('af-uploader::testbed.layout');
    }
}
