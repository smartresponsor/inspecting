<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\Reader\EngineSourcePathReader;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;

/**
 * Preserves the namespaced PHP tooling type heuristic as an advisory finding.
 */
final class EnginePhpToolingAnalyzer implements EngineAnalyzerInterface
{
    /**
     * Returns the independently selectable analyzer identifier for normalized findings.
     */
    public function name(): string
    {
        return 'php-tooling';
    }

    /**
     * Collects tooling type candidates without executing target code; incomplete evidence raises an error.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $reader = new EngineSourcePathReader();
        $paths = $reader->collect($target, $reader->existingRoots($target, ['tool', 'tools', 'script', 'scripts']), ['php'], true);
        $findings = [];
        $total = 0;
        if (count($paths) > 5000) {
            throw new \RuntimeException('Tooling source inventory exceeds evidence budget.');
        }
        foreach ($paths as $entry) {
            $path = $entry['path'];
            if (str_ends_with($path, '.stub.php') || str_contains($path, '/stubs/')) {
                continue;
            }
            $source = @file_get_contents($target . '/' . $path, false, null, 0, 4_194_305);
            if (false === $source || strlen($source) > 4_194_304) {
                throw new \RuntimeException('Unreadable or oversized tooling source: ' . $path);
            }
            $total += strlen($source);
            if ($total > 33_554_432) {
                throw new \RuntimeException('Tooling source exceeds evidence budget.');
            }
            if (1 !== preg_match('/^namespace\s+[^;]+;/m', $source) || 1 !== preg_match('/\b(?:class|interface|trait|enum)\s+\w+/', $source)) {
                continue;
            }
            $findings[] = new EngineFinding(
                source: $this->name(),
                rule: 'architecture.php-tooling-type',
                category: 'architecture',
                severity: 'medium',
                confidence: 0.6,
                message: $path . ' declares a reusable namespaced PHP type in tooling.',
                evidence: ['legacy_canon' => 'Canon015', 'detection' => 'legacy text heuristic'],
                file: $path,
                remediation: 'Review whether the type owns permanent runtime behavior; genuine tooling may retain local types.',
            );
        }

        return new EngineAnalyzerResult($this->name(), $findings);
    }
}
