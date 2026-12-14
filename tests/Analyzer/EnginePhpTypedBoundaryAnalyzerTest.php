<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\Analyzer\EnginePhpTypedBoundaryAnalyzer;
use App\Inspecting\Analyzer\EnginePythonTypedBoundaryAnalyzer;
use App\Inspecting\Exception\EngineAnalyzerUnavailable;
use App\Inspecting\Inspector\EngineInspector;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EnginePhpTypedBoundaryAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/inspecting-boundary-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/src/Service', 0700, true);
        mkdir($this->root . '/src/Reader', 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testLegacyBroadReturnsAndExplicitScope(): void
    {
        file_put_contents($this->root . '/src/Service/Invoice.php', '<?php class Invoice { public function load(): array { return []; } public function other(): mixed {} }');
        file_put_contents($this->root . '/src/Service/Typed.php', '<?php class Typed { public function load(): Invoice {} }');
        file_put_contents($this->root . '/src/Reader/External.php', '<?php class External { public function load(): array {} }');
        $this->configure('{"php":["src/Service"]}');
        $result = new EnginePhpTypedBoundaryAnalyzer()->inspect($this->root);
        self::assertSame('php-typed-boundary', $result->analyzer);
        self::assertCount(1, $result->findings);
        self::assertSame('src/Service/Invoice.php', $result->findings[0]->file);
        self::assertSame('Canon012', $result->findings[0]->evidence['legacy_canon']);
        self::assertLessThan(1.0, $result->findings[0]->confidence);
    }

    public function testMissingScopeIsUnavailable(): void
    {
        $this->expectException(EngineAnalyzerUnavailable::class);
        new EnginePhpTypedBoundaryAnalyzer()->inspect($this->root);
    }

    public function testInvalidConfiguredScopeIsRejected(): void
    {
        foreach (['{"php":[]}', '{"php":["src"]}', '{"php":["src/Missing"]}', '{"php":["src/Service"]}', '{"php":null}', '{"typo":["src/Service"]}'] as $configuration) {
            $this->configure($configuration);
            try {
                new EnginePhpTypedBoundaryAnalyzer()->inspect($this->root);
                self::fail('Invalid configuration must not produce a clean report.');
            } catch (\RuntimeException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
    }

    public function testExplicitUnavailableSelectionIsIncompleteEvenWithAnotherAnalyzer(): void
    {
        file_put_contents($this->root . '/src/Service/Typed.php', '<?php class Typed { public function load(): Invoice {} }');
        $this->configure('{"php":["src/Service"]}');
        $inspector = new EngineInspector([new EnginePhpTypedBoundaryAnalyzer(), new EnginePythonTypedBoundaryAnalyzer()]);
        $implicit = $inspector->inspect($this->root);
        self::assertSame(['php-typed-boundary'], $implicit->analyzers);
        self::assertSame([], $implicit->analyzerFailures);
        $explicit = $inspector->inspect($this->root, ['php-typed-boundary', 'python-typed-boundary']);
        self::assertSame(['php-typed-boundary'], $explicit->analyzers);
        self::assertArrayHasKey('python-typed-boundary', $explicit->analyzerFailures);
    }

    private function configure(string $json): void
    {
        file_put_contents($this->root . '/.inspecting-typed-boundary.json', $json);
    }
}
