<?php

namespace ArtflowStudio\FileUploader\Tests\Unit;

use ArtflowStudio\FileUploader\Support\ServerLimits;
use ArtflowStudio\FileUploader\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ServerLimitsTest extends TestCase
{
    #[Test]
    #[DataProvider('iniValues')]
    public function php_ini_shorthand_is_parsed(string $value, ?int $expected): void
    {
        $this->assertSame($expected, ServerLimits::iniBytes($value));
    }

    public static function iniValues(): array
    {
        return [
            'megabytes' => ['2M', 2 * 1024 * 1024],
            'kilobytes' => ['512K', 512 * 1024],
            'gigabytes' => ['1G', 1024 ** 3],
            'bytes' => ['1000', 1000],
            'unlimited' => ['0', null],
            'negative' => ['-1', null],
            'garbage' => ['lots', null],
        ];
    }

    #[Test]
    public function livewire_defaults_to_twelve_megabytes(): void
    {
        config()->set('livewire.temporary_file_upload.rules', null);

        $this->assertSame(12288 * 1024, ServerLimits::livewireMax());
    }

    #[Test]
    public function livewire_rules_are_read_as_a_string_or_an_array(): void
    {
        config()->set('livewire.temporary_file_upload.rules', 'required|file|max:4096');
        $this->assertSame(4096 * 1024, ServerLimits::livewireMax());

        config()->set('livewire.temporary_file_upload.rules', ['file', 'max:100']);
        $this->assertSame(100 * 1024, ServerLimits::livewireMax());

        config()->set('livewire.temporary_file_upload.rules', ['file']);
        $this->assertNull(ServerLimits::livewireMax());
    }

    #[Test]
    public function the_tightest_per_file_limit_wins_and_names_its_source(): void
    {
        config()->set('livewire.temporary_file_upload.rules', ['file', 'max:1']);

        $limits = ServerLimits::resolve();

        // 1 KB from Livewire is tighter than any php.ini a test runs under.
        $this->assertSame(1024, $limits['file']);
        $this->assertSame('livewire', $limits['fileSource']);
    }
}
