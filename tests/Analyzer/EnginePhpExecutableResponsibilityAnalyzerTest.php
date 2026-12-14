<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\Analyzer\EnginePhpExecutableResponsibilityAnalyzer;
use App\Inspecting\Exception\EngineAnalyzerUnavailable;
use PHPUnit\Framework\TestCase;

final class EnginePhpExecutableResponsibilityAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/inspecting-executable-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/src', 0700, true);
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            if (!$entry instanceof \SplFileInfo) {
                continue;
            }
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($this->root);
    }

    public function testDefaultThresholdAndAllLegacyRoleRoots(): void
    {
        foreach (['Command', 'Runner', 'Handler', 'Invoker'] as $role) {
            $this->file($role . '/Example.php', 651);
        }
        $this->file('Command/AtLimit.php', 650);
        $this->file('Service/Ignored.php', 900);
        $result = (new EnginePhpExecutableResponsibilityAnalyzer())->inspect($this->root);
        self::assertSame('php-executable-responsibility', $result->analyzer);
        self::assertCount(4, $result->findings);
        self::assertSame(5, $result->metrics['files']);
        foreach ($result->findings as $finding) {
            self::assertSame('architecture.executable-responsibility-size', $finding->rule);
            self::assertSame('Canon014', $finding->evidence['legacy_canon']);
            self::assertSame(651, $finding->evidence['lines']);
            self::assertSame(650, $finding->evidence['threshold']);
            self::assertNotNull($finding->file);
            self::assertLessThan(1.0, $finding->confidence);
            self::assertFalse($finding->autofixable);
        }
    }

    public function testCustomThresholdAndNoExecution(): void
    {
        $this->file('Runner/nested/Run.php', 3);
        $result = (new EnginePhpExecutableResponsibilityAnalyzer(2))->inspect($this->root);
        self::assertCount(1, $result->findings);
        self::assertSame('src/Runner/nested/Run.php', $result->findings[0]->file);
        self::assertSame(2, $result->metrics['reviewThreshold']);
    }

    public function testMissingSourceIsUnavailable(): void
    {
        rmdir($this->root . '/src');
        $this->expectException(EngineAnalyzerUnavailable::class);
        (new EnginePhpExecutableResponsibilityAnalyzer())->inspect($this->root);
    }

    public function testInvalidThresholdIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new EnginePhpExecutableResponsibilityAnalyzer(0);
    }

    private function file(string $relative, int $lines): void
    {
        $path = $this->root . '/src/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, "<?php throw new \\RuntimeException('never execute');\n" . str_repeat("// line\n", $lines - 1));
    }
}
