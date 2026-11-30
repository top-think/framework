<?php
declare(strict_types=1);

namespace think\lang;

use InvalidArgumentException;
use RuntimeException;

/**
 * Read, encode, and write language files.
 */
final class LanguageFile
{
    public const FORMATS = ['php', 'json', 'yml', 'yaml'];

    public static function normalizeFormat(string $format): string
    {
        $format = strtolower(trim($format));

        if (!in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported language file format: %s. Available formats: %s',
                $format,
                implode(', ', self::FORMATS)
            ));
        }

        return $format;
    }

    public static function assertFormatAvailable(string $format): void
    {
        if (($format === 'yml' || $format === 'yaml')
            && (!function_exists('yaml_parse_file') || !function_exists('yaml_emit'))
        ) {
            throw new RuntimeException('The PHP yaml extension is required to read and write YAML language files');
        }
    }

    public static function validateLanguage(string $language): string
    {
        if (!self::isValidLanguage($language)) {
            throw new InvalidArgumentException(sprintf('Invalid language name: %s', $language));
        }

        return $language;
    }

    public static function isValidLanguage(string $language): bool
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._@-]*$/', $language)
            && !str_contains($language, '..');
    }

    /**
     * @return string[]
     */
    public static function discoverLanguages(string $directory): array
    {
        $languages = [];

        foreach (is_dir($directory) ? scandir($directory) ?: [] : [] as $file) {
            $path   = $directory . DIRECTORY_SEPARATOR . $file;
            $format = pathinfo($file, PATHINFO_EXTENSION);

            if (is_file($path)
                && in_array($format, self::FORMATS, true)
                && self::isValidLanguage(pathinfo($file, PATHINFO_FILENAME))
            ) {
                $language             = pathinfo($file, PATHINFO_FILENAME);
                $languages[$language] = $language;
                continue;
            }

            if (!is_dir($path) || !self::isValidLanguage($file)) {
                continue;
            }

            foreach (scandir($path) ?: [] as $languageFile) {
                if (is_file($path . DIRECTORY_SEPARATOR . $languageFile)
                    && in_array(pathinfo($languageFile, PATHINFO_EXTENSION), self::FORMATS, true)
                ) {
                    $languages[$file] = $file;
                    break;
                }
            }
        }

        $languages = array_values($languages);
        usort($languages, 'strnatcasecmp');

        return $languages;
    }

    /**
     * @return array<string, mixed>
     */
    public static function read(string $path, string $format): array
    {
        if (!is_file($path)) {
            return [];
        }

        if ($format === 'php') {
            $messages = include $path;
            if (!is_array($messages)) {
                throw new RuntimeException(sprintf('Language file must return an array: %s', $path));
            }

            return $messages;
        }

        if ($format === 'json') {
            $messages = json_decode((string) file_get_contents($path), true);
            if (!is_array($messages)) {
                throw new RuntimeException(sprintf('Invalid language JSON file: %s', $path));
            }

            return $messages;
        }

        if ($format === 'yml' || $format === 'yaml') {
            $messages = yaml_parse_file($path);
            if (!is_array($messages)) {
                throw new RuntimeException(sprintf('Invalid language YAML file: %s', $path));
            }

            return $messages;
        }

        return [];
    }

    public static function write(string $path, string $content): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new InvalidArgumentException(sprintf('Unable to create language file directory: %s', $directory));
        }

        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException(sprintf('Unable to write language file: %s', $path));
        }
    }

    /**
     * @param array<string, mixed>|mixed[] $messages
     */
    public static function encode(array $messages, string $format): string
    {
        return match ($format) {
            'php' => self::phpArray($messages),
            'json' => self::json($messages),
            'yml', 'yaml' => self::yaml($messages),
            default => throw new InvalidArgumentException(sprintf('Unsupported language file format: %s', $format)),
        };
    }

    /**
     * @param array<string, mixed>|mixed[] $messages
     */
    private static function json(array $messages): string
    {
        $content = json_encode(
            $messages,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        );

        if ($content === false) {
            throw new RuntimeException('Unable to encode JSON language file: ' . json_last_error_msg());
        }

        return $content . PHP_EOL;
    }

    /**
     * @param array<string, mixed>|mixed[] $messages
     */
    private static function yaml(array $messages): string
    {
        $content = yaml_emit($messages);
        if (!is_string($content) || $content === '') {
            throw new RuntimeException('Unable to generate YAML language file');
        }

        return $content;
    }

    /**
     * @param array<string, mixed>|mixed[] $messages
     */
    private static function phpArray(array $messages): string
    {
        return '<?php' . PHP_EOL . PHP_EOL
            . 'return ' . self::phpValue($messages, 0) . ';' . PHP_EOL;
    }

    private static function phpValue(mixed $value, int $level): string
    {
        if (!is_array($value)) {
            return var_export($value, true);
        }

        if ($value === []) {
            return '[]';
        }

        $isList = true;
        $index  = 0;
        foreach (array_keys($value) as $key) {
            if ($key !== $index++) {
                $isList = false;
                break;
            }
        }

        $indent      = str_repeat('    ', $level);
        $childIndent = $indent . '    ';
        $entries     = [];

        foreach ($value as $key => $item) {
            $exported = self::phpValue($item, $level + 1);
            if ($isList) {
                $entries[] = $childIndent . $exported . ',';
                continue;
            }

            $exportedKey = var_export($key, true);
            $entries[]   = $childIndent . $exportedKey . ' => ' . $exported . ',';
        }

        return '[' . PHP_EOL
            . implode(PHP_EOL, $entries) . PHP_EOL
            . $indent . ']';
    }
}
