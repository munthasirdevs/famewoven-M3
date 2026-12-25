<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class EnglishContentTest extends TestCase
{
    public function test_project_text_uses_the_english_alphabet(): void
    {
        $root = dirname(__DIR__, 2);
        $files = Finder::create()->files()->in(array_map(
            static fn (string $dir): string => $root.'/'.$dir,
            ['app', 'config', 'database', 'resources', 'public/js', 'routes', 'scripts', 'tests']
        ))->exclude(['vendor', 'node_modules'])->name('/\.(php|js|mjs|html|md|css)$/');

        $unexpected = [];
        foreach ($files as $file) {
            $text = html_entity_decode($file->getContents(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/(?!\p{Latin})\p{L}/u', $text) !== 0) {
                $unexpected[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $unexpected, 'Review non-Latin text in project files.');
    }
}
