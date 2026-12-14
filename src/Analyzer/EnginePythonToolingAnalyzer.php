<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;
use App\Inspecting\Reader\EngineSourcePathReader;
use Symfony\Component\Process\Process;

/**
 * Independently identifies reusable Python type candidates under tooling roots.
 */
final class EnginePythonToolingAnalyzer implements EngineAnalyzerInterface
{
    private const array TOOL_ROOTS = ['tool', 'tools', 'script', 'scripts'];

    /**
     * Returns the independently selectable analyzer identifier for normalized findings.
     */
    public function name(): string
    {
        return 'python-tooling';
    }

    /**
     * Collects tooling type candidates without executing target code; incomplete evidence raises an error.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        try {
            $inventory = new EngineSourcePathReader();
            $roots = $inventory->existingRoots($target, self::TOOL_ROOTS);
            $paths = $inventory->collect($target, $roots, ['py'], true);
            if ([] === $paths) {
                return new EngineAnalyzerResult($this->name(), [], ['files' => 0]);
            }
            if (count($paths) > 5000) {
                throw new \RuntimeException('Tooling source inventory exceeds evidence budget.');
            }
            $process = new Process([
                'Windows' === PHP_OS_FAMILY ? 'python' : 'python3',
                '-I',
                __DIR__ . '/../Parser/Python/tooling_python.py',
                $target,
            ]);
            $process->setInput(json_encode(array_column($paths, 'path'), JSON_THROW_ON_ERROR));
            $process->setTimeout(30);
            $process->mustRun();
            $evidence = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\RuntimeException|\JsonException $error) {
            throw new \RuntimeException($error->getMessage(), 0, $error);
        }

        if (is_array($evidence) && is_string($evidence['error'] ?? null)) {
            throw new \RuntimeException($evidence['error']);
        }
        if (!is_array($evidence) || count($paths) !== ($evidence['files'] ?? null)
            || !$this->isStringList($evidence['semantic'] ?? null)) {
            throw new \RuntimeException('Incomplete tooling parser evidence.');
        }

        $findings = [];
        foreach ($evidence['semantic'] as $message) {
            if (1 !== preg_match('/^(.+):(\d+) declares reusable tooling type candidate (.+)\.$/D', $message, $match)) {
                throw new \RuntimeException('Invalid tooling finding location.');
            }
            $findings[] = new EngineFinding(
                source: $this->name(),
                rule: 'architecture.python-tooling-type',
                category: 'architecture',
                severity: 'medium',
                confidence: 0.6,
                message: $message,
                evidence: ['legacy_canon' => 'Canon015', 'declaration' => $match[3]],
                file: $match[1],
                line: (int) $match[2],
                remediation: 'Review whether the type owns permanent runtime behavior; genuine tooling may retain local types.',
            );
        }

        return new EngineAnalyzerResult($this->name(), $findings);
    }

    /** @phpstan-assert-if-true list<string> $value */
    private function isStringList(mixed $value): bool
    {
        return is_array($value) && array_is_list($value) && array_all($value, static fn(mixed $item): bool => is_string($item));
    }
}
