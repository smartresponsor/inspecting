<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;
use App\Inspecting\Parser\EngineEcmaScriptParser;
use App\Inspecting\Reader\EngineInspectionSourceScopeReader;

/**
 * Independently identifies JavaScript silent failure candidates.
 */
final class EngineJavaScriptSilentFailureAnalyzer implements EngineAnalyzerInterface
{
    /**
     * Returns the independently selectable analyzer identifier for normalized findings.
     */
    public function name(): string
    {
        return 'javascript-silent-failure';
    }

    /**
     * Collects silent failure candidates without executing target code; incomplete evidence raises an error.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $roots = new EngineInspectionSourceScopeReader()->roots($target, 'javascript');
        try {
            $evidence = new EngineEcmaScriptParser()->scan(
                $target,
                $roots,
                ['js', 'jsx', 'mjs', 'cjs'],
                __DIR__ . '/../Parser/JavaScript/silent_failure_javascript.cjs',
            );
        } catch (\RuntimeException $error) {
            throw new \RuntimeException($error->getMessage(), 0, $error);
        }

        $findings = [];
        foreach (['hard' => 'high', 'semantic' => 'medium'] as $kind => $severity) {
            foreach ($evidence[$kind] as $message) {
                if (1 !== preg_match('/^(.+):(\d+) (.+)$/D', $message, $match)) {
                    throw new \RuntimeException('Invalid silent failure finding location.');
                }
                $findings[] = new EngineFinding(
                    source: $this->name(),
                    rule: 'reliability.javascript-silent-failure',
                    category: 'reliability',
                    severity: $severity,
                    confidence: 'hard' === $kind ? 0.95 : 0.6,
                    message: $message,
                    evidence: ['legacy_canon' => 'Canon011', 'candidate_kind' => $kind],
                    file: $match[1],
                    line: (int) $match[2],
                    remediation: 'Propagate, translate or report required failures; document legitimate optional fallback behavior.',
                );
            }
        }

        return new EngineAnalyzerResult($this->name(), $findings);
    }
}
