<?php

namespace think\tests;

use PHPUnit\Framework\TestCase;
use think\lang\PluralRules;

class PluralRulesTest extends TestCase
{
    public function testCardinalCategories()
    {
        $cases = [
            'en'     => [0 => 'other', 1 => 'one', 2 => 'other', -1 => 'one'],
            'zh-cn'  => [0 => 'other', 1 => 'other', 2 => 'other'],
            'fr'     => [0 => 'one', 1 => 'one', 2 => 'other', 1000000 => 'many'],
            'ru'     => [1 => 'one', 2 => 'few', 5 => 'many', 11 => 'many', 21 => 'one', 22 => 'few'],
            'ar'     => [0 => 'zero', 1 => 'one', 2 => 'two', 3 => 'few', 11 => 'many', 100 => 'other'],
            'pl'     => [1 => 'one', 2 => 'few', 5 => 'many', 12 => 'many', 22 => 'few'],
            'cy'     => [0 => 'zero', 1 => 'one', 2 => 'two', 3 => 'few', 6 => 'many', 10 => 'other'],
            'pt'     => [0 => 'one', 1 => 'one', 2 => 'other'],
            'pt-pt'  => [0 => 'other', 1 => 'one', 2 => 'other'],
            'unknown-locale' => [0 => 'other', 1 => 'other', 2 => 'other'],
        ];

        foreach ($cases as $locale => $expectations) {
            foreach ($expectations as $count => $category) {
                $this->assertSame($category, PluralRules::select($locale, $count), $locale . ':' . $count);
            }
        }
    }

    public function testLocaleFallbackAndCategories()
    {
        $this->assertSame('one', PluralRules::select('ru-RU', 21));
        $this->assertSame('other', PluralRules::select('zh_Hans_CN', 1));
        $this->assertSame('one', PluralRules::select('pt_BR', 1));
        $this->assertSame('other', PluralRules::select('pt_PT', 0));
        $this->assertSame(['zero', 'one', 'two', 'few', 'many', 'other'], PluralRules::categories('ar'));
        $this->assertSame(['other'], PluralRules::categories('unknown'));
    }
}
