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
            $source = $file->getContents();
            preg_match_all("/\\bt\\('((?:[^'\\\\]|\\\\.)+)'/", $source, $matches);
            // Label maps (const X_LABELS = { key: 'English' }) are translated through t() too.
            preg_match_all('/const [A-Z_]+_LABELS\b[^=]*=\s*\{([^}]*)\}/', $source, $maps);
            foreach ($maps[1] as $map) {
                preg_match_all("/:\\s*'((?:[^'\\\\]|\\\\.)+)'/", $map, $labels);
                array_push($matches[1], ...$labels[1]);
            }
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

        foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))] as $file) {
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
