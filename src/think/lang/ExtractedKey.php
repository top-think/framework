<?php
declare(strict_types=1);

namespace think\lang;

/**
 * 语言提取器返回的语言 key。
 */
final class ExtractedKey
{
    public function __construct(
        private string $name,
        private bool $plural = false
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isPlural(): bool
    {
        return $this->plural;
    }
}
