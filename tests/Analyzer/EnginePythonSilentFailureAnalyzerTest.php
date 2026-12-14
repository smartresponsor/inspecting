<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Analyzer\EnginePythonSilentFailureAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EnginePythonSilentFailureAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/gating-canon011-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/src/app', 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testInertPythonHandlerFailsWithLocation(): void
    {
        $result = $this->scan("try:\n    operation()\nexcept Exception:\n    # explanation alone does not handle failure\n    pass\n");
        self::assertSame('high', $result->findings[0]->severity);
        self::assertSame('python-silent-failure', $result->analyzer);
        self::assertSame(['src/app/example.py:3 contains an inert Python exception handler.'], array_map(static fn($finding): string => $finding->message, $result->findings));
    }

    public function testEmptyFallbackWarnsForReview(): void
    {
        $result = $this->scan("def load():\n    try:\n        return operation()\n    except Exception:\n        return None\n");
        self::assertSame('medium', $result->findings[0]->severity);
        self::assertStringContainsString('src/app/example.py:4', $result->findings[0]->message);
    }

    public function testPropagationPassesWithoutExecutingSource(): void
    {
        $result = $this->scan("raise RuntimeError('must not execute')\ntry:\n    operation()\nexcept Exception:\n    raise\n");
        self::assertSame([], $result->findings);
    }

    public function testParseFailureIsNotGreen(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot parse src/app/example.py');
        $this->scan("def invalid(:\n");
    }

    public function testMissingEmptyAndEscapingRootsFailClosed(): void
    {
        foreach ([[], ['missing'], ['src/app'], ['../outside'], 'src/app', null] as $roots) {
            $this->assertRejected(fn() => $this->rule($roots));
        }
    }

    public function testPythonRuleDoesNotInspectPhp(): void
    {
        file_put_contents($this->root . '/src/example.php', '<?php try { operation(); } catch (Exception $error) {}');
        $result = $this->scan("try:\n    operation()\nexcept Exception:\n    ...\n");
        self::assertSame('high', $result->findings[0]->severity);
        self::assertSame(['src/app/example.py:3 contains an inert Python exception handler.'], array_map(static fn($finding): string => $finding->message, $result->findings));
        self::assertSame([], $this->scan("try:\n    operation()\nexcept Exception:\n    raise\n")->findings);
    }

    private function scan(string $source): EngineAnalyzerResult
    {
        file_put_contents($this->root . '/src/app/example.py', $source);

        return $this->rule(['src/app']);
    }

    private function rule(mixed $roots): EngineAnalyzerResult
    {
        file_put_contents($this->root . '/.inspecting-source-roots.json', json_encode(['python' => $roots], JSON_THROW_ON_ERROR));

        return new EnginePythonSilentFailureAnalyzer()->inspect($this->root);
    }
    private function assertRejected(callable $inspect): void
    {
        try {
            $inspect();
            self::fail('Invalid inspection scope or source cannot be clean.');
        } catch (\RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
    }

}
