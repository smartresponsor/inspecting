<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Analyzer\EngineTypeScriptToolingAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EngineTypeScriptToolingAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/gating-canon015-typescript-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testAbsentAndEmptyToolingRootsPass(): void
    {
        self::assertSame([], $this->check()->findings);
        mkdir($this->root . '/tools');
        $this->file('scripts/readme.txt', 'not source');
        self::assertSame([], $this->check()->findings);
    }

    public function testOneShotFunctionsAndProductionClassesPass(): void
    {
        $this->file('tool/migrate.ts', 'function migrate() { return 1; } migrate();');
        $this->file('src/Parser/invoice.ts', 'class InvoiceParser {}');
        $this->file('scripts/foreign.php', '<?php class InvoiceParser {}');
        self::assertSame([], $this->check()->findings);
    }

    public function testAllToolingRootsAreInspected(): void
    {
        foreach (['tool', 'tools', 'script', 'scripts'] as $root) {
            $this->file($root . '/nested/invoice.ts', 'class InvoiceParser {}');
        }
        $result = $this->check();
        self::assertCount(4, $result->findings);
        self::assertStringContainsString('InvoiceParser', implode(' | ', array_map(static fn($finding): string => $finding->message, $result->findings)));
    }

    public function testReusableDeclarationCandidates(): void
    {
        $this->file('tool/types.ts', 'class InvoiceParser {} const OrderResolver = class {}; interface Item {} enum State {Ready} type Contract = string;');
        $result = $this->check();
        self::assertCount(5, $result->findings);
    }

    public function testMalformedSelectedSourceFails(): void
    {
        $this->file('tools/invalid.ts', 'class {');
        $this->expectException(\RuntimeException::class);
        $this->check();
    }

    public function testMalformedRootFails(): void
    {
        $this->file('tools', 'not a directory');
        $this->expectException(\RuntimeException::class);
        $this->check();
    }

    public function testIndependentSelection(): void
    {
        self::assertSame('typescript-tooling', new EngineTypeScriptToolingAnalyzer()->name());
    }

    private function file(string $path, string $content): void
    {
        $file = $this->root . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0700, true);
        }
        file_put_contents($file, $content);
    }

    private function check(): EngineAnalyzerResult
    {
        return new EngineTypeScriptToolingAnalyzer()->inspect($this->root);
    }
}
