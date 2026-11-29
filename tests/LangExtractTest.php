<?php

namespace think\tests;

use InvalidArgumentException;
use Mockery as m;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use think\App;
use think\console\command\LangExtract;
use think\lang\ExtractorManager;
use think\lang\extractor\PhpExtractor;

class LangExtractTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/think-lang-extract-' . uniqid('', true);
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->directory);
        m::close();
    }

    public function testConflictingCallsPreventExtraction()
    {
        $plain = $this->directory . '/plain.php';
        $plural = $this->directory . '/plural.php';
        file_put_contents($plain, '<?php lang("items");');
        file_put_contents($plural, '<?php lang("items", ["count" => $total]);');

        $app = m::mock(App::class);
        $app->shouldReceive('getRootPath')->andReturn($this->directory . '/');

        $command = new LangExtract();
        $command->setApp($app);
        $manager = (new ExtractorManager())->add(new PhpExtractor());
        $method  = new ReflectionMethod($command, 'extractKeys');
        $method->setAccessible(true);

        try {
            $method->invoke($command, [$plain, $plural], $manager);
            $this->fail('普通调用和复数调用冲突时应抛出异常');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('items', $exception->getMessage());
            $this->assertStringContainsString('plain.php', $exception->getMessage());
            $this->assertStringContainsString('plural.php', $exception->getMessage());
        }
    }
}
