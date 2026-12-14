<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\Reader\EnginePhpQualitySourceReader;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;

/** Reports legacy Placeholder candidates as quality findings. */
final class EnginePhpPlaceholderAnalyzer implements EngineAnalyzerInterface
{
    /** Returns the independent inspection identity. */
    public function name(): string
    {
        return 'php-placeholder';
    }

    /** Inspects production PHP source without executing it. */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $reader = new EnginePhpQualitySourceReader();
        $hard = [];
        $semantic = [];
        foreach ($reader->paths($target) as $file) {
            $contents = $reader->read($target, $file);
            $relative = $file;
            if (1 === preg_match('/throw\s+new\s+\\\\?(?:LogicException|RuntimeException)\s*\(\s*[\'\"](?:not\s+implemented|todo|placeholder)/i', $contents)) {
                $hard[] = $relative . ' contains an explicit not-implemented production exception.';
            }
            if (1 === preg_match('#(?://|/\*|\*)\s*(?:TODO|FIXME)\b#i', $contents)) {
                $semantic[] = $relative . ' contains TODO/FIXME in src/.';
            }
        }

        $findings = [];
        foreach (['hard' => $hard, 'semantic' => $semantic] as $kind => $messages) {
            foreach ($messages as $message) {
                $file = explode(' contains ', $message, 2)[0];
                $findings[] = new EngineFinding(
                    source: $this->name(),
                    rule: 'maintainability.php-placeholder',
                    category: 'maintainability',
                    severity: 'hard' === $kind ? 'high' : 'medium',
                    confidence: 'hard' === $kind ? 0.9 : 0.6,
                    message: $message,
                    evidence: ['legacy_canon' => 'Canon013', 'candidate_kind' => $kind],
                    file: $file,
                    remediation: 'Implement the promised behavior; review TODO and FIXME markers for actual unfinished code.',
                );
            }
        }

        return new EngineAnalyzerResult($this->name(), $findings);
    }
}
