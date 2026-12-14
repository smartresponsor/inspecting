<?php

declare(strict_types=1);

namespace App\Inspecting\Builder;

use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;

/** Normalizes a measured quality assessment into findings and explicit evidence state. */
final class EngineQualityAssessmentBuilder
{
    /**
     * @param list<string> $details
     * @param array<string, int|float|string|bool|null> $metrics
     */
    public function build(string $analyzer, string $legacyCanon, string $category, string $state, string $summary, array $details = [], array $metrics = [], string $severity = 'medium', ?string $remediation = null, float $confidence = 0.9): EngineAnalyzerResult
    {
        $findings = [];
        if ('review' === $state || 'incomplete' === $state) {
            $findings[] = new EngineFinding(
                source: $analyzer,
                rule: 'quality.' . $analyzer . ('incomplete' === $state ? '.evidence' : '.target'),
                category: $category,
                severity: $severity,
                confidence: $confidence,
                message: $summary,
                evidence: ['legacy_canon' => $legacyCanon, 'details' => $details, 'evidence_state' => $state],
                remediation: $remediation ?? ('incomplete' === $state ? 'Regenerate and validate applicable coverage evidence.' : 'Review the measured quality debt and improve the relevant contracts or tests.'),
            );
        }

        return new EngineAnalyzerResult($analyzer, $findings, ['assessment' => $state, 'summary' => $summary, ...$metrics]);
    }
}
