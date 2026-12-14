<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Analyzer\EngineTypeScriptSilentFailureAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EngineTypeScriptSilentFailureAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/gating-011-typescript-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/src/service', 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testInertCatchFailsAndTargetIsNotExecuted(): void
    {
        $this->file("throw new Error('must not execute');\ntry { load(); } catch (error) { /* ignored */ ; }");
        $result = $this->check();
        self::assertSame('high', $result->findings[0]->severity);
        self::assertStringContainsString('load.ts:2 inert catch', implode(' | ', array_map(static fn($finding): string => $finding->message, $result->findings)));
    }

    public function testFallbackCandidatesWarn(): void
    {
        $this->file('function f() { try { load(); } catch { return null; } } load().catch(() => {});');
        $result = $this->check();
        self::assertSame('medium', $result->findings[0]->severity);
        self::assertCount(2, array_map(static fn($finding): string => $finding->message, $result->findings));
    }

    public function testPropagationPassesWithoutExecutingTarget(): void
    {
        $this->file("throw new Error('never execute'); try { load(); } catch (e) { throw e; }");
        file_put_contents($this->root . '/src/service/foreign.py', 'try: pass');
        self::assertSame([], $this->check()->findings);
    }

    public function testInvalidScopeAndParseFailureFailClosed(): void
    {
        $this->file('function broken( {');
        $this->assertRejected(fn() => $this->check());
        $this->file('function load() {}');
        foreach ([null, [], ['missing'], ['src', 'src/service']] as $roots) {
            $this->assertRejected(fn() => $this->check($roots));
        }
    }

    public function testIndependentRegistrySelection(): void
    {
        self::assertSame('typescript-silent-failure', new EngineTypeScriptSilentFailureAnalyzer()->name());
    }

    private function file(string $source): void
    {
        file_put_contents($this->root . '/src/service/load.ts', $source);
    }

    private function check(mixed $roots = ['src/service']): EngineAnalyzerResult
    {
        file_put_contents($this->root . '/.inspecting-source-roots.json', json_encode(['typescript' => $roots], JSON_THROW_ON_ERROR));

        return new EngineTypeScriptSilentFailureAnalyzer()->inspect($this->root);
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
