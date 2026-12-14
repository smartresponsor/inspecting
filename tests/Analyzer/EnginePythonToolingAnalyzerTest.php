<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Analyzer\EnginePythonToolingAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EnginePythonToolingAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/gating-canon015-python-' . bin2hex(random_bytes(8));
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
        $this->file('tool/migrate.py', "def migrate():\n    return 1\nmigrate()\n");
        $this->file('src/Parser/invoice.py', "class InvoiceParser:\n    pass\n");
        $this->file('scripts/foreign.php', '<?php class InvoiceParser {}');
        self::assertSame([], $this->check()->findings);
    }

    public function testAllToolingRootsAreInspected(): void
    {
        foreach (['tool', 'tools', 'script', 'scripts'] as $root) {
            $this->file($root . '/nested/invoice.py', "class InvoiceParser:\n    pass\n");
        }
        $result = $this->check();
        self::assertCount(4, $result->findings);
        self::assertStringContainsString('InvoiceParser', implode(' | ', array_map(static fn($finding): string => $finding->message, $result->findings)));
    }

    public function testReusableDeclarationCandidates(): void
    {
        $this->file('tool/types.py', "class InvoiceParser:\n    pass\nclass OrderResolver:\n    pass\n");
        $result = $this->check();
        self::assertCount(2, $result->findings);
    }

    public function testMalformedSelectedSourceFails(): void
    {
        $this->file('tools/invalid.py', 'class :');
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
        self::assertSame('python-tooling', new EnginePythonToolingAnalyzer()->name());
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
        return new EnginePythonToolingAnalyzer()->inspect($this->root);
    }
}
