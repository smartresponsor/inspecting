<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Builder\EngineQualityAssessmentBuilder;
use App\Inspecting\Reader\EnginePhpQualitySourceReader;
use App\Inspecting\Reader\EngineSourcePathReader;

/** Inspects symfony-container-reuse as an industry quality concern. */
final class EngineSymfonyContainerReuseAnalyzer implements EngineAnalyzerInterface
{
    /**
     * Returns the independent inspection identity.
     */
    public function name(): string
    {
        return 'symfony-container-reuse';
    }

    /**
     * Inspects configuration and source evidence without executing target code.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $composerPath = $target . '/composer.json';
        $kernelPath = is_file($target . '/app/Kernel.php')
            ? $target . '/app/Kernel.php'
            : $target . '/src/Kernel.php';
        if (!is_file($composerPath) || !is_file($kernelPath)) {
            return $this->assessment('not-applicable', 'Target is not a standalone Symfony kernel application.');
        }

        $composer = json_decode((string) file_get_contents($composerPath), true);
        if (!is_array($composer)) {
            return $this->assessment('incomplete', 'composer.json is invalid.');
        }
        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];
        if (!array_key_exists('symfony/framework-bundle', $require)) {
            return $this->assessment('not-applicable', 'Target does not use Symfony FrameworkBundle.');
        }

        $hits = [];
        $warnings = [];
        foreach ($this->runtimePhpFiles($target) as $file) {
            $contents = new EnginePhpQualitySourceReader()->read($target, $file);
            $relative = $file;
            foreach (['cache:clear', 'cache:warmup', '->reboot('] as $needle) {
                if (str_contains($contents, $needle)) {
                    $hits[] = $relative . ' contains request/runtime container invalidation token ' . $needle;
                }
            }
            if (1 === preg_match('/new\s+Kernel\s*\(\s*[\'\"]dev[\'\"]\s*,\s*true\s*\)/i', $contents)) {
                $hits[] = $relative . ' hardcodes a dev/debug kernel in runtime code.';
            }
        }

        $kernel = new EnginePhpQualitySourceReader()->read($target, str_ends_with($kernelPath, '/app/Kernel.php') ? 'app/Kernel.php' : 'src/Kernel.php');
        if (str_contains($kernel, 'function getContainerClass(')) {
            $warnings[] = 'Kernel overrides getContainerClass(); verify that container identity is stable and not request/time/random dependent.';
        }
        if (1 === preg_match('/function\s+getCacheDir\s*\([^)]*\).*?(?:request|uniqid|random|microtime|time\s*\()/is', $kernel)) {
            $hits[] = 'Kernel cache directory appears to depend on request/time/random state.';
        }

        $high = $this->assessment([] === $hits ? 'meets-target' : 'review', 'Known request-time container invalidation or unstable cache identity candidate.', $hits);
        $medium = $this->assessment([] === $warnings ? 'meets-target' : 'review', 'Symfony container identity customization requires stability review.', $warnings, 'medium');

        return new EngineAnalyzerResult($this->name(), [...$high->findings, ...$medium->findings], [
            'assessment' => [] === $hits && [] === $warnings ? 'meets-target' : 'review',
            'invalidationCandidates' => count($hits),
            'customIdentityCandidates' => count($warnings),
        ]);
    }

    /** @return list<string> */
    private function runtimePhpFiles(string $target): array
    {
        $reader = new EngineSourcePathReader();
        $files = array_column($reader->collect($target, $reader->existingRoots($target, ['src', 'public']), ['php'], true), 'path');
        if (is_file($target . '/app/Kernel.php')) {
            if (is_link($target . '/app') || is_link($target . '/app/Kernel.php')) {
                throw new \RuntimeException('Aliased runtime kernel path.');
            }
            $files[] = 'app/Kernel.php';
        }
        if (count($files) > 5000) {
            throw new \RuntimeException('Runtime source inventory exceeds evidence budget.');
        }

        return $files;
    }

    /** @param list<string> $details */
    private function assessment(string $state, string $summary, array $details = [], string $severity = 'high'): EngineAnalyzerResult
    {
        return new EngineQualityAssessmentBuilder()->build($this->name(), 'Canon035', 'performance', $state, $summary, $details, severity: $severity, remediation: 'Review the applicable configuration and correct missing or unsafe settings.', confidence: 0.8);
    }
}
