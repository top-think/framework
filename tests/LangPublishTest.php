<?php

namespace think\tests;

use Mockery as m;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;
use think\App;
use think\console\command\LangPublish;
use think\console\Input;
use think\console\Output;

class LangPublishTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/think-lang-publish-' . uniqid('', true);
        mkdir($this->directory . '/think/lang', 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);
        m::close();
    }

    public function testPublishesFrameworkMessagesWithKeysAsPlaceholders()
    {
        $this->writeSource([
            'Plain message'      => '普通消息',
            'Undefined variable' => '未定义变量',
        ]);

        $this->executeCommand('ru');

        $this->assertSame([
            'Plain message'      => 'Plain message',
            'Undefined variable' => 'Undefined variable',
        ], $this->readFile($this->directory . '/app/lang/ru/think.php'));
    }

    public function testIncrementalPublishPreservesTranslationsAndInheritsLegacyValues()
    {
        $this->writeSource([
            'Existing message' => '已有消息',
            'New message'      => '新消息',
        ]);
        mkdir($this->directory . '/app/lang/ru', 0755, true);
        $this->writeMessages($this->directory . '/app/lang/ru/think.php', [
            'Existing message' => 'Существующее сообщение',
            'Removed message'  => 'Удалённое сообщение',
        ]);
        $this->writeMessages($this->directory . '/app/lang/ru.php', [
            'New message' => 'Новое сообщение',
        ]);

        $this->executeCommand('ru');

        $this->assertSame([
            'Existing message' => 'Существующее сообщение',
            'New message'      => 'Новое сообщение',
            'Removed message'  => 'Удалённое сообщение',
        ], $this->readFile($this->directory . '/app/lang/ru/think.php'));
    }

    public function testPublishesChineseMessagesForApplicationOverrides()
    {
        $this->writeSource([
            'Plain message'      => '普通消息',
            'Undefined variable' => '未定义变量',
        ]);

        $this->executeCommand('zh-cn');

        $this->assertSame([
            'Plain message'      => '普通消息',
            'Undefined variable' => '未定义变量',
        ], $this->readFile($this->directory . '/app/lang/zh-cn/think.php'));
    }

    public function testPruneRemovesMessagesMissingFromFrameworkSource()
    {
        $this->writeSource([
            'Existing message' => '已有消息',
        ]);
        mkdir($this->directory . '/app/lang/ru', 0755, true);
        $this->writeMessages($this->directory . '/app/lang/ru/think.php', [
            'Existing message' => 'Существующее сообщение',
            'Removed message'  => 'Удалённое сообщение',
        ]);

        $this->executeCommand('ru', true);

        $this->assertSame([
            'Existing message' => 'Существующее сообщение',
        ], $this->readFile($this->directory . '/app/lang/ru/think.php'));
    }

    public function testInvalidExistingFileIsNotOverwritten()
    {
        $this->writeSource(['Message' => '消息']);
        mkdir($this->directory . '/app/lang/ru', 0755, true);
        $path    = $this->directory . '/app/lang/ru/think.php';
        $content = '<?php return "invalid";';
        file_put_contents($path, $content);

        try {
            $this->executeCommand('ru');
            $this->fail('Publishing should fail when the existing file is invalid');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('must return an array', $exception->getMessage());
            $this->assertSame($content, file_get_contents($path));
        }
    }

    private function executeCommand(string $language, bool $prune = false): void
    {
        $app = m::mock(App::class);
        $app->shouldReceive('getThinkPath')->andReturn($this->directory . '/think/');
        $app->shouldReceive('getAppPath')->andReturn($this->directory . '/app/');

        $input = m::mock(Input::class);
        $input->shouldReceive('getArgument')->with('lang')->andReturn($language);
        $input->shouldReceive('hasOption')->with('prune')->andReturn($prune);

        $output = m::mock(Output::class);
        $output->shouldReceive('writeln');

        $command = new LangPublish();
        $command->setApp($app);

        $method = new ReflectionMethod($command, 'execute');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        $method->invoke($command, $input, $output);
    }

    private function writeSource(array $messages): void
    {
        $this->writeMessages($this->directory . '/think/lang/zh-cn.php', $messages);
    }

    private function writeMessages(string $path, array $messages): void
    {
        file_put_contents($path, '<?php return ' . var_export($messages, true) . ';');
    }

    private function readFile(string $path): array
    {
        return include $path;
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
