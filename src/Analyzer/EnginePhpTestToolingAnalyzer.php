<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Builder\EngineQualityAssessmentBuilder;
use App\Inspecting\Reader\EnginePhpQualitySourceReader;

/** Inspects php-test-tooling as an industry quality concern. */
final class EnginePhpTestToolingAnalyzer implements EngineAnalyzerInterface
{
    /** Returns the independent analyzer identity. */
    public function name(): string
    {
        return 'php-test-tooling';
    }

    /** Inspects declared native-tooling capabilities without executing target code. */
    public function inspect(string $target): EngineAnalyzerResult
    {
        if ([] === new EnginePhpQualitySourceReader()->paths($target)) {
            return $this->assessment('not-applicable', 'No executable production PHP source was discovered under src/.');
        }

        $composerPath = $target . '/composer.json';
        if (!is_file($composerPath)) {
            return $this->assessment('review', 'Executable PHP source requires composer.json with the canonical PHPUnit tooling contract.');
        }

        $composer = json_decode((string) file_get_contents($composerPath), true);
        if (!is_array($composer)) {
            return $this->assessment('incomplete', 'composer.json is invalid.');
        }

        $hits = [];
        $requireDev = is_array($composer['require-dev'] ?? null) ? $composer['require-dev'] : [];
        if (!array_key_exists('phpunit/phpunit', $requireDev)) {
            $hits[] = 'composer.json:require-dev is missing phpunit/phpunit.';
        }

        $configPath = null;
        foreach (['phpunit.xml', 'phpunit.xml.dist'] as $candidate) {
            if (is_file($target . '/' . $candidate)) {
                $configPath = $target . '/' . $candidate;
                break;
            }
        }

        $config = '';
        if (null === $configPath) {
            $hits[] = 'Missing repository-owned phpunit.xml or phpunit.xml.dist.';
        } else {
            $config = (string) file_get_contents($configPath);
            if (!$this->hasSourceDirectory($config, 'src')) {
                $hits[] = 'PHPUnit configuration does not explicitly include src/ in the source coverage population.';
            }
            if (1 === preg_match('/includeUncoveredFiles\s*=\s*["\']false["\']/i', $config)) {
                $hits[] = 'PHPUnit coverage explicitly excludes completely uncovered source files.';
            }
        }

        $scripts = is_array($composer['scripts'] ?? null) ? $composer['scripts'] : [];
        $commands = $this->scriptCommands($scripts);
        $ordinaryPhpUnit = false;
        $persistentTextCoverage = 1 === preg_match('/<text\\b[^>]*\\boutputFile\\s*=/i', $config);
        $branchCoverage = 1 === preg_match('/\b(?:branchCoverage|pathCoverage)\s*=\s*["\']true["\']/i', $config);

        foreach ($commands as $command) {
            $normalized = strtolower($command);
            if (str_contains($normalized, 'phpunit') && !str_contains($normalized, 'coverage')) {
                $ordinaryPhpUnit = true;
            }
            if (str_contains($normalized, 'phpunit') && 1 === preg_match('/--coverage-text(?:=|\\s+)[^\\s]+/i', $command)) {
                $persistentTextCoverage = true;
            }
            if (str_contains($normalized, '--branch-coverage') || str_contains($normalized, '--path-coverage')) {
                $branchCoverage = true;
            }
        }

        if (!$ordinaryPhpUnit) {
            $hits[] = 'Composer scripts do not expose ordinary PHPUnit execution.';
        }
        if (!$persistentTextCoverage) {
            $hits[] = 'Composer/PHPUnit configuration does not expose a persistent PHPUnit text coverage summary.';
        }
        if (!$branchCoverage) {
            $hits[] = 'Branch coverage is not enabled by PHPUnit configuration or coverage execution options.';
        }

        return [] === $hits
            ? $this->assessment('meets-target', 'PHPUnit tooling, source filtering, branch instrumentation, and persistent text coverage summary are configured.')
            : $this->assessment('review', 'Canonical PHPUnit testing tooling contract is incomplete.', $hits);
    }

    private function hasSourceDirectory(string $config, string $directory): bool
    {
        if (1 !== preg_match('/<source\b.*?<\/source>/is', $config, $source)) {
            return false;
        }

        if (1 !== preg_match('/<include\b.*?<\/include>/is', $source[0], $include)) {
            return false;
        }

        return 1 === preg_match(
            '#<directory\b[^>]*>\s*(?:\./)?' . preg_quote($directory, '#') . '/?\s*</directory>#i',
            $include[0],
        );
    }

    /**
     * @param array<array-key, mixed> $scripts
     *
     * @return list<string>
     */
    private function scriptCommands(array $scripts): array
    {
        $commands = [];
        $walk = static function (mixed $value) use (&$commands, &$walk): void {
            if (is_string($value)) {
                $commands[] = $value;

                return;
            }
            if (is_array($value)) {
                foreach ($value as $item) {
                    $walk($item);
                }
            }
        };

        foreach ($scripts as $script) {
            $walk($script);
        }

        return $commands;
    }

    /** @param list<string> $details */
    private function assessment(string $state, string $summary, array $details = [], string $severity = 'high'): EngineAnalyzerResult
    {
        return new EngineQualityAssessmentBuilder()->build($this->name(), 'Canon039', 'testing', $state, $summary, $details, severity: $severity, remediation: 'Review the applicable configuration and correct missing or unsafe settings.', confidence: 0.8);
    }
}
