<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Builder\EngineQualityAssessmentBuilder;

/** Inspects behavioral-ui-test-tooling as an industry quality concern. */
final class EngineBehavioralUiTestToolingAnalyzer implements EngineAnalyzerInterface
{
    /** Returns the independent analyzer identity. */
    public function name(): string
    {
        return 'behavioral-ui-test-tooling';
    }

    /** Inspects declared native-tooling capabilities without executing target code. */
    public function inspect(string $target): EngineAnalyzerResult
    {
        if (!$this->isSymfonyApplication($target)) {
            return $this->assessment('not-applicable', 'No standalone Symfony application runtime was detected.');
        }

        $hits = [];
        $composerPath = $target . '/composer.json';
        $composer = is_file($composerPath) ? json_decode((string) file_get_contents($composerPath), true) : null;
        if (!is_array($composer)) {
            return $this->assessment('review', 'Standalone Symfony applications require composer.json with the canonical behavioral/UI testing contract.');
        }
        if ('enveloping/envelope' === ($composer['name'] ?? null)) {
            return $this->assessment('not-applicable', 'Enveloping is a headless foundation; its standalone runtime exists for container verification and debugging, not browser/UI behavior.');
        }

        $requireDev = is_array($composer['require-dev'] ?? null) ? $composer['require-dev'] : [];
        $hasSymfonyTestPack = array_key_exists('symfony/test-pack', $requireDev);
        $hasUnpackedSymfonyTestPack = array_key_exists('symfony/browser-kit', $requireDev)
            && array_key_exists('symfony/css-selector', $requireDev);
        if (!$hasSymfonyTestPack && !$hasUnpackedSymfonyTestPack) {
            $hits[] = 'composer.json:require-dev must provide symfony/test-pack or its unpacked browser-kit/css-selector capabilities.';
        }
        if (!array_key_exists('symfony/panther', $requireDev)) {
            $hits[] = 'composer.json:require-dev is missing symfony/panther.';
        }

        $composerScripts = $this->flattenScripts(is_array($composer['scripts'] ?? null) ? $composer['scripts'] : []);
        if (!$this->containsCommand($composerScripts, 'phpunit')) {
            $hits[] = 'Composer scripts do not expose PHPUnit/Symfony application test execution.';
        }

        $packagePath = $target . '/package.json';
        $package = is_file($packagePath) ? json_decode((string) file_get_contents($packagePath), true) : null;
        if (!is_array($package)) {
            $hits[] = 'Missing valid package.json with repository-local Playwright tooling.';
        } else {
            $devDependencies = is_array($package['devDependencies'] ?? null) ? $package['devDependencies'] : [];
            if (!array_key_exists('@playwright/test', $devDependencies)) {
                $hits[] = 'package.json:devDependencies is missing @playwright/test.';
            }

            $npmScripts = $this->flattenScripts(is_array($package['scripts'] ?? null) ? $package['scripts'] : []);
            if (!$this->containsCommand($npmScripts, 'playwright test')) {
                $hits[] = 'package.json scripts do not expose Playwright test execution.';
            }
        }
        $playwrightConfig = array_any(['playwright.config.ts', 'playwright.config.js', 'playwright.config.mts', 'playwright.config.mjs', 'playwright.config.cts', 'playwright.config.cjs'], fn($candidate) => is_file($target . '/' . $candidate));
        if (!$playwrightConfig) {
            $hits[] = 'Missing repository-owned Playwright configuration.';
        }

        return [] === $hits
            ? $this->assessment('meets-target', 'Symfony testing capabilities, Panther, and Playwright tooling are configured.')
            : $this->assessment('review', 'Canonical behavioral/UI testing tooling contract is incomplete.', $hits);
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

    /** @param array<array-key, mixed> $scripts
     * @return list<string>
     */
    private function flattenScripts(array $scripts): array
    {
        $commands = [];
        $walk = static function (mixed $value) use (&$commands, &$walk): void {
            if (is_string($value)) {
                $commands[] = strtolower($value);
            } elseif (is_array($value)) {
                foreach ($value as $item) {
                    $walk($item);
                }
            }
        };
        foreach ($scripts as $value) {
            $walk($value);
        }

        return $commands;
    }

    /** @param list<string> $commands */
    private function containsCommand(array $commands, string $needle): bool
    {
        return array_any($commands, fn($command) => str_contains($command, $needle));
    }

    /** @param list<string> $details */
    private function assessment(string $state, string $summary, array $details = [], string $severity = 'high'): EngineAnalyzerResult
    {
        return new EngineQualityAssessmentBuilder()->build($this->name(), 'Canon041', 'testing', $state, $summary, $details, severity: $severity, remediation: 'Review the applicable configuration and correct missing or unsafe settings.', confidence: 0.8);
    }
}
