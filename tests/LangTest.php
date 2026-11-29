<?php

namespace think\tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use think\App;
use think\Lang;

class LangTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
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
}
