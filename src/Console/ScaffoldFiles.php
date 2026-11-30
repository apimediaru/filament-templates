<?php

namespace ApiMedia\Templates\Console;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Throwable;

final class ScaffoldFiles
{
    public function __construct(private Filesystem $files) {}

    /** @param array<string, string> $replacements */
    public function render(string $stub, array $replacements): string
    {
        return strtr($this->files->get(__DIR__."/stubs/{$stub}.stub"), $replacements);
    }

    /** @param array<string, string> $contents */
    public function write(array $contents): void
    {
        foreach (array_keys($contents) as $path) {
            if (file_exists($path) || is_link($path)) {
                throw new RuntimeException("File already exists [{$path}].");
            }
        }

        $created = [];
        try {
            foreach ($contents as $path => $content) {
                $this->files->ensureDirectoryExists(dirname($path));
                $stream = @fopen($path, 'xb');
                if ($stream === false) {
                    throw new RuntimeException("Unable to create [{$path}].");
                }

                $created[] = $path;
                $bytes = @fwrite($stream, $content);
                fclose($stream);
                if ($bytes !== strlen($content)) {
                    throw new RuntimeException("Unable to write [{$path}].");
                }
            }
        } catch (Throwable $exception) {
            $this->files->delete($created);

            throw $exception;
        }
    }
}
