<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Builder\EngineQualityAssessmentBuilder;
use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Reader\EnginePhpQualitySourceReader;

/**
 * Evaluates Canon040 executable coverage thresholds from the stable PHPUnit text summary.
 */
final class EnginePhpTestCoverageAnalyzer implements EngineAnalyzerInterface
{
    private const float LINE_THRESHOLD = 80.0;
    private const float METHOD_THRESHOLD = 80.0;
    private const float BRANCH_THRESHOLD = 70.0;
    private const float HIGH_DEBT_LINE = 50.0;
    private const float HIGH_DEBT_METHOD = 50.0;
    private const float HIGH_DEBT_BRANCH = 40.0;

    /** Returns the analyzer identity. */
    public function name(): string
    {
        return 'php-test-coverage';
    }

    /** Collects measurement evidence without executing target scripts. */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $phpFiles = new EnginePhpQualitySourceReader()->paths($target);
        if ([] === $phpFiles) {
            return $this->assessment('not-applicable', 'No executable production PHP source was discovered under src/.');
        }

        $coverageSummaryPath = $this->coverageSummaryPath($target);
        if (null === $coverageSummaryPath) {
            return $this->assessment(
                'incomplete',
                'No discoverable persistent PHPUnit text coverage summary is configured.',
                ['Generate canonical text coverage before evaluating Canon040.'],
            );
        }

        if (!is_file($coverageSummaryPath)) {
            return $this->assessment(
                'incomplete',
                'Canonical PHPUnit text coverage evidence is missing.',
                [$this->relativeCoveragePath($target, $coverageSummaryPath)],
            );
        }

        $latestSourceTimestamp = max(array_map(
            static fn(string $file): int => (int) filemtime($target . '/' . $file),
            $phpFiles,
        ));
        $coverageTimestamp = filemtime($coverageSummaryPath);
        if (false !== $coverageTimestamp && $coverageTimestamp < $latestSourceTimestamp) {
            return $this->assessment(
                'incomplete',
                'Canonical PHPUnit coverage evidence is stale relative to production source.',
                [$this->relativeCoveragePath($target, $coverageSummaryPath)],
            );
        }

        $root = realpath($target);
        $resolved = realpath($coverageSummaryPath);
        if (false === $root || false === $resolved || !str_starts_with(str_replace('\\', '/', $resolved), str_replace('\\', '/', $root) . '/') || is_link($coverageSummaryPath)) {
            return $this->assessment('incomplete', 'Coverage evidence must be a physical file inside the inspection target.');
        }
        $coverageText = @file_get_contents($coverageSummaryPath, false, null, 0, 4_194_305);
        if (false === $coverageText || strlen($coverageText) > 4_194_304) {
            return $this->assessment('incomplete', 'Coverage evidence is unreadable or oversized.');
        }
        $lines = $this->metric($coverageText, 'Lines');
        $methods = $this->metric($coverageText, 'Methods');
        $branches = $this->metric($coverageText, 'Branches');
        if (null === $lines || null === $methods || null === $branches) {
            $missing = [];
            foreach (['Lines' => $lines, 'Methods' => $methods, 'Branches' => $branches] as $name => $metric) {
                if (null === $metric) {
                    $missing[] = 'Missing ' . $name . ' metric in PHPUnit coverage summary.';
                }
            }

            return $this->assessment(
                'incomplete',
                'Canonical PHPUnit text coverage evidence is incomplete or invalid.',
                $missing,
            );
        }

        [$executedLines, $executableLines] = $lines;
        [$coveredMethods, $methodTotal] = $methods;
        [$executedBranches, $branchTotal] = $branches;
        $lineCoverage = 0 === $executableLines ? 100.0 : 100.0 * $executedLines / $executableLines;
        $methodCoverage = 0 === $methodTotal ? 100.0 : 100.0 * $coveredMethods / $methodTotal;
        $branchCoverage = 0 === $branchTotal ? 100.0 : 100.0 * $executedBranches / $branchTotal;
        $evidence = [
            sprintf('Lines %d/%d; methods %d/%d; branches %d/%d.', $executedLines, $executableLines, $coveredMethods, $methodTotal, $executedBranches, $branchTotal),
        ];

        $highDebt = $lineCoverage < self::HIGH_DEBT_LINE
            || $methodCoverage < self::HIGH_DEBT_METHOD
            || $branchCoverage < self::HIGH_DEBT_BRANCH;

        $summary = sprintf(
            'PHP test coverage: lines %.1f%% (target %.0f%%), methods %.1f%% (target %.0f%%), branches %.1f%% (target %.0f%%)%s.',
            $lineCoverage,
            self::LINE_THRESHOLD,
            $methodCoverage,
            self::METHOD_THRESHOLD,
            $branchCoverage,
            self::BRANCH_THRESHOLD,
            $highDebt ? '; HIGH_TEST_DEBT' : '',
        );

        $metrics = ['lineCovered' => $executedLines, 'lineTotal' => $executableLines, 'linePercent' => $lineCoverage, 'methodCovered' => $coveredMethods, 'methodTotal' => $methodTotal, 'methodPercent' => $methodCoverage, 'branchCovered' => $executedBranches, 'branchTotal' => $branchTotal, 'branchPercent' => $branchCoverage, 'highDebt' => $highDebt];
        if ($lineCoverage >= self::LINE_THRESHOLD
            && $methodCoverage >= self::METHOD_THRESHOLD
            && $branchCoverage >= self::BRANCH_THRESHOLD) {
            return $this->assessment('meets-target', $summary, [], $metrics);
        }

        if ($highDebt) {
            array_unshift($evidence, 'HIGH_TEST_DEBT: repository is eligible for automated test-remediation queue admission.');
        }

        return $this->assessment('review', $summary, $evidence, $metrics);
    }

    /** @return array{int, int}|null */
    private function metric(string $coverageText, string $name): ?array
    {
        $coverageText = preg_replace('/\\x1B\\[[0-?]*[ -\\/]*[@-~]/', '', $coverageText) ?? $coverageText;
        if (1 !== preg_match('/^\\s*' . preg_quote($name, '/') . ':\\s+\\S+\\s+\\(\\s*(\\d+)\\s*\\/\\s*(\\d+)\\s*\\)\\s*$/mi', $coverageText, $match)) {
            return null;
        }

        $executed = (int) $match[1];
        $total = (int) $match[2];
        if ($executed < 0 || $total < 0 || $executed > $total) {
            return null;
        }

        return [$executed, $total];
    }

    private function coverageSummaryPath(string $target): ?string
    {
        $config = '';
        foreach (['phpunit.xml', 'phpunit.xml.dist'] as $candidate) {
            $path = $target . '/' . $candidate;
            if (is_file($path)) {
                $config = (string) file_get_contents($path);
                if (1 === preg_match('/<text\b[^>]*\boutputFile\s*=\s*["\']([^"\']+)["\']/i', $config, $match)) {
                    return $this->absoluteCoveragePath($target, $match[1]);
                }
                break;
            }
        }

        $composerPath = $target . '/composer.json';
        if (!is_file($composerPath)) {
            return null;
        }

        $composer = json_decode((string) file_get_contents($composerPath), true);
        if (!is_array($composer) || !is_array($composer['scripts'] ?? null)) {
            return null;
        }

        $scriptText = json_encode($composer['scripts'], JSON_UNESCAPED_SLASHES) ?: '';
        if (1 === preg_match('/--coverage-text(?:=|\s+)([^\s"\']+)/i', $scriptText, $match)) {
            return $this->absoluteCoveragePath($target, $match[1]);
        }

        return null;
    }

    private function absoluteCoveragePath(string $target, string $path): string
    {
        $path = trim($path);
        if (1 === preg_match('#^(?:[A-Za-z]:[\\\\/]|/)#', $path)) {
            return rtrim(str_replace('\\', '/', $path), '/');
        }

        return rtrim(str_replace('\\', '/', $target . '/' . $path), '/');
    }

    private function relativeCoveragePath(string $target, string $path): string
    {
        $normalizedTarget = rtrim(str_replace('\\', '/', $target), '/') . '/';
        $normalizedPath = str_replace('\\', '/', $path);

        return str_starts_with($normalizedPath, $normalizedTarget)
            ? substr($normalizedPath, strlen($normalizedTarget))
            : $normalizedPath;
    }

    /**
     * @param list<string> $details
     * @param array<string, int|float|string|bool|null> $metrics
     */
    private function assessment(string $state, string $summary, array $details = [], array $metrics = []): EngineAnalyzerResult
    {
        return new EngineQualityAssessmentBuilder()->build($this->name(), 'Canon040', 'testing', $state, $summary, $details, $metrics);
    }
}
