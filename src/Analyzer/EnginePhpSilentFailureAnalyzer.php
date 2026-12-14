<?php

declare(strict_types=1);

namespace App\Inspecting\Analyzer;

use App\Inspecting\Contract\EngineAnalyzerInterface;
use App\Inspecting\Reader\EnginePhpQualitySourceReader;
use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\ValueObject\EngineFinding;
use PhpParser\NodeFinder;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Nop;
use PhpParser\ParserFactory;

/** Reports legacy SilentFailure candidates as quality findings. */
final class EnginePhpSilentFailureAnalyzer implements EngineAnalyzerInterface
{
    /** Returns the independent inspection identity. */
    public function name(): string
    {
        return 'php-silent-failure';
    }

    /** Inspects production PHP source without executing it. */
    public function inspect(string $target): EngineAnalyzerResult
    {
        $reader = new EnginePhpQualitySourceReader();
        $hard = [];
        $semantic = [];
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach ($reader->paths($target) as $file) {
            $contents = $reader->read($target, $file);
            $nodes = $parser->parse($contents) ?? [];
            foreach ($finder->findInstanceOf($nodes, Catch_::class) as $catch) {
                if (array_all($catch->stmts, static fn($statement): bool => $statement instanceof Nop)) {
                    $hard[] = $file . ' contains an empty catch block.';
                    break;
                }
            }
            if (1 === preg_match('/catch\s*\([^)]*\)\s*\{\s*return\s+(?:null|false|\[\])\s*;\s*\}/s', $contents)) {
                $semantic[] = $file . ' catches an exception and returns an empty success-like value.';
            }
        }

        $findings = [];
        foreach (['hard' => $hard, 'semantic' => $semantic] as $kind => $messages) {
            foreach ($messages as $message) {
                $file = explode(' contains ', $message, 2)[0];
                if ('semantic' === $kind) {
                    $file = explode(' catches ', $message, 2)[0];
                }
                $findings[] = new EngineFinding(
                    source: $this->name(),
                    rule: 'reliability.php-silent-failure',
                    category: 'reliability',
                    severity: 'hard' === $kind ? 'high' : 'medium',
                    confidence: 'hard' === $kind ? 0.9 : 0.6,
                    message: $message,
                    evidence: ['legacy_canon' => 'Canon011', 'candidate_kind' => $kind],
                    file: $file,
                    remediation: 'Make required failures observable and review legitimate fallbacks.',
                );
            }
        }

        return new EngineAnalyzerResult($this->name(), $findings);
    }
}
