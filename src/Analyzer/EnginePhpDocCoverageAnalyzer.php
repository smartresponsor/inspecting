<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Builder\EngineQualityAssessmentBuilder;
use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Reader\EnginePhpQualitySourceReader;
use PhpParser\NodeFinder;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\ParserFactory;

/**
 * Measures meaningful PHPDoc coverage using attached AST documentation.
 */
final class EnginePhpDocCoverageAnalyzer implements EngineAnalyzerInterface
{
    private const float THRESHOLD = 70.0;
    private const int MAX_EVIDENCE = 25;

    /**
     * Returns the independently selectable inspection identifier.
     */
    public function name(): string
    {
        return 'phpdoc-coverage';
    }

    /**
     * Measures quality and returns independent findings and metrics.
     */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $classTotal = 0;
        $classCovered = 0;
        $methodTotal = 0;
        $methodCovered = 0;
        $methodExcluded = 0;
        $evidence = [];

        $reader = new EnginePhpQualitySourceReader();
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach ($reader->paths($target) as $file) {
            $nodes = $parser->parse($reader->read($target, $file)) ?? [];
            foreach ($finder->findInstanceOf($nodes, ClassLike::class) as $class) {
                if (null === $class->name) {
                    continue;
                }
                ++$classTotal;
                $status = $this->classify($class->getDocComment()?->getText() ?? '');
                $label = $class->name->toString();
                if ('covered' === $status) {
                    ++$classCovered;
                } elseif (count($evidence) < self::MAX_EVIDENCE) {
                    $evidence[] = sprintf('%s::%s [class:%s]', $file, $label, $status);
                }
                foreach ($class->getMethods() as $method) {
                    $name = $method->name->toString();
                    if (!$this->isMethodEligible($method->isPrivate(), $name)) {
                        ++$methodExcluded;
                        continue;
                    }
                    ++$methodTotal;
                    $status = $this->classify($method->getDocComment()?->getText() ?? '');
                    if ('covered' === $status) {
                        ++$methodCovered;
                    } elseif (count($evidence) < self::MAX_EVIDENCE) {
                        $evidence[] = sprintf('%s::%s::%s() [method:%s]', $file, $label, $name, $status);
                    }
                }
            }
        }

        if (0 === $classTotal && 0 === $methodTotal) {
            return $this->assessment('not-applicable', 'No class-like declarations or named methods were discovered.');
        }

        $classCoverage = 0 === $classTotal ? 100.0 : 100.0 * $classCovered / $classTotal;
        $methodCoverage = 0 === $methodTotal ? 100.0 : 100.0 * $methodCovered / $methodTotal;
        $summary = sprintf(
            'PHPDoc coverage: classes %d/%d (%.1f%%), contract methods %d/%d (%.1f%%), excluded trivial/internal methods %d; threshold %.0f%%.',
            $classCovered,
            $classTotal,
            $classCoverage,
            $methodCovered,
            $methodTotal,
            $methodCoverage,
            $methodExcluded,
            self::THRESHOLD,
        );

        $metrics = ['classCovered' => $classCovered, 'classTotal' => $classTotal, 'classPercent' => 0 === $classTotal ? null : $classCoverage, 'methodCovered' => $methodCovered, 'methodTotal' => $methodTotal, 'methodPercent' => 0 === $methodTotal ? null : $methodCoverage, 'methodExcluded' => $methodExcluded, 'threshold' => self::THRESHOLD];
        if ($classCoverage >= self::THRESHOLD && $methodCoverage >= self::THRESHOLD) {
            return $this->assessment('meets-target', $summary, [], $metrics);
        }

        array_unshift($evidence, 'Semantic PHPDoc review and documentation completion are required.');

        return $this->assessment('review', $summary, $evidence, $metrics);
    }

    /**
     * Keeps the documentation denominator focused on externally meaningful behavior rather than implementation noise.
     */
    private function isMethodEligible(bool $private, string $name): bool
    {
        if ($private || str_starts_with($name, '__')) {
            return false;
        }

        return 1 !== preg_match('/^(?:get|set|is|has)[A-Z_]/', $name);
    }

    /**
     * Classifies the legacy documentation description evidence.
     */
    private function classify(string $docBlock): string
    {
        if ('' === trim($docBlock)) {
            return 'missing';
        }

        $descriptionLines = [];
        foreach (preg_split('/\R/', $docBlock) ?: [] as $line) {
            $line = trim($line);
            $line = preg_replace('/^\/\*\*|\*\/$/', '', $line) ?? $line;
            $line = trim(preg_replace('/^\*\s?/', '', $line) ?? $line);
            if ('' === $line || str_starts_with($line, '@')) {
                continue;
            }
            $descriptionLines[] = $line;
        }

        if ([] === $descriptionLines) {
            return 'tags_only';
        }

        $description = trim(implode(' ', $descriptionLines));
        $normalized = strtolower(trim($description, " .:\t\n\r\0\x0B"));
        if (in_array($normalized, ['todo', 'tbd', 'description', 'method description', 'class description', 'getter', 'setter', 'constructor', 'returns value'], true)) {
            return 'placeholder';
        }

        $words = preg_split('/\s+/', $description) ?: [];
        if (strlen($description) < 30 || count(array_filter($words, static fn(string $word): bool => '' !== trim($word))) < 5) {
            return 'too_short';
        }

        return 'covered';
    }

    /**
     * @param list<string> $details
     * @param array<string, int|float|string|bool|null> $metrics
     */
    private function assessment(string $state, string $summary, array $details = [], array $metrics = []): EngineAnalyzerResult
    {
        return new EngineQualityAssessmentBuilder()->build($this->name(), 'Canon031', 'documentation', $state, $summary, $details, $metrics);
    }
}
