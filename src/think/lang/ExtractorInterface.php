<?php
declare(strict_types=1);

namespace think\lang;

/**
 * 语言 key 提取器扩展接口。
 */
interface ExtractorInterface
{
    /**
     * 支持的源文件后缀，不需要包含点号。
     *
     * @return string[]
     */
    public function fileExtensions(): array;

    /**
     * 从源文件中提取语言 key 和复数调用标记。
     *
     * @return iterable<ExtractedKey>
     */
    public function extract(string $file): iterable;
}
