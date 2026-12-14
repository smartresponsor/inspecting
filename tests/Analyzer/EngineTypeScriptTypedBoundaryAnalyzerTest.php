<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Analyzer\EngineTypeScriptTypedBoundaryAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EngineTypeScriptTypedBoundaryAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/gating-012-typescript-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/src/service', 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testBroadExplicitContractsWarn(): void
    {
        $this->file('function load(data: any): Record<string, unknown> { return data; }');
        $result = $this->check();
        self::assertCount(2, $result->findings);
    }

    public function testExplicitStructuredContractPassesAndNoOtherRuleRuns(): void
    {
        $this->file("interface Invoice { id: string }
function load(data: Invoice): Invoice { return data; }\ntry { load(); } catch {}\nthrow new Error('never execute');");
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
        self::assertSame('typescript-typed-boundary', new EngineTypeScriptTypedBoundaryAnalyzer()->name());
    }

    private function file(string $source): void
    {
        file_put_contents($this->root . '/src/service/load.ts', $source);
    }

    private function check(mixed $roots = ['src/service']): EngineAnalyzerResult
    {
        file_put_contents($this->root . '/.inspecting-typed-boundary.json', json_encode(['typescript' => $roots], JSON_THROW_ON_ERROR));

        return new EngineTypeScriptTypedBoundaryAnalyzer()->inspect($this->root);
    }
    private function assertRejected(callable $inspect): void
    {
        try {
            $inspect();
            self::fail('Invalid scope or source must not produce a clean report.');
        } catch (\RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
    }

}
