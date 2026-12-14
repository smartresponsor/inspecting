<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Builder\EngineQualityAssessmentBuilder;

/** Inspects gitignore-baseline as an industry quality concern. */
final class EngineGitignoreBaselineAnalyzer implements EngineAnalyzerInterface
{
    /**
     * Returns the independent inspection identity.
     */
    public function name(): string
    {
        return 'gitignore-baseline';
    }

    /**
     * Inspects configuration and source evidence without executing target code.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $path = $target . '/.gitignore';
        if (!is_file($path)) {
            return $this->assessment('review', 'Repository has no .gitignore.');
        }

        $raw = file_get_contents($path);
        if (false === $raw) {
            return $this->assessment('incomplete', 'Repository .gitignore is unreadable.');
        }
        $text = strtolower(str_replace('\\', '/', implode("\n", array_filter(preg_split('/\R/', $raw) ?: [], static fn(string $line): bool => !str_starts_with(ltrim($line), '#') && !str_starts_with(ltrim($line), '!')))));
        $categories = [
            'dependency tree' => ['/vendor/', 'vendor/'],
            'runtime/cache' => ['/var/', '/var/cache', 'var/cache'],
            'local environment' => ['.env.local', '.env.*.local'],
            'quality/test cache' => ['.phpunit', '.php-cs-fixer.cache', 'phpstan'],
            'IDE state' => ['.idea/', '.vscode/'],
            'OS noise' => ['.ds_store', 'thumbs.db'],
        ];
        if (is_file($target . '/package.json')) {
            $categories['Node dependency tree'] = ['node_modules'];
        }

        $missing = [];
        foreach ($categories as $category => $patterns) {
            if (!$this->containsAny($text, $patterns)) {
                $missing[] = 'Missing ignore coverage for ' . $category . '.';
            }
        }

        return [] === $missing
            ? $this->assessment('meets-target', '.gitignore contains recognized repository-noise baseline patterns (not effective ignore proof).')
            : $this->assessment('review', '.gitignore baseline is incomplete.', $missing, 'medium');
    }

    /** @param list<string> $patterns */
    private function containsAny(string $text, array $patterns): bool
    {
        return array_any($patterns, fn($pattern) => str_contains($text, strtolower($pattern)));
    }

    /** @param list<string> $details */
    private function assessment(string $state, string $summary, array $details = [], string $severity = 'high'): EngineAnalyzerResult
    {
        return new EngineQualityAssessmentBuilder()->build($this->name(), 'Canon034', 'repository-hygiene', $state, $summary, $details, severity: $severity, remediation: 'Review the applicable configuration and correct missing or unsafe settings.', confidence: 0.8);
    }
}
