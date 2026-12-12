<?php

namespace ArtflowStudio\FileUploader\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The AI skill ships twice: under resources/boost for Laravel Boost, and under
 * skills/ at the repository root for installers that read it from GitHub.
 * They must never say different things.
 */
class SkillFilesTest extends TestCase
{
    private const NAME = 'af-uploader-development';

    #[Test]
    public function both_copies_of_the_skill_are_identical(): void
    {
        $root = dirname(__DIR__, 2);

        $boost = $this->read($root.'/resources/boost/skills/'.self::NAME.'/SKILL.md');
        $repository = $this->read($root.'/skills/'.self::NAME.'/SKILL.md');

        $this->assertSame($boost, $repository, 'Copy one SKILL.md over the other; they have drifted.');
    }

    #[Test]
    public function the_skill_declares_its_name_and_description(): void
    {
        $skill = $this->read(dirname(__DIR__, 2).'/skills/'.self::NAME.'/SKILL.md');

        $this->assertMatchesRegularExpression('/\A---\nname: '.self::NAME.'\ndescription: .+\n---\n/', $skill);
    }

    /** Line endings vary with git's autocrlf; the content is what matters. */
    private function read(string $path): string
    {
        $this->assertFileExists($path);

        return str_replace("\r\n", "\n", (string) file_get_contents($path));
    }
}
