<?php

namespace think\tests;

use InvalidArgumentException;
use Mockery as m;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use think\App;
use think\Config;
use think\Lang;

class LangTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $files = [];
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        foreach ($this->directories as $directory) {
            $this->removeDirectory($directory);
        }

        m::close();
    }

    public function testPluralTranslationAndInterpolation()
    {
        $lang = $this->createLang();

        $this->assertSame('1 item', $lang->get('items', ['count' => 1]));
        $this->assertSame('0 items', $lang->get('items', ['count' => 0]));
        $this->assertSame('-1 item', $lang->get('items', ['count' => -1]));
        $this->assertSame('Hello Tom', $lang->get('plain', ['name' => 'Tom', 'count' => 2]));
        $this->assertTrue($lang->has('items'));
    }

    public function testRussianPluralForms()
    {
        $lang = $this->createLang();
        $lang->load($this->files[0], 'ru');
        $lang->setLangSet('ru');

        $this->assertSame('1 товар', $lang->get('russian', ['count' => 1]));
        $this->assertSame('2 товара', $lang->get('russian', ['count' => 2]));
        $this->assertSame('5 товаров', $lang->get('russian', ['count' => 5]));
        $this->assertSame('21 товар', $lang->get('russian', ['count' => 21]));
    }

    public function testPluralMessageRequiresIntegerCount()
    {
        $lang = $this->createLang();

        $this->expectException(InvalidArgumentException::class);
        $lang->get('items');
    }

    public function testPluralMessageRejectsNonIntegerCount()
    {
        $lang = $this->createLang();

        $this->expectException(InvalidArgumentException::class);
        $lang->get('items', ['count' => '2']);
    }

    public function testMissingCategoryFallsBackToOther()
    {
        $lang = $this->createLang();
        $lang->load($this->files[0], 'ru');

        $this->assertSame('fallback', $lang->get('fallback', ['count' => 2], 'ru'));
    }

    public function testMissingOtherCategoryFails()
    {
        $lang = $this->createLang();
        $lang->load($this->files[0], 'ru');

        $this->expectException(RuntimeException::class);
        $lang->get('broken', ['count' => 2], 'ru');
    }

    public function testGroupedPluralMessage()
    {
        $lang = $this->createLang(['allow_group' => true]);

        $this->assertSame('2 group items', $lang->get('group.items', ['count' => 2]));
    }

    public function testLanguageDirectoryLoadsAllFilesWithExpectedPrecedence()
    {
        $root = $this->createDirectory();
        $app = $root . '/app/';
        $langDirectory = $app . 'lang/ru';
        mkdir($langDirectory, 0755, true);

        $this->writeLanguageFile($app . 'lang/ru.php', [
            'legacy' => 'legacy',
            'shared' => 'legacy',
        ]);
        $this->writeLanguageFile($langDirectory . '/app.php', [
            'app'    => 'app',
            'shared' => 'directory',
        ]);
        $this->writeLanguageFile($langDirectory . '/think.php', [
            'think' => 'think',
        ]);
        file_put_contents($langDirectory . '/extra.json', '{"extra":"json"}');
        $this->writeLanguageFile($root . '/extension.php', [
            'extended' => 'extension',
            'shared'   => 'extension',
        ]);

        $config = m::mock(Config::class);
        $config->shouldReceive('get')
            ->with('lang.extend_list', [])
            ->andReturn(['ru' => [$root . '/extension.php']]);

        $application = m::mock(App::class);
        $application->shouldReceive('getAppPath')->andReturn($app);
        $application->shouldReceive('getThinkPath')->andReturn($root . '/think/');
        $application->shouldReceive('get')->with('config')->andReturn($config);

        $lang = new Lang($application, ['default_lang' => 'en']);
        $lang->switchLangSet('ru');

        $this->assertSame('legacy', $lang->get('legacy'));
        $this->assertSame('app', $lang->get('app'));
        $this->assertSame('think', $lang->get('think'));
        $this->assertSame('json', $lang->get('extra'));
        $this->assertSame('extension', $lang->get('extended'));
        $this->assertSame('extension', $lang->get('shared'));
    }

    private function createLang(array $config = []): Lang
    {
        $file = sys_get_temp_dir() . '/think-lang-' . uniqid('', true) . '.php';
        file_put_contents($file, '<?php return ' . var_export([
            'plain' => 'Hello {:name}',
            'items' => [
                'one'   => '{:count} item',
                'other' => '{:count} items',
            ],
            'russian' => [
                'one'   => '{:count} товар',
                'few'   => '{:count} товара',
                'many'  => '{:count} товаров',
                'other' => '{:count} товара',
            ],
            'fallback' => [
                'one'   => 'single',
                'other' => 'fallback',
            ],
            'broken' => [
                'one' => 'broken',
            ],
            'group' => [
                'items' => [
                    'one'   => '{:count} group item',
                    'other' => '{:count} group items',
                ],
            ],
        ], true) . ';');
        $this->files[] = $file;

        $lang = new Lang($this->createMock(App::class), array_merge([
            'default_lang' => 'en',
        ], $config));
        $lang->load($file);

        return $lang;
    }

    private function createDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/think-lang-app-' . uniqid('', true);
        mkdir($directory);
        $this->directories[] = $directory;

        return $directory;
    }

    private function writeLanguageFile(string $path, array $messages): void
    {
        file_put_contents($path, '<?php return ' . var_export($messages, true) . ';');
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
