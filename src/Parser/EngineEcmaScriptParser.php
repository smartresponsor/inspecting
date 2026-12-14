<?php

declare(strict_types=1);

namespace App\Inspecting\Parser;

use App\Inspecting\Reader\EngineSourcePathReader;
use Symfony\Component\Process\Process;

/**
 * Runs a Inspecting-owned parser script with bounded, inert source data.
 */
final class EngineEcmaScriptParser
{
    /**
     * @param list<string> $extensions
     * @param list<string> $arguments
     *
     * @return array{hard: list<string>, semantic: list<string>}
     */
    public function scan(string $target, mixed $roots, array $extensions, string $script, array $arguments = [], bool $allowEmpty = false): array
    {
        $paths = new EngineSourcePathReader()->collect($target, $roots, $extensions, $allowEmpty);
        if ([] === $paths) {
            return ['hard' => [], 'semantic' => []];
        }
        $files = [];
        $bytes = 0;
        foreach ($paths as $path) {
            $source = @file_get_contents($target . '/' . $path['path'], false, null, 0, 4_194_305);
            if (false === $source || strlen($source) > 4_194_304) {
                throw new \RuntimeException('Unreadable or oversized source: ' . $path['path']);
            }
            $bytes += strlen($source);
            if ($bytes > 33_554_432 || count($files) >= 5000) {
                throw new \RuntimeException('Parser source inventory exceeds the admitted evidence budget.');
            }
            $files[] = ['path' => $path['path'], 'firstDirectory' => $path['firstDirectory'], 'source' => $source];
        }

        try {
            $process = new Process(['node', $script, ...$arguments], __DIR__ . '/JavaScript', ['NODE_OPTIONS' => false, 'NODE_PATH' => false]);
            $process->setInput(json_encode($files, JSON_THROW_ON_ERROR));
            $process->setTimeout(30);
            $process->mustRun();
            $evidence = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\RuntimeException|\JsonException $error) {
            throw new \RuntimeException('Inspecting-owned ECMAScript parser unavailable or failed: ' . $error::class, 0, $error);
        }

        if (is_array($evidence) && is_string($evidence['error'] ?? null)) {
            throw new \RuntimeException($evidence['error']);
        }
        if (!is_array($evidence) || count($files) !== ($evidence['files'] ?? null)
            || !$this->isStringList($evidence['hard'] ?? null) || !$this->isStringList($evidence['semantic'] ?? null)) {
            throw new \RuntimeException('Invalid or incomplete parser evidence.');
        }

        return ['hard' => $evidence['hard'], 'semantic' => $evidence['semantic']];
    }

    /** @phpstan-assert-if-true list<string> $value */
    private function isStringList(mixed $value): bool
    {
        return is_array($value) && array_is_list($value) && array_all($value, static fn(mixed $item): bool => is_string($item));
    }
}
