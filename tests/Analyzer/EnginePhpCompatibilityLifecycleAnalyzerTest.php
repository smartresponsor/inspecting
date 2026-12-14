<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\Analyzer\EnginePhpCompatibilityLifecycleAnalyzer;
use App\Inspecting\Inspector\EngineInspector;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EnginePhpCompatibilityLifecycleAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/inspecting-compatibility-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testMissingSourceIsValid(): void
    {
        self::assertSame([], $this->inspect()->findings);
    }

    public function testEmptySourceIsValid(): void
    {
        mkdir($this->root . '/src');
        self::assertSame([], $this->inspect()->findings);
    }

    public function testAllLegacyFilenameCandidatesAndScope(): void
    {
        foreach (['LegacyService', 'CompatibilityWrapper', 'CompatBridge', 'AliasResolver'] as $name) {
            $this->file('src/Service/nested/' . $name . '.php', '<?php throw new \\RuntimeException("never execute");');
        }
        $this->file('src/Service/legacy.php', '<?php');
        $this->file('src/Service/Ordinary.php', '<?php class Legacy {}');
        $this->file('src/Service/Legacy.py', 'class Legacy: pass');
        $this->file('tool/Legacy.php', '<?php');
        $result = $this->inspect();
        self::assertSame('php-compatibility-lifecycle', $result->analyzer);
        self::assertCount(4, $result->findings);
        self::assertSame(4, $result->metrics['candidates']);
        foreach ($result->findings as $finding) {
            self::assertSame('architecture.php-compatibility-lifecycle', $finding->rule);
            self::assertSame('Canon016', $finding->evidence['legacy_canon']);
            self::assertNotNull($finding->file);
            self::assertLessThan(1.0, $finding->confidence);
            self::assertFalse($finding->autofixable);
        }
    }

    public function testRecognizedMarkersSuppressOnlyLegacyCandidate(): void
    {
        foreach (['@DEPRECATED', 'compatibility-lifecycle', 'compatibility_lifecycle', 'compatibility lifecycle', 'removal-condition', 'removal_condition', 'removal condition'] as $index => $marker) {
            $this->file('src/Legacy' . $index . '.php', '<?php // ' . $marker);
        }
        $this->file('src/LegacyWithout.php', '<?php // deprecated');
        $result = $this->inspect();
        self::assertCount(1, $result->findings);
        self::assertSame('src/LegacyWithout.php', $result->findings[0]->file);
        self::assertSame(8, $result->metrics['candidates']);
    }

    public function testMalformedSourceRootIsAnAnalyzerFailure(): void
    {
        $this->file('src', 'not a directory');
        $report = new EngineInspector([new EnginePhpCompatibilityLifecycleAnalyzer()])->inspect($this->root, ['php-compatibility-lifecycle']);
        self::assertSame([], $report->analyzers);
        self::assertArrayHasKey('php-compatibility-lifecycle', $report->analyzerFailures);
    }

    public function testOversizedCandidateFailsRatherThanReportingClean(): void
    {
        $this->file('src/Legacy.php', str_repeat(' ', 4_194_305));
        $this->expectException(\RuntimeException::class);
        $this->inspect();
    }

    private function inspect(): \App\Inspecting\ValueObject\EngineAnalyzerResult
    {
        return new EnginePhpCompatibilityLifecycleAnalyzer()->inspect($this->root);
    }

    private function file(string $relative, string $source): void
    {
        $path = $this->root . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $source);
    }
}
