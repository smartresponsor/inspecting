<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\Reader\EngineSourcePathReader;
use App\Inspecting\Reader\EngineTypedBoundaryScopeReader;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;

/**
 * Preserves the legacy PHP broad return-contract heuristic as a review candidate.
 */
final class EnginePhpTypedBoundaryAnalyzer implements EngineAnalyzerInterface
{
    /** Returns the independent analyzer identity. */
    public function name(): string
    {
        return 'php-typed-boundary';
    }

    /** Inspects only explicitly configured internal PHP role roots. */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $roots = new EngineTypedBoundaryScopeReader()->roots($target, 'php');
        foreach ($roots as $root) {
            if (1 !== preg_match('~^src/[A-Za-z][A-Za-z0-9_]*$~D', $root)) {
                throw new \RuntimeException('PHP typed-boundary roots must be direct src role directories.');
            }
        }
        $paths = new EngineSourcePathReader()->collect($target, $roots, ['php']);
        if (count($paths) > 5000) {
            throw new \RuntimeException('Internal source inventory exceeds evidence budget.');
        }
        $findings = [];
        $bytes = 0;
        foreach ($paths as $entry) {
            $path = $entry['path'];
            $source = @file_get_contents($target . '/' . $path, false, null, 0, 4_194_305);
            if (false === $source || strlen($source) > 4_194_304) {
                throw new \RuntimeException('Unreadable or oversized internal source: ' . $path);
            }
            $bytes += strlen($source);
            if ($bytes > 33_554_432) {
                throw new \RuntimeException('Internal source exceeds evidence budget.');
            }
            if (1 !== preg_match('/public\s+function\s+\w+\s*\([^)]*\)\s*:\s*(?:array|mixed)\b/s', $source)) {
                continue;
            }
            $findings[] = new EngineFinding(
                source: $this->name(),
                rule: 'architecture.php-broad-contract',
                category: 'architecture',
                severity: 'medium',
                confidence: 0.6,
                message: $path . ' exposes array/mixed as a stable internal return contract.',
                evidence: ['legacy_canon' => 'Canon012', 'detection' => 'legacy text heuristic'],
                file: $path,
                remediation: 'Review whether this return shape represents stable business meaning or a legitimate dynamic boundary.',
            );
        }

        return new EngineAnalyzerResult($this->name(), $findings);
    }
}
