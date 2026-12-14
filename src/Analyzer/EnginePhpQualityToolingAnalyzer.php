<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Builder\EngineQualityAssessmentBuilder;

/** Inspects php-quality-tooling as an industry quality concern. */
final class EnginePhpQualityToolingAnalyzer implements EngineAnalyzerInterface
{
    /**
     * Returns the independent inspection identity.
     */
    public function name(): string
    {
        return 'php-quality-tooling';
    }

    /**
     * Inspects configuration and source evidence without executing target code.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $path = $target . '/composer.json';
        if (!is_file($path)) {
            return $this->assessment('not-applicable', 'Target has no composer.json.');
        }

        $composer = json_decode((string) file_get_contents($path), true);
        if (!is_array($composer)) {
            return $this->assessment('incomplete', 'composer.json is invalid.');
        }

        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];
        $autoload = is_array($composer['autoload'] ?? null) ? $composer['autoload'] : [];
        if (!array_key_exists('php', $require) && [] === $autoload) {
            return $this->assessment('not-applicable', 'Target does not look like a PHP package.');
        }

        $requireDev = is_array($composer['require-dev'] ?? null) ? $composer['require-dev'] : [];
        $scripts = is_array($composer['scripts'] ?? null) ? $composer['scripts'] : [];
        $hits = [];

        foreach (['friendsofphp/php-cs-fixer', 'phpstan/phpstan'] as $package) {
            if (!array_key_exists($package, $requireDev)) {
                $hits[] = 'composer.json:require-dev is missing ' . $package;
            }
        }

        if (!is_file($target . '/.php-cs-fixer.dist.php') && !is_file($target . '/.php-cs-fixer.php')) {
            $hits[] = 'Missing PHP-CS-Fixer config.';
        }
        $phpStanConfig = array_any(['phpstan.neon', 'phpstan.neon.dist', 'phpstan.dist.neon'], fn($file) => is_file($target . '/' . $file));
        if (!$phpStanConfig && [] !== (glob($target . '/.gating/quality/*/php/phpstan.neon') ?: [])) {
            $phpStanConfig = true;
        }
        if (!$phpStanConfig) {
            $hits[] = 'Missing PHPStan config.';
        }

        $scriptText = strtolower(json_encode($scripts, JSON_UNESCAPED_SLASHES) ?: '');
        if (!str_contains($scriptText, 'php-cs-fixer')) {
            $hits[] = 'Composer scripts do not expose PHP-CS-Fixer.';
        }
        if (!str_contains($scriptText, 'phpstan')) {
            $hits[] = 'Composer scripts do not expose PHPStan.';
        }

        return [] === $hits
            ? $this->assessment('meets-target', 'Repository-local PHP-CS-Fixer and PHPStan tooling is declared; execution and external verification are not proven by this inspection.')
            : $this->assessment('review', 'Mandatory PHP quality tooling contract is incomplete.', $hits);
    }

    /** @param list<string> $details */
    private function assessment(string $state, string $summary, array $details = [], string $severity = 'high'): EngineAnalyzerResult
    {
        return new EngineQualityAssessmentBuilder()->build($this->name(), 'Canon029', 'tooling', $state, $summary, $details, severity: $severity, remediation: 'Review the applicable configuration and correct missing or unsafe settings.', confidence: 0.8);
    }
}
