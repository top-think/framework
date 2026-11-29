<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006~2025 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace think\lang;

/**
 * CLDR 49 基数复数规则（整数）。
 */
final class PluralRules
{
    /**
     * CLDR cardinal 规则快照。
     *
     * @var array<string, string[]>
     */
    private const RULE_GROUPS = [
        'set0'  => ['bm', 'bo', 'dz', 'hnj', 'id', 'ig', 'ii', 'in', 'ja', 'jbo', 'jv', 'jw', 'kde', 'kea', 'km', 'ko', 'lkt', 'lo', 'ms', 'my', 'nqo', 'osa', 'root', 'sah', 'ses', 'sg', 'su', 'th', 'to', 'tpi', 'wo', 'yo', 'yue', 'zh'],
        'set1'  => ['am', 'as', 'bn', 'doi', 'fa', 'gu', 'hi', 'kn', 'kok', 'kok-latn', 'pcm', 'tg', 'vi', 'zu'],
        'set2'  => ['ff', 'hy', 'kab'],
        'set3'  => ['ast', 'de', 'en', 'et', 'fi', 'fy', 'ia', 'ie', 'io', 'ji', 'lij', 'nl', 'sc', 'sv', 'sw', 'ur', 'yi'],
        'set4'  => ['si'],
        'set5'  => ['ak', 'bho', 'csw', 'guw', 'ln', 'mg', 'nso', 'pa', 'ti', 'wa'],
        'set6'  => ['tzm'],
        'set7'  => ['af', 'an', 'asa', 'az', 'bal', 'bem', 'bez', 'bg', 'brx', 'ce', 'cgg', 'chr', 'ckb', 'dv', 'ee', 'el', 'eo', 'eu', 'fo', 'fur', 'gsw', 'ha', 'haw', 'hu', 'jgo', 'jmc', 'ka', 'kaj', 'kcg', 'kk', 'kkj', 'kl', 'ks', 'ksb', 'ku', 'ky', 'lb', 'lg', 'mas', 'mgo', 'ml', 'mn', 'mr', 'nah', 'nb', 'nd', 'ne', 'nn', 'nnh', 'no', 'nr', 'ny', 'nyn', 'om', 'or', 'os', 'pap', 'ps', 'rm', 'rof', 'rwk', 'saq', 'sd', 'sdh', 'seh', 'sn', 'so', 'sq', 'ss', 'ssy', 'st', 'syr', 'ta', 'te', 'teo', 'tig', 'tk', 'tn', 'tr', 'ts', 'ug', 'uz', 've', 'vo', 'vun', 'wae', 'xh', 'xog'],
        'set8'  => ['da'],
        'set9'  => ['is'],
        'set10' => ['mk'],
        'set11' => ['ceb', 'fil', 'tl'],
        'set12' => ['lv', 'prg'],
        'set13' => ['lag'],
        'set14' => ['blo', 'cv', 'ksh'],
        'set15' => ['he', 'iw'],
        'set16' => ['iu', 'naq', 'sat', 'se', 'sma', 'smi', 'smj', 'smn', 'sms'],
        'set17' => ['shi'],
        'set18' => ['mo', 'ro'],
        'set19' => ['bs', 'hr', 'sh', 'sr'],
        'set20' => ['fr', 'pt'],
        'set21' => ['ca', 'gl', 'it', 'lld', 'pt-pt', 'scn', 'vec'],
        'set22' => ['es'],
        'set23' => ['gd'],
        'set24' => ['sl'],
        'set25' => ['dsb', 'hsb'],
        'set26' => ['cs', 'sk'],
        'set27' => ['pl'],
        'set28' => ['be'],
        'set29' => ['lt'],
        'set30' => ['ru', 'uk'],
        'set31' => ['sgs'],
        'set32' => ['br'],
        'set33' => ['mt'],
        'set34' => ['ga'],
        'set35' => ['gv'],
        'set36' => ['kw'],
        'set37' => ['ar', 'ars'],
        'set38' => ['cy'],
    ];

    /**
     * @var array<string, string[]>
     */
    private const SET_CATEGORIES = [
        'set0'  => ['other'],
        'set1'  => ['one', 'other'],
        'set2'  => ['one', 'other'],
        'set3'  => ['one', 'other'],
        'set4'  => ['one', 'other'],
        'set5'  => ['one', 'other'],
        'set6'  => ['one', 'other'],
        'set7'  => ['one', 'other'],
        'set8'  => ['one', 'other'],
        'set9'  => ['one', 'other'],
        'set10' => ['one', 'other'],
        'set11' => ['one', 'other'],
        'set12' => ['zero', 'one', 'other'],
        'set13' => ['zero', 'one', 'other'],
        'set14' => ['zero', 'one', 'other'],
        'set15' => ['one', 'two', 'other'],
        'set16' => ['one', 'two', 'other'],
        'set17' => ['one', 'few', 'other'],
        'set18' => ['one', 'few', 'other'],
        'set19' => ['one', 'few', 'other'],
        'set20' => ['one', 'many', 'other'],
        'set21' => ['one', 'many', 'other'],
        'set22' => ['one', 'many', 'other'],
        'set23' => ['one', 'two', 'few', 'other'],
        'set24' => ['one', 'two', 'few', 'other'],
        'set25' => ['one', 'two', 'few', 'other'],
        'set26' => ['one', 'few', 'many', 'other'],
        'set27' => ['one', 'few', 'many', 'other'],
        'set28' => ['one', 'few', 'many', 'other'],
        'set29' => ['one', 'few', 'many', 'other'],
        'set30' => ['one', 'few', 'many', 'other'],
        'set31' => ['one', 'two', 'few', 'many', 'other'],
        'set32' => ['one', 'two', 'few', 'many', 'other'],
        'set33' => ['one', 'two', 'few', 'many', 'other'],
        'set34' => ['one', 'two', 'few', 'many', 'other'],
        'set35' => ['one', 'two', 'few', 'many', 'other'],
        'set36' => ['zero', 'one', 'two', 'few', 'many', 'other'],
        'set37' => ['zero', 'one', 'two', 'few', 'many', 'other'],
        'set38' => ['zero', 'one', 'two', 'few', 'many', 'other'],
    ];

    /**
     * @var array<string, string>
     */
    private static array $localeRules = [];

    /**
     * 获取语言支持的复数类别。
     *
     * @return string[]
     */
    public static function categories(string $langSet): array
    {
        return self::SET_CATEGORIES[self::ruleSet($langSet)];
    }

    /**
     * 获取整数数量对应的 CLDR 复数类别。
     */
    public static function select(string $langSet, int $count): string
    {
        $number = abs($count);
        $mod10  = $number % 10;
        $mod100 = $number % 100;

        return match (self::ruleSet($langSet)) {
            'set0'  => 'other',
            'set1'  => $number <= 1 ? 'one' : 'other',
            'set2'  => $number <= 1 ? 'one' : 'other',
            'set3'  => $number === 1 ? 'one' : 'other',
            'set4'  => $number <= 1 ? 'one' : 'other',
            'set5'  => $number <= 1 ? 'one' : 'other',
            'set6'  => ($number <= 1 || ($number >= 11 && $number <= 99)) ? 'one' : 'other',
            'set7'  => $number === 1 ? 'one' : 'other',
            'set8'  => $number === 1 ? 'one' : 'other',
            'set9'  => ($mod10 === 1 && $mod100 !== 11) ? 'one' : 'other',
            'set10' => ($mod10 === 1 && $mod100 !== 11) ? 'one' : 'other',
            'set11' => !in_array($mod10, [4, 6, 9], true) ? 'one' : 'other',
            'set12' => match (true) {
                $mod10 === 0 || ($mod100 >= 11 && $mod100 <= 19) => 'zero',
                $mod10 === 1 && $mod100 !== 11                   => 'one',
                default                                           => 'other',
            },
            'set13', 'set14' => match (true) {
                $number === 0 => 'zero',
                $number === 1 => 'one',
                default       => 'other',
            },
            'set15', 'set16' => match (true) {
                $number === 1 => 'one',
                $number === 2 => 'two',
                default       => 'other',
            },
            'set17' => match (true) {
                $number <= 1                          => 'one',
                $number >= 2 && $number <= 10         => 'few',
                default                               => 'other',
            },
            'set18' => match (true) {
                $number === 1                                        => 'one',
                $number === 0 || $number !== 1 && $mod100 >= 1 && $mod100 <= 19 => 'few',
                default                                              => 'other',
            },
            'set19' => match (true) {
                $mod10 === 1 && $mod100 !== 11                 => 'one',
                $mod10 >= 2 && $mod10 <= 4 && !($mod100 >= 12 && $mod100 <= 14) => 'few',
                default                                        => 'other',
            },
            'set20' => match (true) {
                $number <= 1                          => 'one',
                $number !== 0 && $number % 1000000 === 0 => 'many',
                default                               => 'other',
            },
            'set21', 'set22' => match (true) {
                $number === 1                           => 'one',
                $number !== 0 && $number % 1000000 === 0 => 'many',
                default                                => 'other',
            },
            'set23' => match (true) {
                $number === 1 || $number === 11                                  => 'one',
                $number === 2 || $number === 12                                  => 'two',
                $number >= 3 && $number <= 10 || $number >= 13 && $number <= 19  => 'few',
                default                                                          => 'other',
            },
            'set24', 'set25' => match (true) {
                $mod100 === 1                 => 'one',
                $mod100 === 2                 => 'two',
                $mod100 >= 3 && $mod100 <= 4  => 'few',
                default                       => 'other',
            },
            'set26' => match (true) {
                $number === 1                        => 'one',
                $number >= 2 && $number <= 4         => 'few',
                default                              => 'other',
            },
            'set27' => match (true) {
                $number === 1                                                       => 'one',
                $mod10 >= 2 && $mod10 <= 4 && !($mod100 >= 12 && $mod100 <= 14)     => 'few',
                default                                                             => 'many',
            },
            'set28', 'set30' => match (true) {
                $mod10 === 1 && $mod100 !== 11                                      => 'one',
                $mod10 >= 2 && $mod10 <= 4 && !($mod100 >= 12 && $mod100 <= 14)     => 'few',
                default                                                             => 'many',
            },
            'set29' => match (true) {
                $mod10 === 1 && !($mod100 >= 11 && $mod100 <= 19)                  => 'one',
                $mod10 >= 2 && $mod10 <= 9 && !($mod100 >= 11 && $mod100 <= 19)    => 'few',
                default                                                            => 'other',
            },
            'set31' => match (true) {
                $mod10 === 1 && $mod100 !== 11                                      => 'one',
                $number === 2                                                       => 'two',
                $number !== 2 && $mod10 >= 2 && $mod10 <= 9 && !($mod100 >= 11 && $mod100 <= 19) => 'few',
                default                                                             => 'other',
            },
            'set32' => match (true) {
                $mod10 === 1 && !in_array($mod100, [11, 71, 91], true)              => 'one',
                $mod10 === 2 && !in_array($mod100, [12, 72, 92], true)              => 'two',
                in_array($mod10, [3, 4, 9], true)
                    && !in_array($mod100, range(10, 19), true)
                    && !in_array($mod100, range(70, 79), true)
                    && !in_array($mod100, range(90, 99), true)                     => 'few',
                $number !== 0 && $number % 1000000 === 0                            => 'many',
                default                                                             => 'other',
            },
            'set33' => match (true) {
                $number === 1                                                       => 'one',
                $number === 2                                                       => 'two',
                $number === 0 || $mod100 >= 3 && $mod100 <= 10                      => 'few',
                $mod100 >= 11 && $mod100 <= 19                                      => 'many',
                default                                                             => 'other',
            },
            'set34' => match (true) {
                $number === 1                                                       => 'one',
                $number === 2                                                       => 'two',
                $number >= 3 && $number <= 6                                        => 'few',
                $number >= 7 && $number <= 10                                       => 'many',
                default                                                             => 'other',
            },
            'set35' => match (true) {
                $mod10 === 1                                                       => 'one',
                $mod10 === 2                                                       => 'two',
                in_array($mod100, [0, 20, 40, 60, 80], true)                       => 'few',
                default                                                             => 'other',
            },
            'set36' => self::selectCornish($number, $mod100),
            'set37' => match (true) {
                $number === 0                                                       => 'zero',
                $number === 1                                                       => 'one',
                $number === 2                                                       => 'two',
                $mod100 >= 3 && $mod100 <= 10                                       => 'few',
                $mod100 >= 11 && $mod100 <= 99                                      => 'many',
                default                                                             => 'other',
            },
            'set38' => match (true) {
                $number === 0                                                       => 'zero',
                $number === 1                                                       => 'one',
                $number === 2                                                       => 'two',
                $number === 3                                                       => 'few',
                $number === 6                                                       => 'many',
                default                                                             => 'other',
            },
            default => 'other',
        };
    }

    private static function selectCornish(int $number, int $mod100): string
    {
        if ($number === 0) {
            return 'zero';
        }

        if ($number === 1) {
            return 'one';
        }

        if (in_array($mod100, [2, 22, 42, 62, 82], true)
            || ($number % 1000 === 0 && in_array($number % 100000, [1000, 2000, 4000, 6000, 8000, 10000, 20000, 40000, 60000, 80000], true))
            || ($number % 1000000 === 100000)
        ) {
            return 'two';
        }

        if (in_array($mod100, [3, 23, 43, 63, 83], true)) {
            return 'few';
        }

        if ($number !== 1 && in_array($mod100, [1, 21, 41, 61, 81], true)) {
            return 'many';
        }

        return 'other';
    }

    private static function ruleSet(string $langSet): string
    {
        $locale = strtolower(str_replace('_', '-', $langSet));

        if (isset(self::$localeRules[$locale])) {
            return self::$localeRules[$locale];
        }

        $parts = explode('-', $locale);
        while ($parts) {
            $candidate = implode('-', $parts);
            if (isset(self::$localeRules[$candidate])) {
                return self::$localeRules[$candidate];
            }

            foreach (self::RULE_GROUPS as $set => $locales) {
                if (in_array($candidate, $locales, true)) {
                    return self::$localeRules[$candidate] = $set;
                }
            }

            array_pop($parts);
        }

        return 'set0';
    }
}
