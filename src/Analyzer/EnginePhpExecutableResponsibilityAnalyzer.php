<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\Exception\EngineAnalyzerUnavailable;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;

/**
 * Reports executable size as an advisory responsibility signal, not an architecture violation.
 */
final readonly class EnginePhpExecutableResponsibilityAnalyzer implements EngineAnalyzerInterface
{
    private const array ROOTS = ['Command', 'Runner', 'Handler', 'Invoker'];

    public function __construct(private int $maxLines = 650)
    {
        if ($maxLines < 1) {
            throw new \InvalidArgumentException('Executable review threshold must be positive.');
        }
    }

    public function name(): string
    {
        return 'php-executable-responsibility';
    }

    public function inspect(string $target): EngineAnalyzerResult
    {
        $target = realpath($target) ?: throw new \InvalidArgumentException('Missing inspection target.');
        if (!is_dir($target . '/src')) {
            throw new EngineAnalyzerUnavailable('No src directory.');
        }

        $findings = [];
        $files = 0;
        $maxObservedLines = 0;
        foreach (self::ROOTS as $role) {
            $root = $target . '/src/' . $role;
            if (is_link($root)) {
                throw new \RuntimeException('Aliased executable root: ' . $role);
            }
            if (!is_dir($root)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $entry) {
                if (!$entry instanceof \SplFileInfo || 'php' !== $entry->getExtension()) {
                    continue;
                }
                if ($entry->isLink() || !$entry->isFile()) {
                    throw new \RuntimeException('Aliased or nonregular executable source.');
                }

                $path = $entry->getPathname();
                $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($target) + 1));
                $lines = file($path, FILE_IGNORE_NEW_LINES);
                if (false === $lines) {
                    throw new \RuntimeException('Cannot read executable source: ' . $relative);
                }

                ++$files;
                $count = count($lines);
                $maxObservedLines = max($maxObservedLines, $count);
                if ($count <= $this->maxLines) {
                    continue;
                }
                $findings[] = new EngineFinding(
                    source: $this->name(),
                    rule: 'architecture.executable-responsibility-size',
                    category: 'maintainability',
                    severity: 'medium',
                    confidence: 0.6,
                    message: sprintf('%s has %d lines; review orchestration versus subordinate responsibilities.', $relative, $count),
                    evidence: ['lines' => $count, 'threshold' => $this->maxLines, 'role' => $role, 'legacy_canon' => 'Canon014'],
                    file: $relative,
                    remediation: 'Review stable subordinate responsibilities before extracting typed collaborators; size alone is not a violation.',
                );
            }
        }

        usort($findings, static fn(EngineFinding $a, EngineFinding $b): int => strcmp($a->file ?? '', $b->file ?? ''));

        return new EngineAnalyzerResult($this->name(), $findings, [
            'files' => $files,
            'maxObservedLines' => $maxObservedLines,
            'reviewThreshold' => $this->maxLines,
        ]);
    }
}
