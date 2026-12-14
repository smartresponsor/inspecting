<?php

declare(strict_types=1);

namespace App\Inspecting\Reader;

use App\Inspecting\Exception\EngineAnalyzerUnavailable;

/**
 * Reads explicitly declared production source roots; never infers them from source names.
 */
final class EngineInspectionSourceScopeReader
{
    /**
     * Resolves one language's repository-relative roots from Inspecting configuration.
     *
     * @return list<string>
     */
    public function roots(string $target, string $language): array
    {
        $target = realpath($target) ?: throw new \InvalidArgumentException('Inspection target does not exist.');
        $path = $target . '/.inspecting-source-roots.json';
        if (is_link($path)) {
            throw new \RuntimeException('Aliased inspection source configuration.');
        }
        if (!file_exists($path)) {
            throw new EngineAnalyzerUnavailable('No inspection source scope configured.');
        }
        $contents = @file_get_contents($path, false, null, 0, 65537);
        if (false === $contents || strlen($contents) > 65536) {
            throw new \RuntimeException('Unreadable or oversized inspection source configuration.');
        }
        $config = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($config) || array_is_list($config) || [] !== array_diff(array_keys($config), ['python', 'typescript', 'javascript'])) {
            throw new \RuntimeException('Invalid inspection source configuration object.');
        }
        if (!array_key_exists($language, $config)) {
            throw new EngineAnalyzerUnavailable('No inspection source scope configured for ' . $language . '.');
        }
        $roots = $config[$language];
        if (!is_array($roots) || !array_is_list($roots) || [] === $roots) {
            throw new \RuntimeException('Typed-boundary roots must be a nonempty list of paths.');
        }

        $validated = [];
        foreach ($roots as $root) {
            if (!is_string($root) || '' === trim($root)) {
                throw new \RuntimeException('Invalid inspection source root.');
            }
            $validated[] = $root;
        }

        return $validated;
    }
}
