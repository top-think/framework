<?php

namespace think\tests;

use InvalidArgumentException;
use Mockery as m;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use think\App;
use think\Config;
use think\console\command\LangExtract;
use think\console\Input;
use think\Container;
use think\lang\ExtractorManager;
use think\lang\extractor\PhpExtractor;
use think\lang\LanguageFile;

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
        $this->removeDirectory($this->directory);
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

    public function testLanguageAndAllAreOptions()
    {
        $definition = (new LangExtract())->getDefinition();

        $this->assertTrue($definition->hasOption('lang'));
        $this->assertTrue($definition->hasOption('all'));
        $this->assertFalse($definition->hasArgument('lang'));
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

    public function testPhpArrayUsesShortArraySyntaxWithoutKeyAlignment()
    {
        $this->assertSame(
            "<?php\n\nreturn [\n"
            . "    'short' => 1,\n"
            . "    'long' => [\n"
            . "        'one' => 2,\n"
            . "        'other' => 3,\n"
            . "    ],\n"
            . "    'list' => [\n"
            . "        'a',\n"
            . "        'b',\n"
            . "    ],\n"
            . "];\n",
            LanguageFile::encode([
                'short' => 1,
                'long'  => ['one' => 2, 'other' => 3],
                'list'  => ['a', 'b'],
            ], 'php')
        );
    }

    public function testPruneRemovesMessagesThatAreNoLongerExtracted()
    {
        mkdir($this->directory . '/app/lang/ru', 0755, true);
        $path = $this->directory . '/app/lang/ru/app.php';
        file_put_contents($path, '<?php return ' . var_export([
            'Keep message'  => 'translated',
            'Stale message' => 'stale',
        ], true) . ';');

        $command = $this->createCommand('zh-cn');
        $method  = $this->reflectionMethod($command, 'prepareLanguageFile');
        $keys    = [['key' => 'keep message', 'plural' => false, 'files' => []]];

        $withoutPrune = $method->invoke($command, $path, $keys, 'php', 'ru');
        $withPrune    = $method->invoke($command, $path, $keys, 'php', 'ru', true);

        $this->assertStringContainsString("'Stale message'", $withoutPrune['content']);
        $this->assertStringContainsString("'Keep message' => 'translated'", $withPrune['content']);
        $this->assertStringNotContainsString("'Stale message'", $withPrune['content']);
        $this->assertStringNotContainsString("'keep message'", $withPrune['content']);
    }

    public function testDefaultOutputUsesLanguageDirectory()
    {
        $command = $this->createCommand('zh-cn');
        $input   = m::mock(Input::class);
        $input->shouldReceive('getOption')->with('output')->andReturn(null);

        $result = $this->reflectionMethod($command, 'resolveOutputPath')->invoke(
            $command,
            $input,
            'php',
            'ru'
        );

        $this->assertSame($this->directory . '/app/lang/ru/app.php', $result);
    }

    public function testDiscoveryFindsLegacyAndNestedBusinessFilesButSkipsThink()
    {
        mkdir($this->directory . '/app/lang/ru', 0755, true);
        file_put_contents($this->directory . '/app/lang/en.php', '<?php return [];');
        file_put_contents($this->directory . '/app/lang/ru/app.php', '<?php return [];');
        file_put_contents($this->directory . '/app/lang/ru/think.php', '<?php return [];');

        $command = $this->createCommand('zh-cn');
        $files   = $this->reflectionMethod($command, 'discoverLanguageFiles')->invoke($command);
        $paths   = array_column($files, 'path');

        $this->assertContains($this->directory . '/app/lang/en.php', $paths);
        $this->assertContains($this->directory . '/app/lang/ru/app.php', $paths);
        $this->assertNotContains($this->directory . '/app/lang/ru/think.php', $paths);
    }

    public function testAllTargetsUseNestedAppFiles()
    {
        $command = $this->createCommand('zh-cn');
        $files   = [
            [
                'language' => 'ru',
                'path'     => $this->directory . '/app/lang/ru.php',
                'format'   => 'php',
                'legacy'   => true,
            ],
            [
                'language' => 'ru',
                'path'     => $this->directory . '/app/lang/ru/app.php',
                'format'   => 'php',
                'legacy'   => false,
            ],
        ];
        $targets = $this->reflectionMethod($command, 'languageTargets')->invoke(
            $command,
            ['ru'],
            'php',
            $files
        );

        $this->assertSame([
            [
                'language' => 'ru',
                'path'     => $this->directory . '/app/lang/ru/app.php',
                'format'   => 'php',
            ],
        ], $targets);
    }

    public function testDiscoversLanguagesFromAnySupportedLanguageFile()
    {
        mkdir($this->directory . '/app/lang/ru', 0755, true);
        mkdir($this->directory . '/app/lang/en', 0755, true);
        mkdir($this->directory . '/app/lang/empty', 0755, true);
        file_put_contents($this->directory . '/app/lang/ru/think.php', '<?php return [];');
        file_put_contents($this->directory . '/app/lang/en/custom.json', '{}');
        file_put_contents($this->directory . '/app/lang/de.php', '<?php return [];');
        file_put_contents($this->directory . '/app/lang/ignored.txt', 'not a language file');

        $languages = LanguageFile::discoverLanguages($this->directory . '/app/lang');

        $this->assertSame(['de', 'en', 'ru'], $languages);
    }

    private function createCommand(string $defaultLanguage): LangExtract
    {
        $config = new Config();
        $config->set(['default_lang' => $defaultLanguage], 'lang');

        $app = m::mock(App::class)->makePartial();
        $app->shouldReceive('get')->with('config')->andReturn($config);
        $app->shouldReceive('getAppPath')->andReturn($this->directory . '/app/');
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

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }

        @rmdir($directory);
    }
}
