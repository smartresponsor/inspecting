<?php

declare(strict_types=1);

namespace App\Inspecting\Reader;

/** Supplies bounded physical PHP source to independent quality analyzers. */
final class EnginePhpQualitySourceReader
{
    /** @return list<string> */
    public function paths(string $target): array
    {
        $reader = new EngineSourcePathReader();
        $paths = $reader->collect($target, $reader->existingRoots($target, ['src']), ['php'], true);
        if (count($paths) > 5000) {
            throw new \RuntimeException('PHP source inventory exceeds evidence budget.');
        }

        return array_column($paths, 'path');
    }

    /** Reads selected source without executing it. */
    public function read(string $target, string $path): string
    {
        $source = @file_get_contents($target . '/' . $path, false, null, 0, 4_194_305);
        if (false === $source || strlen($source) > 4_194_304) {
            throw new \RuntimeException('Unreadable or oversized PHP source: ' . $path);
        }

        return $source;
    }
}
