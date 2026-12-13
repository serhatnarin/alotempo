<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Every user-facing string exists in Turkish (rulebook 10). */
final class TranslationParityTest extends TestCase
{
    public function test_every_interface_string_has_a_turkish_translation(): void
    {
        /** @var array<string, string> $turkish */
        $turkish = File::json(lang_path('tr.json'));
        $missing = [];

        foreach (File::allFiles(resource_path('js')) as $file) {
            preg_match_all("/\\bt\\('((?:[^'\\\\]|\\\\.)+)'/", $file->getContents(), $matches);
            foreach ($matches[1] as $key) {
                if (! array_key_exists($key, $turkish)) {
                    $missing[] = "{$key} ({$file->getRelativePathname()})";
                }
            }
        }

        $this->assertSame([], $missing, 'Strings without a Turkish translation');
    }

    public function test_every_server_string_has_a_turkish_translation(): void
    {
        /** @var array<string, string> $turkish */
        $turkish = File::json(lang_path('tr.json'));
        $missing = [];

        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all("/\\b__\\('((?:[^'\\\\]|\\\\.)+)'/", $file->getContents(), $matches);
            foreach ($matches[1] as $key) {
                // Keys with a dot and no space are entries of lang/*/*.php files.
                if (! str_contains($key, ' ') && str_contains($key, '.')) {
                    continue;
                }
                if (! array_key_exists($key, $turkish)) {
                    $missing[] = "{$key} ({$file->getRelativePathname()})";
                }
            }
        }

        $this->assertSame([], $missing, 'Server strings without a Turkish translation');
    }

    public function test_every_server_message_file_has_a_turkish_counterpart(): void
    {
        foreach (['auth', 'passwords'] as $group) {
            /** @var array<string, string> $english */
            $english = require lang_path("en/{$group}.php");
            /** @var array<string, string> $turkish */
            $turkish = require lang_path("tr/{$group}.php");

            $this->assertSame(array_keys($english), array_keys($turkish), "lang/tr/{$group}.php is missing keys");
        }
    }
}
