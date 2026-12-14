<?php

declare(strict_types=1);

namespace App\Inspecting\Reader;

/**
 * Inventories selected source file paths without reading source bodies.
 */
final class EngineSourcePathReader
{
    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    public function existingRoots(string $targetPath, array $names): array
    {
        if (!is_dir($targetPath)) {
            throw new \RuntimeException('Target directory is missing.');
        }

        $roots = [];
        foreach (new \FilesystemIterator($targetPath, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!$entry instanceof \SplFileInfo) {
                throw new \RuntimeException('Invalid tooling inventory entry.');
            }
            if (in_array($entry->getFilename(), $names, true)) {
                $roots[] = $entry->getFilename();
            }
        }
        sort($roots);

        return $roots;
    }

    /**
     * @param list<string> $extensions
     *
     * @return list<array{path: string, firstDirectory: ?string, directories: list<string>}>
     */
    public function collect(string $targetPath, mixed $roots, array $extensions, bool $allowEmpty = false): array
    {
        $target = realpath($targetPath);
        if (false === $target || !is_dir($target) || !is_array($roots) || !array_is_list($roots) || (!$allowEmpty && [] === $roots)) {
            throw new \RuntimeException('A non-empty list of explicit production roots is required.');
        }

        $target = str_replace('\\', '/', $target);
        $directories = [];
        foreach ($roots as $root) {
            if (!is_string($root) || '' === $root || 1 === preg_match('~(^/|[\\\\:\x00]|(?:^|/)\.{1,2}(?:/|$)|//|/$)~', $root)) {
                throw new \RuntimeException('Production roots must be normalized repository-relative directories.');
            }
            $directory = $target;
            foreach (explode('/', $root) as $part) {
                $directory .= '/' . $part;
                $resolved = realpath($directory);
                if (is_link($directory) || false === $resolved || str_replace('\\', '/', $resolved) !== $directory || !is_dir($directory)) {
                    throw new \RuntimeException('Missing or aliased production root: ' . $root);
                }
            }
            foreach ($directories as $other) {
                if ($directory === $other || str_starts_with($directory, $other . '/') || str_starts_with($other, $directory . '/')) {
                    throw new \RuntimeException('Overlapping production roots.');
                }
            }
            $directories[] = $directory;
        }

        $result = [];
        foreach ($directories as $directory) {
            $count = count($result);
            $this->walk($directory, $directory, $target, $extensions, $result);
            if (!$allowEmpty && count($result) === $count) {
                throw new \RuntimeException('Production root contains no selected source files: ' . substr($directory, strlen($target) + 1));
            }
        }
        usort($result, static fn(array $left, array $right): int => strcmp($left['path'], $right['path']));

        return $result;
    }

    /**
     * @param list<string>                                                                  $extensions
     * @param list<array{path: string, firstDirectory: ?string, directories: list<string>}> $result
     */
    private function walk(string $directory, string $root, string $target, array $extensions, array &$result): void
    {
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!$entry instanceof \SplFileInfo) {
                throw new \RuntimeException('Invalid tooling inventory entry.');
            }
            $path = str_replace('\\', '/', $entry->getPathname());
            $relative = substr($path, strlen($target) + 1);
            if ($entry->isLink()) {
                if ($entry->isDir() || !$entry->isFile() || in_array($entry->getExtension(), $extensions, true)) {
                    throw new \RuntimeException('Aliased source path: ' . $relative);
                }
                continue;
            }
            if ($entry->isDir()) {
                $resolved = realpath($path);
                if (false === $resolved || str_replace('\\', '/', $resolved) !== $path) {
                    throw new \RuntimeException('Aliased source directory: ' . $relative);
                }
                $this->walk($path, $root, $target, $extensions, $result);
                continue;
            }
            if (!in_array($entry->getExtension(), $extensions, true)) {
                continue;
            }
            if (!$entry->isFile()) {
                throw new \RuntimeException('Nonregular source path: ' . $relative);
            }
            $parts = explode('/', substr($path, strlen($root) + 1));
            $result[] = ['path' => $relative, 'firstDirectory' => count($parts) > 1 ? $parts[0] : null, 'directories' => array_slice($parts, 0, -1)];
        }
    }
}
