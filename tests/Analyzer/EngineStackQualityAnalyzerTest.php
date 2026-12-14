<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\Analyzer\EngineBehavioralUiTestToolingAnalyzer;
use App\Inspecting\Analyzer\EngineGitignoreBaselineAnalyzer;
use App\Inspecting\Analyzer\EnginePhpQualityToolingAnalyzer;
use App\Inspecting\Analyzer\EnginePhpTestToolingAnalyzer;
use App\Inspecting\Analyzer\EngineSymfonyContainerReuseAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EngineStackQualityAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/inspecting-stack-quality-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/src', 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testPhpQualityToolingDeclarationAndMissingConfig(): void
    {
        $analyzer = new EnginePhpQualityToolingAnalyzer();
        self::assertSame('not-applicable', $analyzer->inspect($this->root)->metrics['assessment']);
        $this->file('composer.json', '{"require":{"php":"^8.4"},"require-dev":{"friendsofphp/php-cs-fixer":"^3","phpstan/phpstan":"^2"},"scripts":{"cs":"php-cs-fixer fix","analyse":"phpstan analyse"}}');
        $result = $analyzer->inspect($this->root);
        self::assertSame('review', $result->metrics['assessment']);
        self::assertSame('high', $result->findings[0]->severity);
        self::assertIsArray($result->findings[0]->evidence['details']);
        self::assertCount(2, $result->findings[0]->evidence['details']);
        $this->file('.php-cs-fixer.dist.php', '<?php throw new RuntimeException("never execute");');
        $this->file('phpstan.neon', 'parameters: {}');
        self::assertSame('meets-target', $analyzer->inspect($this->root)->metrics['assessment']);
    }

    public function testInvalidComposerIsIncomplete(): void
    {
        $this->file('composer.json', '{');
        $result = new EnginePhpQualityToolingAnalyzer()->inspect($this->root);
        self::assertSame('incomplete', $result->metrics['assessment']);
        self::assertCount(1, $result->findings);
    }

    public function testIgnoreBaselineMissingAndComments(): void
    {
        $analyzer = new EngineGitignoreBaselineAnalyzer();
        self::assertSame('high', $analyzer->inspect($this->root)->findings[0]->severity);
        $this->file('package.json', '{}');
        $this->file('.gitignore', "# /vendor/\n!/vendor/\n/var/\n.env.local\n.phpunit\n.idea/\n.DS_Store\nnode_modules/\n");
        $result = $analyzer->inspect($this->root);
        self::assertSame('medium', $result->findings[0]->severity);
        self::assertSame(['Missing ignore coverage for dependency tree.'], $result->findings[0]->evidence['details']);
        $this->file('.gitignore', "/vendor/\n/var/\n.env.local\n.phpunit\n.idea/\n.DS_Store\nnode_modules/\n");
        self::assertSame('meets-target', $analyzer->inspect($this->root)->metrics['assessment']);
    }

    public function testContainerReuseAppKernelAndRuntimeCandidates(): void
    {
        $analyzer = new EngineSymfonyContainerReuseAnalyzer();
        self::assertSame('not-applicable', $analyzer->inspect($this->root)->metrics['assessment']);
        $this->file('composer.json', '{"require":{"symfony/framework-bundle":"^8.1"}}');
        $this->file('app/Kernel.php', '<?php final class Kernel {}');
        self::assertSame('meets-target', $analyzer->inspect($this->root)->metrics['assessment']);
        $this->file('app/Kernel.php', '<?php class Kernel { function getContainerClass() {} function getCacheDir() { return time(); } }');
        $this->file('public/index.php', '<?php $command = "cache:clear";');
        $this->file('tool/deploy.php', '<?php $command = "cache:warmup";');
        $result = $analyzer->inspect($this->root);
        self::assertSame('review', $result->metrics['assessment']);
        self::assertSame(2, $result->metrics['invalidationCandidates']);
        self::assertSame(1, $result->metrics['customIdentityCandidates']);
        self::assertSame('high', $result->findings[0]->severity);
        self::assertSame('medium', $result->findings[1]->severity);
    }

    public function testPhpUnitToolingSourceAndBranchContracts(): void
    {
        $analyzer = new EnginePhpTestToolingAnalyzer();
        self::assertSame('not-applicable', $analyzer->inspect($this->root)->metrics['assessment']);
        $this->file('src/Example.php', '<?php class Example {}');
        $this->file('composer.json', '{"require-dev":{"phpunit/phpunit":"^13"},"scripts":{"test":"phpunit","test:coverage":"phpunit --branch-coverage --coverage-text=var/coverage/summary.txt"}}');
        $this->file('phpunit.xml.dist', '<phpunit><source><include><directory>src</directory></include></source><coverage includeUncoveredFiles="true"/></phpunit>');
        self::assertSame('meets-target', $analyzer->inspect($this->root)->metrics['assessment']);
        $this->file('phpunit.xml.dist', '<phpunit><coverage includeUncoveredFiles="false"/></phpunit>');
        $result = $analyzer->inspect($this->root);
        self::assertSame('review', $result->metrics['assessment']);
        self::assertIsArray($result->findings[0]->evidence['details']);
        self::assertCount(2, $result->findings[0]->evidence['details']);
    }

    public function testBehavioralToolingPackedAndUnpacked(): void
    {
        $analyzer = new EngineBehavioralUiTestToolingAnalyzer();
        self::assertSame('not-applicable', $analyzer->inspect($this->root)->metrics['assessment']);
        $composer = ['require' => ['symfony/framework-bundle' => '^8.1'], 'require-dev' => ['symfony/test-pack' => '^2', 'symfony/panther' => '^2'], 'scripts' => ['test' => 'phpunit']];
        $this->file('composer.json', json_encode($composer, JSON_THROW_ON_ERROR));
        self::assertSame('review', $analyzer->inspect($this->root)->metrics['assessment']);
        $this->file('package.json', '{"devDependencies":{"@playwright/test":"^1"},"scripts":{"test:ui":"playwright test"}}');
        $this->file('playwright.config.ts', 'throw new Error("never execute");');
        self::assertSame('meets-target', $analyzer->inspect($this->root)->metrics['assessment']);
        unset($composer['require-dev']['symfony/test-pack']);
        $composer['require-dev']['symfony/browser-kit'] = '^8.1';
        $composer['require-dev']['symfony/css-selector'] = '^8.1';
        $this->file('composer.json', json_encode($composer, JSON_THROW_ON_ERROR));
        self::assertSame('meets-target', $analyzer->inspect($this->root)->metrics['assessment']);
    }

    public function testEnvelopingRemainsExempt(): void
    {
        $this->file('composer.json', '{"name":"enveloping/envelope","require":{"symfony/framework-bundle":"^8.1"}}');
        $result = new EngineBehavioralUiTestToolingAnalyzer()->inspect($this->root);
        self::assertSame('not-applicable', $result->metrics['assessment']);
        self::assertStringContainsString('Enveloping', (string) $result->metrics['summary']);
    }

    private function file(string $path, string $content): void
    {
        $path = $this->root . '/' . $path;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $content);
    }
}
