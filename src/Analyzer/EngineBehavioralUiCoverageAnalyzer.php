<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Builder\EngineQualityAssessmentBuilder;
use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;

/**
 * Evaluates Canon042 functional/behavioral/UI coverage evidence.
 */
final class EngineBehavioralUiCoverageAnalyzer implements EngineAnalyzerInterface
{
    private const string SCHEMA = 'behavioral-ui-coverage-v2';

    private const array THRESHOLDS = [
        'functional' => 80.0,
        'behavioral' => 80.0,
        'ui' => 70.0,
        'critical' => 100.0,
    ];

    private const array HIGH_DEBT = [
        'functional' => 50.0,
        'behavioral' => 50.0,
        'ui' => 40.0,
        'critical' => 100.0,
    ];

    /** Returns the analyzer identity. */
    public function name(): string
    {
        return 'behavioral-ui-coverage';
    }

    /** Collects measurement evidence without executing target scripts. */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $applicability = $this->applicabilityResult($target);
        if (null !== $applicability) {
            return $applicability;
        }

        $path = $target . '/var/coverage/behavioral-ui.json';
        if (!is_file($path)) {
            return $this->assessment(
                'incomplete',
                'Behavioral/UI coverage evidence is missing.',
                ['Generate var/coverage/behavioral-ui.json from the repository test-surface coverage workflow.'],
            );
        }

        $root = realpath($target);
        $resolved = realpath($path);
        if (false === $root || false === $resolved || !str_starts_with(str_replace('\\', '/', $resolved), str_replace('\\', '/', $root) . '/') || is_link($path)) {
            return $this->invalid('Behavioral/UI evidence must be a physical file inside the inspection target.');
        }
        $contents = @file_get_contents($path, false, null, 0, 4_194_305);
        if (false === $contents || strlen($contents) > 4_194_304) {
            return $this->invalid('Behavioral/UI evidence is unreadable or oversized.');
        }
        $evidence = json_decode($contents, true);
        if (!is_array($evidence)) {
            return $this->invalid('Behavioral/UI coverage evidence is not valid JSON.');
        }
        if (self::SCHEMA !== ($evidence['schema'] ?? null)) {
            return $this->invalid('Behavioral/UI coverage evidence uses an unverifiable legacy schema; regenerate explicit surface inventories.');
        }

        $producerResult = $this->validateProducer($target, $evidence['producer'] ?? null);
        if (null !== $producerResult) {
            return $producerResult;
        }

        $generatedAt = $this->generatedAtTimestamp($evidence['generatedAt'] ?? null);
        if ($generatedAt instanceof EngineAnalyzerResult) {
            return $generatedAt;
        }

        $coverage = $this->coverageMetrics($evidence['dimensions'] ?? null);
        if ($coverage instanceof EngineAnalyzerResult) {
            return $coverage;
        }

        ['percentages' => $percentages, 'details' => $details, 'metrics' => $metrics] = $coverage;
        if ($this->isStale($target, $generatedAt)) {
            return $this->assessment('incomplete', 'Behavioral/UI coverage evidence is stale relative to application source/UI surfaces.', $details);
        }

        $highDebt = array_any(
            self::HIGH_DEBT,
            fn(float $threshold, string $dimension): bool => $percentages[$dimension] < $threshold,
        );
        $passes = array_all(
            self::THRESHOLDS,
            fn(float $threshold, string $dimension): bool => !($percentages[$dimension] < $threshold),
        );

        $summary = 'Behavioral/UI coverage: ' . implode('; ', $details) . ($highDebt ? '; HIGH_BEHAVIORAL_TEST_DEBT' : '') . '.';
        $metrics['highDebt'] = $highDebt;
        if ($passes) {
            return $this->assessment('meets-target', $summary, [], $metrics);
        }

        if ($highDebt) {
            array_unshift($details, 'HIGH_BEHAVIORAL_TEST_DEBT: repository is eligible for behavioral/UI test remediation.');
        }

        return $this->assessment('review', $summary, $details, $metrics);
    }

    private function applicabilityResult(string $target): ?EngineAnalyzerResult
    {
        if (!$this->isSymfonyApplication($target)) {
            return $this->assessment('not-applicable', 'No standalone Symfony application runtime was detected.');
        }

        $composerPath = $target . '/composer.json';
        $composer = is_file($composerPath) ? json_decode((string) file_get_contents($composerPath), true) : null;
        if (is_array($composer) && 'enveloping/envelope' === ($composer['name'] ?? null)) {
            return $this->assessment('not-applicable', 'Enveloping exposes no user-visible functional/browser/UI surface, so Canon042 does not apply.');
        }

        return null;
    }

    private function validateProducer(string $target, mixed $producer): ?EngineAnalyzerResult
    {
        if (!is_array($producer)
            || 'repository_script' !== ($producer['kind'] ?? null)
            || !is_string($producer['script'] ?? null)
            || '' === trim($producer['script'])
        ) {
            return $this->invalid('Behavioral/UI coverage evidence must identify a repository_script producer.');
        }

        return $this->isDeclaredProducerScript($target, $producer['script'])
            ? null
            : $this->invalid('Behavioral/UI coverage producer script is not declared by the repository package manifests.');
    }

    private function generatedAtTimestamp(mixed $generatedAt): int|EngineAnalyzerResult
    {
        if (!is_string($generatedAt)) {
            return $this->invalid('Behavioral/UI coverage evidence must include generatedAt.');
        }

        try {
            $generatedAtTime = new \DateTimeImmutable($generatedAt)->getTimestamp();
        } catch (\Exception) {
            return $this->invalid('Behavioral/UI coverage generatedAt is invalid.');
        }

        return $generatedAtTime > time() + 300
            ? $this->invalid('Behavioral/UI coverage generatedAt cannot be materially in the future.')
            : $generatedAtTime;
    }

    /**
     * @return array{percentages: array<string, float>, details: list<string>, metrics: array<string, int|float>}|EngineAnalyzerResult
     */
    private function coverageMetrics(mixed $dimensions): array|EngineAnalyzerResult
    {
        if (!is_array($dimensions)) {
            return $this->invalid('Behavioral/UI coverage evidence must include explicit dimension inventories.');
        }

        $percentages = [];
        $details = [];
        $metrics = [];
        foreach (self::THRESHOLDS as $dimension => $threshold) {
            $metric = $dimensions[$dimension] ?? null;
            if (!is_array($metric) || !$this->isStringList($metric['eligible'] ?? null) || !$this->isStringList($metric['covered'] ?? null)) {
                return $this->invalid('Missing explicit eligible/covered inventories for ' . $dimension . '.');
            }

            $eligible = array_values(array_unique($metric['eligible']));
            $coveredInventory = array_values(array_unique($metric['covered']));
            if (count($eligible) !== count($metric['eligible']) || count($coveredInventory) !== count($metric['covered'])) {
                return $this->invalid('Behavioral/UI inventories must not contain duplicate identifiers for ' . $dimension . '.');
            }

            $outsideInventory = array_diff($coveredInventory, $eligible);
            if ([] !== $outsideInventory) {
                return $this->invalid('Covered ' . $dimension . ' identifier is not present in the eligible inventory: ' . $outsideInventory[array_key_first($outsideInventory)] . '.');
            }

            $covered = count($coveredInventory);
            $total = count($eligible);
            $percentages[$dimension] = 0 === $total ? 100.0 : 100.0 * $covered / $total;
            $metrics[$dimension . 'Covered'] = $covered;
            $metrics[$dimension . 'Total'] = $total;
            $metrics[$dimension . 'Percent'] = $percentages[$dimension];
            $details[] = sprintf('%s %d/%d (%.1f%%; target %.0f%%)', $dimension, $covered, $total, $percentages[$dimension], $threshold);
        }

        return ['percentages' => $percentages, 'details' => $details, 'metrics' => $metrics];
    }

    private function invalid(string $message): EngineAnalyzerResult
    {
        return $this->assessment('incomplete', $message, []);
    }

    /**
     * Confirms that the declared evidence producer is executable through a repository-owned package script.
     */
    private function isDeclaredProducerScript(string $target, string $script): bool
    {
        foreach (['composer.json', 'package.json'] as $manifest) {
            $path = $target . '/' . $manifest;
            if (!is_file($path)) {
                continue;
            }
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded) && is_array($decoded['scripts'] ?? null) && is_string($decoded['scripts'][$script] ?? null) && '' !== trim($decoded['scripts'][$script])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Accepts only stable non-empty string identifiers so numerator and denominator remain auditable.
     */
    /** @phpstan-assert-if-true list<string> $value */
    private function isStringList(mixed $value): bool
    {
        if (!is_array($value) || !array_is_list($value)) {
            return false;
        }

        return array_all($value, fn($identifier): bool => is_string($identifier) && '' !== trim($identifier));
    }

    private function isSymfonyApplication(string $target): bool
    {
        $composerPath = $target . '/composer.json';
        if (is_file($composerPath)) {
            $composer = json_decode((string) file_get_contents($composerPath), true);
            if (is_array($composer)) {
                $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];
                if (array_key_exists('symfony/framework-bundle', $require)) {
                    return true;
                }
            }
        }

        return is_file($target . '/bin/console')
            && is_file($target . '/config/bundles.php')
            && (is_file($target . '/app/Kernel.php') || is_file($target . '/src/Kernel.php'));
    }

    private function isStale(string $target, int $generatedAtTime): bool
    {
        foreach (['src', 'templates', 'assets'] as $directory) {
            $root = $target . '/' . $directory;
            if (!is_dir($root)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->isFile() && $file->getMTime() > $generatedAtTime) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param list<string> $details
     * @param array<string, int|float|string|bool|null> $metrics
     */
    private function assessment(string $state, string $summary, array $details = [], array $metrics = []): EngineAnalyzerResult
    {
        return new EngineQualityAssessmentBuilder()->build($this->name(), 'Canon042', 'testing', $state, $summary, $details, $metrics);
    }
}
