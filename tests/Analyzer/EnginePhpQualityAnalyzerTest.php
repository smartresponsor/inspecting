<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\Analyzer\EnginePhpDocCoverageAnalyzer;
use App\Inspecting\Analyzer\EnginePhpPlaceholderAnalyzer;
use App\Inspecting\Analyzer\EnginePhpSilentFailureAnalyzer;
use App\Inspecting\Analyzer\EnginePhpTestCoverageAnalyzer;
use App\Inspecting\Analyzer\EngineBehavioralUiCoverageAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EnginePhpQualityAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/inspecting-quality-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/src', 0700, true);
        mkdir($this->root . '/var/coverage', 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testSilentFailureAndPlaceholderKeepBothCategories(): void
    {
        file_put_contents($this->root . '/src/Example.php', '<?php try { operation(); } catch (Exception $e) {} try { operation(); } catch (Exception $e) { return null; } // TODO finish
        throw new RuntimeException("Not implemented");');
        file_put_contents($this->root . '/src/foreign.py', "try: pass\nexcept: pass");
        foreach ([new EnginePhpSilentFailureAnalyzer(), new EnginePhpPlaceholderAnalyzer()] as $analyzer) {
            $result = $analyzer->inspect($this->root);
            self::assertCount(2, $result->findings);
            self::assertSame('high', $result->findings[0]->severity);
            self::assertSame('medium', $result->findings[1]->severity);
            self::assertSame('src/Example.php', $result->findings[0]->file);
        }
    }

    public function testPhpCommentOnlyCatchIsDetectedWithoutMatchingStringLiterals(): void
    {
        file_put_contents($this->root . '/src/Example.php', '<?php try { operation(); } catch (Exception $e) { /* explanation */ }');
        $result = new EnginePhpSilentFailureAnalyzer()->inspect($this->root);
        self::assertCount(1, $result->findings);
        self::assertSame('high', $result->findings[0]->severity);
        file_put_contents($this->root . '/src/Example.php', '<?php $example = "catch (Exception e) {}";');
        self::assertSame([], new EnginePhpSilentFailureAnalyzer()->inspect($this->root)->findings);
    }

    public function testValidPropagationAndNoPlaceholder(): void
    {
        file_put_contents($this->root . '/src/Example.php', '<?php try { operation(); } catch (Exception $e) { throw $e; }');
        self::assertSame([], new EnginePhpSilentFailureAnalyzer()->inspect($this->root)->findings);
        self::assertSame([], new EnginePhpPlaceholderAnalyzer()->inspect($this->root)->findings);
    }

    public function testPhpDocExcludesTrivialMethods(): void
    {
        file_put_contents($this->root . '/src/Example.php', <<<'SOURCE'
<?php
/**
 * Represents one documented service contract used for calibration.
 */
final class ExampleDocumentedService
{
    public function __construct() {}
    public function getName(): string { return 'example'; }
    public function setName(string $name): void {}
    private function helper(): void {}
    /**
     * Executes the externally meaningful service behavior for callers.
     */
    public function run(): void {}
}
SOURCE);
        $result = new EnginePhpDocCoverageAnalyzer()->inspect($this->root);
        self::assertSame('meets-target', $result->metrics['assessment']);
        self::assertSame(4, $result->metrics['methodExcluded']);
        self::assertSame(1, $result->metrics['methodTotal']);
        self::assertSame([], $result->findings);
    }

    public function testWeakPhpDocIsReviewEvidence(): void
    {
        file_put_contents($this->root . '/src/Example.php', '<?php /** TODO */ class Example { public function run(): void {} }');
        $result = new EnginePhpDocCoverageAnalyzer()->inspect($this->root);
        self::assertSame('review', $result->metrics['assessment']);
        self::assertCount(1, $result->findings);
        self::assertSame(0, $result->metrics['classCovered']);
    }

    public function testPhpCoverageThresholdsDebtAndIncompleteEvidence(): void
    {
        file_put_contents($this->root . '/src/Example.php', '<?php class Example {}');
        file_put_contents($this->root . '/phpunit.xml.dist', '<phpunit><coverage><report><text outputFile="var/coverage/summary.txt"/></report></coverage></phpunit>');
        $path = $this->root . '/var/coverage/summary.txt';
        $analyzer = new EnginePhpTestCoverageAnalyzer();
        self::assertSame('incomplete', $analyzer->inspect($this->root)->metrics['assessment']);
        file_put_contents($path, "Methods: 80.00% (4/5)\nBranches: 70.00% (7/10)\nLines: 80.00% (8/10)\n");
        touch($path, time() + 5);
        $result = $analyzer->inspect($this->root);
        self::assertSame('meets-target', $result->metrics['assessment']);
        self::assertEquals(70, $result->metrics['branchPercent']);
        file_put_contents($path, "Methods: 40.00% (2/5)\nBranches: 30.00% (3/10)\nLines: 40.00% (4/10)\n");
        touch($path, time() + 5);
        $result = $analyzer->inspect($this->root);
        self::assertSame('review', $result->metrics['assessment']);
        self::assertTrue($result->metrics['highDebt']);
        file_put_contents($path, "Methods: 100.00% (5/5)\nLines: 100.00% (10/10)\n");
        touch($path, time() + 5);
        $result = $analyzer->inspect($this->root);
        self::assertSame('incomplete', $result->metrics['assessment']);
        self::assertStringContainsString('Missing Branches metric', json_encode($result->findings, JSON_THROW_ON_ERROR));
        touch($path, time() - 60);
        clearstatcache();
        self::assertSame('incomplete', $analyzer->inspect($this->root)->metrics['assessment']);
    }

    public function testBehavioralCoverageThresholdsDebtAndInvalidInventories(): void
    {
        file_put_contents($this->root . '/src/Kernel.php', '<?php class Kernel {}');
        file_put_contents($this->root . '/composer.json', '{"require":{"symfony/framework-bundle":"^8.1"},"scripts":{"test:behavioral-coverage":"php tool/coverage.php"}}');
        $path = $this->root . '/var/coverage/behavioral-ui.json';
        $analyzer = new EngineBehavioralUiCoverageAnalyzer();
        file_put_contents($path, '{"functional":{"covered":8,"total":10}}');
        self::assertSame('incomplete', $analyzer->inspect($this->root)->metrics['assessment']);
        $dimensions = [];
        foreach (['functional' => 8, 'behavioral' => 8, 'ui' => 7, 'critical' => 10] as $name => $covered) {
            $eligible = array_map(static fn(int $i): string => $name . ':' . $i, range(1, 10));
            $dimensions[$name] = ['eligible' => $eligible, 'covered' => array_slice($eligible, 0, $covered)];
        }
        $data = ['schema' => 'behavioral-ui-coverage-v2', 'generatedAt' => (new \DateTimeImmutable('+5 seconds'))->format(DATE_ATOM), 'producer' => ['kind' => 'repository_script', 'script' => 'test:behavioral-coverage'], 'dimensions' => $dimensions];
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
        $result = $analyzer->inspect($this->root);
        self::assertSame('meets-target', $result->metrics['assessment']);
        self::assertEquals(100, $result->metrics['criticalPercent']);
        $data['dimensions']['critical']['covered'] = [];
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
        $result = $analyzer->inspect($this->root);
        self::assertSame('review', $result->metrics['assessment']);
        self::assertTrue($result->metrics['highDebt']);
        $data['dimensions']['critical']['covered'] = ['foreign'];
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
        self::assertSame('incomplete', $analyzer->inspect($this->root)->metrics['assessment']);
    }

    public function testEnvelopingCoverageIsNotApplicable(): void
    {
        file_put_contents($this->root . '/composer.json', '{"name":"enveloping/envelope","require":{"symfony/framework-bundle":"^8.1"}}');
        $result = new EngineBehavioralUiCoverageAnalyzer()->inspect($this->root);
        self::assertSame('not-applicable', $result->metrics['assessment']);
        self::assertSame([], $result->findings);
    }
}
