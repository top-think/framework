<?php

namespace think\tests;

use InvalidArgumentException;
use Mockery as m;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use think\App;
use think\Config;
use think\console\command\LangExtract;
use think\Container;
use think\lang\ExtractorManager;
use think\lang\extractor\PhpExtractor;

class LangExtractTest extends TestCase
{
    private string $directory;
    private ?Container $container = null;

    protected function setUp(): void
    {
        $this->container = Container::getInstance();
        $this->directory = sys_get_temp_dir() . '/think-lang-extract-' . uniqid('', true);
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->directory);
        Container::setInstance($this->container);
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
        $method  = $this->reflectionMethod($command, 'extractKeys');

        try {
            $method->invoke($command, [$plain, $plural], $manager);
            $this->fail('Conflicting normal and plural calls should throw an exception');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('items', $exception->getMessage());
            $this->assertStringContainsString('plain.php', $exception->getMessage());
            $this->assertStringContainsString('plural.php', $exception->getMessage());
        }
    }

    public function testSingleCategoryPluralMessageUsesPlainString()
    {
        $command = $this->createCommand('zh-cn');
        $method  = $this->reflectionMethod($command, 'prepareLanguageFile');

        $result = $method->invoke(
            $command,
            $this->directory . '/zh-cn.php',
            [['key' => 'items', 'plural' => true, 'files' => []]],
            'php',
            'zh-cn'
        );

        $this->assertSame(
            "<?php\n\nreturn [\n    'items' => 'items',\n];\n",
            $result['content']
        );
    }

    public function testPhpArrayUsesAlignedShortArraySyntax()
    {
        $command = new LangExtract();
        $method  = $this->reflectionMethod($command, 'phpArray');

        $this->assertSame(
            "<?php\n\nreturn [\n"
            . "    'short' => 1,\n"
            . "    'long'  => [\n"
            . "        'one'   => 2,\n"
            . "        'other' => 3,\n"
            . "    ],\n"
            . "    'list'  => [\n"
            . "        'a',\n"
            . "        'b',\n"
            . "    ],\n"
            . "];\n",
            $method->invoke($command, [
                'short' => 1,
                'long'  => ['one' => 2, 'other' => 3],
                'list'  => ['a', 'b'],
            ])
        );
    }

    private function createCommand(string $defaultLanguage): LangExtract
    {
        $config = new Config();
        $config->set(['default_lang' => $defaultLanguage], 'lang');

        $app = m::mock(App::class)->makePartial();
        $app->shouldReceive('get')->with('config')->andReturn($config);
        Container::setInstance($app);

        $command = new LangExtract();
        $command->setApp($app);

        return $command;
    }

    private function reflectionMethod(object $object, string $name): ReflectionMethod
    {
        $method = new ReflectionMethod($object, $name);
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        return $method;
    }
}
