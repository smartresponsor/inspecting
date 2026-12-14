<?php

declare(strict_types=1);

namespace App\Inspecting\Reader;

use App\Inspecting\Exception\EngineAnalyzerUnavailable;

/**
 * Reads explicitly declared internal boundary roots; never infers them from source names.
 */
final class EngineTypedBoundaryScopeReader
{
    /**
     * Resolves one language's repository-relative roots from Inspecting configuration.
     *
     * @return list<string>
     */
    public function roots(string $target, string $language): array
    {
        $target = realpath($target) ?: throw new \InvalidArgumentException('Inspection target does not exist.');
        $path = $target . '/.inspecting-typed-boundary.json';
        if (is_link($path)) {
            throw new \RuntimeException('Aliased typed-boundary configuration.');
        }
        if (!file_exists($path)) {
            throw new EngineAnalyzerUnavailable('No typed-boundary scope configured.');
        }
        $contents = @file_get_contents($path, false, null, 0, 65537);
        if (false === $contents || strlen($contents) > 65536) {
            throw new \RuntimeException('Unreadable or oversized typed-boundary configuration.');
        }
        $config = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($config) || array_is_list($config) || [] !== array_diff(array_keys($config), ['php', 'python', 'typescript', 'javascript'])) {
            throw new \RuntimeException('Invalid typed-boundary configuration object.');
        }
        if (!array_key_exists($language, $config)) {
            throw new EngineAnalyzerUnavailable('No typed-boundary scope configured for ' . $language . '.');
        }
        $roots = $config[$language];
        if (!is_array($roots) || !array_is_list($roots) || [] === $roots) {
            throw new \RuntimeException('Typed-boundary roots must be a nonempty list of paths.');
        }

        $validated = [];
        foreach ($roots as $root) {
            if (!is_string($root) || '' === trim($root)) {
                throw new \RuntimeException('Invalid typed-boundary root.');
            }
            $validated[] = $root;
        }

        return $validated;
    }
}
