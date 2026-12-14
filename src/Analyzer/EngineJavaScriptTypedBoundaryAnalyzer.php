<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;
use App\Inspecting\Parser\EngineEcmaScriptParser;
use App\Inspecting\Reader\EngineTypedBoundaryScopeReader;

/**
 * Independently identifies broad JavaScript internal annotation candidates.
 */
final class EngineJavaScriptTypedBoundaryAnalyzer implements EngineAnalyzerInterface
{
    /**
     * Returns the independently selectable analyzer identifier for normalized findings.
     */
    public function name(): string
    {
        return 'javascript-typed-boundary';
    }

    /**
     * Collects broad internal annotation candidates without executing target code; incomplete evidence raises an error.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $roots = new EngineTypedBoundaryScopeReader()->roots($target, 'javascript');
        try {
            $evidence = new EngineEcmaScriptParser()->scan(
                $target,
                $roots,
                ['js', 'jsx', 'mjs', 'cjs'],
                __DIR__ . '/../Parser/JavaScript/typed_boundary_javascript.cjs',
            );
        } catch (\RuntimeException $error) {
            throw new \RuntimeException($error->getMessage(), 0, $error);
        }

        if ([] !== $evidence['hard']) {
            throw new \RuntimeException(implode('; ', $evidence['hard']));
        }

        $findings = [];
        foreach ($evidence['semantic'] as $message) {
            if (1 !== preg_match('/^(.+):(\d+) (.+)$/D', $message, $match)) {
                throw new \RuntimeException('Invalid typed-boundary finding location.');
            }
            $findings[] = new EngineFinding(
                source: $this->name(),
                rule: 'architecture.javascript-broad-contract',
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
}
