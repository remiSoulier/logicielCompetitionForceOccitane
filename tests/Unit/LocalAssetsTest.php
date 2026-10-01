<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The competition hall may have no Internet access: fonts and styles must be
 * served by the application itself.
 */
class LocalAssetsTest extends TestCase
{
    private const REMOTE_HOSTS = ['fonts.googleapis.com', 'fonts.gstatic.com', 'fonts.bunny.net'];

    public function test_no_font_is_loaded_from_the_internet(): void
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge(
            [$root.'/resources/css/app.css'],
            glob($root.'/resources/views/**/*.blade.php') ?: [],
            glob($root.'/resources/views/*/*/*.blade.php') ?: [],
        );

        foreach ($files as $file) {
            $content = file_get_contents($file);

            foreach (self::REMOTE_HOSTS as $host) {
                $this->assertStringNotContainsString($host, $content, basename($file)." charge une police depuis {$host}.");
            }
        }

        $this->assertStringContainsString('@fontsource/anton', file_get_contents($root.'/resources/css/app.css'));
    }
}
