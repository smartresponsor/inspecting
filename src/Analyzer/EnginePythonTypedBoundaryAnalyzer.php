<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;
use App\Inspecting\Reader\EngineTypedBoundaryScopeReader;
use App\Inspecting\Reader\EngineSourcePathReader;
use Symfony\Component\Process\Process;

/**
 * Independently identifies broad Python internal annotation candidates.
 */
final class EnginePythonTypedBoundaryAnalyzer implements EngineAnalyzerInterface
{
    /**
     * Returns the independently selectable analyzer identifier for normalized findings.
     */
    public function name(): string
    {
        return 'python-typed-boundary';
    }

    /**
     * Collects broad internal annotation candidates without executing target code; incomplete evidence raises an error.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $roots = new EngineTypedBoundaryScopeReader()->roots($target, 'python');
        try {
            $paths = new EngineSourcePathReader()->collect($target, $roots, ['py']);
            if (count($paths) > 5000) {
                throw new \RuntimeException('Internal source inventory exceeds evidence budget.');
            }
            $process = new Process([
                'Windows' === PHP_OS_FAMILY ? 'python' : 'python3',
                '-I',
                __DIR__ . '/../Parser/Python/typed_boundary_python.py',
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
            || !$this->isStringList($evidence['candidates'] ?? null)) {
            throw new \RuntimeException('Incomplete typed-boundary parser evidence.');
        }

        $findings = [];
        foreach ($evidence['candidates'] as $message) {
            if (1 !== preg_match('/^(.+):(\d+) (.+)$/D', $message, $match)) {
                throw new \RuntimeException('Invalid typed-boundary finding location.');
            }
            $findings[] = new EngineFinding(
                source: $this->name(),
                rule: 'architecture.python-broad-contract',
                category: 'architecture',
                severity: 'medium',
                confidence: 0.6,
                message: $message,
                evidence: ['legacy_canon' => 'Canon012', 'annotation_candidate' => $match[3]],
                file: $match[1],
                line: (int) $match[2],
                remediation: 'Review whether the signature is a stable internal contract; use explicit types where business meaning is stable and preserve legitimate dynamic boundaries.',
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
