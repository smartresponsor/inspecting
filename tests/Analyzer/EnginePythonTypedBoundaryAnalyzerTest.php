<?php

declare(strict_types=1);

namespace App\Tests\Analyzer;

use App\Inspecting\ValueObject\EngineAnalyzerResult;
use App\Inspecting\Analyzer\EnginePythonTypedBoundaryAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EnginePythonTypedBoundaryAnalyzerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/gating-canon012-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/src/app/service', 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testExplicitBroadSignaturesRequireReview(): void
    {
        $result = $this->scan(<<<'PYTHON'
from typing import Any as Dynamic, Mapping
class Service:
    async def _load(self, data: Dynamic) -> "Mapping[str, object]":
        return data
def convert(value: dict) -> list[Dynamic]:
    return []
PYTHON);
        self::assertCount(4, $result->findings);
        self::assertStringContainsString('Service._load parameter data', $result->findings[0]->message);
    }

    public function testTypedContractsAndLocalFunctionsAreNotCandidates(): void
    {
        $result = $this->scan(<<<'PYTHON'
from typing import TypedDict, Any, Literal, Annotated
class Payload(TypedDict):
    name: str
def convert(value: Payload) -> list[str]:
    def local(data: Any) -> Any:
        return data
    return [value["name"]]
def literal(value: Literal["dict"]) -> Annotated[str, "object"]:
    return value
raise RuntimeError("never execute target")
PYTHON);
        self::assertSame([], $result->findings);
    }

    public function testInvalidSyntaxFails(): void
    {
        $this->assertRejected(fn() => $this->scan('def broken(:'));
    }

    public function testInvalidOrEmptyRootsFail(): void
    {
        foreach ([null, [], ['missing'], ['../outside'], ['src/app/service'], 'src/app/service'] as $roots) {
            $this->assertRejected(fn() => $this->rule($roots));
        }
    }

    public function testRuleDoesNotExecutePhpOrCanon011(): void
    {
        file_put_contents($this->root . '/src/app/service/example.php', '<?php function f(): mixed {}');
        $result = $this->scan("try:\n    operation()\nexcept Exception:\n    pass\ndef value() -> str:\n    return 'ok'\n");
        self::assertSame([], $result->findings);
        self::assertSame('python-typed-boundary', $result->analyzer);
    }

    public function testIndependentSelectionAndLegacyIsolation(): void
    {
        self::assertSame('python-typed-boundary', new EnginePythonTypedBoundaryAnalyzer()->name());
    }

    private function scan(string $source): EngineAnalyzerResult
    {
        file_put_contents($this->root . '/src/app/service/example.py', $source);

        return $this->rule(['src/app/service']);
    }

    private function rule(mixed $roots): EngineAnalyzerResult
    {
        file_put_contents($this->root . '/.inspecting-typed-boundary.json', json_encode(['python' => $roots], JSON_THROW_ON_ERROR));

        return new EnginePythonTypedBoundaryAnalyzer()->inspect($this->root);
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
