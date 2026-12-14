<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\Reader\EngineSourcePathReader;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;

/**
 * Reports filename-based compatibility candidates without recognized lifecycle markers.
 */
final class EnginePhpCompatibilityLifecycleAnalyzer implements EngineAnalyzerInterface
{
    /**
     * Returns the independent analyzer identity.
     */
    public function name(): string
    {
        return 'php-compatibility-lifecycle';
    }

    /**
     * Collects the former Canon016 evidence without executing source or inferring compatibility ownership.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $reader = new EngineSourcePathReader();
        $paths = $reader->collect($target, $reader->existingRoots($target, ['src']), ['php'], true);
        if (count($paths) > 5000) {
            throw new \RuntimeException('Compatibility source inventory exceeds evidence budget.');
        }

        $findings = [];
        $candidates = 0;
        $bytes = 0;
        foreach ($paths as $entry) {
            $path = $entry['path'];
            $name = basename($path, '.php');
            if (1 !== preg_match('/(?:Legacy|Compatibility|Compat|Alias)/', $name)) {
                continue;
            }

            ++$candidates;
            $source = @file_get_contents($target . '/' . $path, false, null, 0, 4_194_305);
            if (false === $source || strlen($source) > 4_194_304) {
                throw new \RuntimeException('Unreadable or oversized compatibility source: ' . $path);
            }
            $bytes += strlen($source);
            if ($bytes > 33_554_432) {
                throw new \RuntimeException('Compatibility source exceeds evidence budget.');
            }
            if (1 === preg_match('/@deprecated|compatibility[-_ ]lifecycle|removal[-_ ]condition/i', $source)) {
                continue;
            }

            $findings[] = new EngineFinding(
                source: $this->name(),
                rule: 'architecture.php-compatibility-lifecycle',
                category: 'architecture',
                severity: 'medium',
                confidence: 0.6,
                message: $path . ' looks like a compatibility surface without lifecycle metadata.',
                evidence: ['legacy_canon' => 'Canon016', 'filename' => $name, 'detection' => 'legacy filename and text marker heuristic'],
                file: $path,
                remediation: 'Confirm whether this is a compatibility surface. If so, document its purpose, owner, supported status and removal condition or intentional long-term support.',
            );
        }

        return new EngineAnalyzerResult($this->name(), $findings, ['files' => count($paths), 'candidates' => $candidates]);
    }
}
