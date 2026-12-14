<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;
use App\Inspecting\Parser\EngineEcmaScriptParser;
use App\Inspecting\Reader\EngineSourcePathReader;

/**
 * Independently identifies reusable JavaScript type candidates under tooling roots.
 */
final class EngineJavaScriptToolingAnalyzer implements EngineAnalyzerInterface
{
    private const array TOOL_ROOTS = ['tool', 'tools', 'script', 'scripts'];

    /**
     * Returns the independently selectable analyzer identifier for normalized findings.
     */
    public function name(): string
    {
        return 'javascript-tooling';
    }

    /**
     * Collects tooling type candidates without executing target code; incomplete evidence raises an error.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        try {
            $roots = new EngineSourcePathReader()->existingRoots($target, self::TOOL_ROOTS);
            $evidence = new EngineEcmaScriptParser()->scan(
                $target,
                $roots,
                ['js', 'jsx', 'mjs', 'cjs'],
                __DIR__ . '/../Parser/JavaScript/tooling_javascript.cjs',
                allowEmpty: true,
            );
        } catch (\RuntimeException $error) {
            throw new \RuntimeException($error->getMessage(), 0, $error);
        }

        if ([] !== $evidence['hard']) {
            throw new \RuntimeException(implode('; ', $evidence['hard']));
        }

        $findings = [];
        foreach ($evidence['semantic'] as $message) {
            if (1 !== preg_match('/^(.+):(\d+) declares reusable tooling type candidate (.+)\.$/D', $message, $match)) {
                throw new \RuntimeException('Invalid tooling finding location.');
            }
            $findings[] = new EngineFinding(
                source: $this->name(),
                rule: 'architecture.javascript-tooling-type',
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
}
