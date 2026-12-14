<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\Analyzer\EnginePhpToolingAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EnginePhpToolingAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/inspecting-php-tooling-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testEmptyAndOneShotScope(): void
    {
        self::assertSame([], new EnginePhpToolingAnalyzer()->inspect($this->root)->findings);
        $this->file('tool/migrate.php', '<?php function migrate() {}');
        $this->file('src/Parser/Example.php', "<?php\nnamespace App\\Parser; class Example {}");
        self::assertSame([], new EnginePhpToolingAnalyzer()->inspect($this->root)->findings);
    }

    public function testLegacyNamedTypesAndStubExclusions(): void
    {
        foreach (['tool', 'tools', 'script', 'scripts'] as $root) {
            $this->file($root . '/nested/Example.php', "<?php\nnamespace App\\Example; class Example {}");
        }
        $this->file('tool/stubs/Template.php', "<?php\nnamespace App\\Example; class Template {}");
        $this->file('tool/Template.stub.php', "<?php\nnamespace App\\Example; class Template {}");
        $result = new EnginePhpToolingAnalyzer()->inspect($this->root);
        self::assertCount(4, $result->findings);
        foreach ($result->findings as $finding) {
            self::assertSame('architecture.php-tooling-type', $finding->rule);
            self::assertSame('Canon015', $finding->evidence['legacy_canon']);
            self::assertSame('legacy text heuristic', $finding->evidence['detection']);
            self::assertLessThan(1.0, $finding->confidence);
        }
    }

    public function testInvalidScopeIsAnAnalyzerFailure(): void
    {
        $this->file('tools', 'not a directory');
        $this->expectException(\RuntimeException::class);
        new EnginePhpToolingAnalyzer()->inspect($this->root);
    }

    private function file(string $path, string $content): void
    {
        $file = $this->root . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0700, true);
        }
        file_put_contents($file, $content);
    }
}
