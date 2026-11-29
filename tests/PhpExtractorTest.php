<?php

namespace think\tests;

use PHPUnit\Framework\TestCase;
use think\lang\extractor\PhpExtractor;

class PhpExtractorTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $source = <<<'PHP'
<?php
lang('plain');
lang('items', ['count' => $total]);
lang(name: 'named', vars: ['count' => $total]);
\think\facade\Lang::get('static', ['count' => $total]);
\think\facade\Lang::get(name: 'static_named', vars: array('count' => $total));
lang('nested', ['meta' => ['count' => 1]]);
lang('not_key', ['meta' => 'count']);
lang('dynamic_count', $vars);
Lang::has('has_only');
PHP;

        $this->file = sys_get_temp_dir() . '/think-extractor-' . uniqid('', true) . '.php';
        file_put_contents($this->file, $source);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testExtractPluralMetadata()
    {
        $entries = [];
        foreach ((new PhpExtractor())->extract($this->file) as $entry) {
            $entries[$entry->getName()] = $entry->isPlural();
        }

        $this->assertFalse($entries['plain']);
        $this->assertTrue($entries['items']);
        $this->assertTrue($entries['named']);
        $this->assertTrue($entries['static']);
        $this->assertTrue($entries['static_named']);
        $this->assertFalse($entries['nested']);
        $this->assertFalse($entries['not_key']);
        $this->assertFalse($entries['dynamic_count']);
        $this->assertFalse($entries['has_only']);
    }
}
