<?php
declare(strict_types=1);

namespace think\lang\extractor;

use think\lang\ExtractedKey;
use think\lang\ExtractorInterface;

/**
 * 提取 PHP 源码中的 lang()、Lang::get() 和 Lang::has() 静态 key 及复数调用标记。
 */
final class PhpExtractor implements ExtractorInterface
{
    public function fileExtensions(): array
    {
        return ['php'];
    }

    public function extract(string $file): iterable
    {
        $tokens = token_get_all((string) file_get_contents($file));
        $count  = count($tokens);

        for ($index = 0; $index < $count; $index++) {
            $token = $tokens[$index];

            if (!is_array($token) || !$this->isNameToken($token[0])) {
                continue;
            }

            $name  = ltrim($token[1], '\\');
            $parts = explode('\\', $name);
            $base  = end($parts);

            if (strcasecmp($base, 'lang') === 0) {
                if ($this->isMemberCall($tokens, $index)) {
                    continue;
                }

                $open = $this->nextSignificant($tokens, $index + 1);
                if ($this->isCharacter($tokens, $open, '(')) {
                    $key = $this->firstStringArgument($tokens, $open);
                    if ($key !== null) {
                        yield new ExtractedKey($key, $this->hasCountArgument($tokens, $open));
                    }
                }
            }
        }

        for ($index = 0; $index < $count; $index++) {
            $token = $tokens[$index];

            if (!is_array($token) || !$this->isNameToken($token[0])) {
                continue;
            }

            $parts = explode('\\', ltrim($token[1], '\\'));
            if (strcasecmp((string) end($parts), 'lang') !== 0) {
                continue;
            }

            $doubleColon = $this->nextSignificant($tokens, $index + 1);
            if (!is_array($tokens[$doubleColon] ?? null) || $tokens[$doubleColon][0] !== T_DOUBLE_COLON) {
                continue;
            }

            $method = $this->nextSignificant($tokens, $doubleColon + 1);
            if (!is_array($tokens[$method] ?? null)
                || !in_array(strtolower($tokens[$method][1]), ['get', 'has'], true)
            ) {
                continue;
            }

            $open = $this->nextSignificant($tokens, $method + 1);
            if (!$this->isCharacter($tokens, $open, '(')) {
                continue;
            }

            $key = $this->firstStringArgument($tokens, $open);
            if ($key !== null) {
                yield new ExtractedKey($key, $this->hasCountArgument($tokens, $open));
            }
        }
    }

    public static function decodeString(string $literal): string
    {
        if (($literal[0] ?? '') === 'b' || ($literal[0] ?? '') === 'B') {
            $literal = substr($literal, 1);
        }

        $quote = $literal[0] ?? '';
        $value = substr($literal, 1, -1);

        if ($quote === "'") {
            return preg_replace_callback('/\\\\([\\\\\'])/', static fn (array $match): string => $match[1], $value);
        }

        return stripcslashes($value);
    }

    private function firstStringArgument(array $tokens, int $open): ?string
    {
        $index = $this->nextSignificant($tokens, $open + 1);

        // PHP 8 命名参数，例如 lang(name: 'message')。
        if (is_array($tokens[$index] ?? null) && $tokens[$index][0] === T_STRING) {
            $colon = $this->nextSignificant($tokens, $index + 1);
            if ($this->isCharacter($tokens, $colon, ':')) {
                $index = $this->nextSignificant($tokens, $colon + 1);
            }
        }

        $token = $tokens[$index] ?? null;
        if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }

        $after = $this->nextSignificant($tokens, $index + 1);
        if (!$this->isCharacter($tokens, $after, ',') && !$this->isCharacter($tokens, $after, ')')) {
            return null;
        }

        return self::decodeString($token[1]);
    }

    private function hasCountArgument(array $tokens, int $open): bool
    {
        $arguments = $this->argumentRanges($tokens, $open);
        if (!isset($arguments[1])) {
            return false;
        }

        [$start, $end] = $arguments[1];
        $start         = $this->nextSignificant($tokens, $start);

        $colon = $this->nextSignificant($tokens, $start + 1);
        if (!is_array($tokens[$start] ?? null) || !$this->isCharacter($tokens, $colon, ':')) {
            $colon = null;
        }

        if ($colon !== null) {
            $start = $this->nextSignificant($tokens, $colon + 1);
        }

        if ($this->isCharacter($tokens, $start, '[')) {
            $close = $this->matchingDelimiter($tokens, $start, '[', ']');
            return $close !== null && $this->arrayHasCount($tokens, $start + 1, $close - 1);
        }

        $token = $tokens[$start] ?? null;
        if (is_array($token) && $token[0] === T_ARRAY) {
            $parenthesis = $this->nextSignificant($tokens, $start + 1);
            if ($this->isCharacter($tokens, $parenthesis, '(')) {
                $close = $this->matchingDelimiter($tokens, $parenthesis, '(', ')');
                return $close !== null && $this->arrayHasCount($tokens, $parenthesis + 1, $close - 1);
            }
        }

        return false;
    }

    /**
     * @return array<int, array{int, int}>
     */
    private function argumentRanges(array $tokens, int $open): array
    {
        $ranges = [];
        $start  = $open + 1;
        $depth  = 0;

        for ($index = $open + 1, $count = count($tokens); $index < $count; $index++) {
            $token = $tokens[$index];
            if (!is_string($token)) {
                continue;
            }

            if (in_array($token, ['(', '[', '{'], true)) {
                $depth++;
                continue;
            }

            if (in_array($token, [')', ']', '}'], true)) {
                if ($token === ')' && $depth === 0) {
                    $ranges[] = [$start, $index - 1];
                    break;
                }

                $depth--;
                continue;
            }

            if ($token === ',' && $depth === 0) {
                $ranges[] = [$start, $index - 1];
                $start    = $index + 1;
            }
        }

        return $ranges;
    }

    private function arrayHasCount(array $tokens, int $start, int $end): bool
    {
        $depth = 0;

        for ($index = $start; $index <= $end; $index++) {
            $token = $tokens[$index];

            if (is_string($token)) {
                if (in_array($token, ['(', '[', '{'], true)) {
                    $depth++;
                } elseif (in_array($token, [')', ']', '}'], true)) {
                    $depth--;
                }
                continue;
            }

            if ($depth !== 0 || !in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_STRING], true)) {
                continue;
            }

            $name = $token[0] === T_CONSTANT_ENCAPSED_STRING
                ? self::decodeString($token[1])
                : $token[1];
            if (strcasecmp($name, 'count') !== 0) {
                continue;
            }

            $arrow = $this->nextSignificant($tokens, $index + 1);
            if (is_array($tokens[$arrow] ?? null) && $tokens[$arrow][0] === T_DOUBLE_ARROW) {
                return true;
            }
        }

        return false;
    }

    private function matchingDelimiter(array $tokens, int $open, string $opening, string $closing): ?int
    {
        $depth = 0;

        for ($index = $open, $count = count($tokens); $index < $count; $index++) {
            if (!$this->isCharacter($tokens, $index, $opening) && !$this->isCharacter($tokens, $index, $closing)) {
                continue;
            }

            if ($this->isCharacter($tokens, $index, $opening)) {
                $depth++;
            } else {
                $depth--;
                if ($depth === 0) {
                    return $index;
                }
            }
        }

        return null;
    }

    private function isMemberCall(array $tokens, int $index): bool
    {
        $previous = $this->previousSignificant($tokens, $index - 1);
        if (!is_array($previous)) {
            return false;
        }

        return in_array($previous[0], [
            T_OBJECT_OPERATOR,
            T_NULLSAFE_OBJECT_OPERATOR,
            T_DOUBLE_COLON,
            T_FUNCTION,
        ], true);
    }

    private function isNameToken(int $id): bool
    {
        return in_array($id, [
            T_STRING,
            T_NAME_FULLY_QUALIFIED,
            T_NAME_QUALIFIED,
            T_NAME_RELATIVE,
        ], true);
    }

    private function isCharacter(array $tokens, int $index, string $character): bool
    {
        return ($tokens[$index] ?? null) === $character;
    }

    private function nextSignificant(array $tokens, int $index): int
    {
        $count = count($tokens);
        for (; $index < $count; $index++) {
            if (!$this->isIgnorable($tokens[$index])) {
                break;
            }
        }

        return $index;
    }

    private function previousSignificant(array $tokens, int $index): array|string|null
    {
        for (; $index >= 0; $index--) {
            if (!$this->isIgnorable($tokens[$index])) {
                return $tokens[$index];
            }
        }

        return null;
    }

    private function isIgnorable(array|string $token): bool
    {
        return is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
    }
}
