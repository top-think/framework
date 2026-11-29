<?php
declare(strict_types=1);

namespace think\console\command;

use FilesystemIterator;
use InvalidArgumentException;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\lang\ExtractorInterface;
use think\lang\ExtractorManager;
use think\lang\extractor\PhpExtractor;
use think\lang\PluralRules;

/**
 * Extract language keys used in PHP and template files.
 */
class LangExtract extends Command
{
    private const FORMATS = ['php', 'json', 'yml', 'yaml'];

    protected function configure()
    {
        $this->setName('lang:extract')
            ->addOption('path', 'p', Option::VALUE_REQUIRED | Option::VALUE_IS_ARRAY, 'Files or directories to scan; may be specified multiple times')
            ->addOption('exclude', null, Option::VALUE_REQUIRED | Option::VALUE_IS_ARRAY, 'Directory names or relative paths to exclude; may be specified multiple times')
            ->addOption('output', 'o', Option::VALUE_REQUIRED, 'Write to the specified language file')
            ->addOption('lang', null, Option::VALUE_REQUIRED, 'Target language')
            ->addOption('all', null, Option::VALUE_NONE, 'Update all existing language files under app/lang')
            ->addOption('format', 'f', Option::VALUE_REQUIRED, 'Language file format: php, json, yml, or yaml; auto-detected when omitted')
            ->setDescription('Extract language keys used by lang() and registered extractors');
    }

    protected function execute(Input $input, Output $output)
    {
        $writeFormat = $input->hasOption('format');
        $writeAll    = $input->hasOption('all');
        $writeLang   = $input->hasOption('lang');

        if ($writeAll && $writeLang) {
            throw new InvalidArgumentException('--all and --lang cannot be used together');
        }

        if (!$writeAll && !$writeLang) {
            throw new InvalidArgumentException('Either --all or --lang must be specified');
        }

        $outputOption = $input->getOption('output');
        if ($writeAll && is_string($outputOption) && $outputOption !== '') {
            throw new InvalidArgumentException('The --output path cannot be used with --all');
        }

        $format       = null;
        $language     = null;
        $allTargets   = [];

        if ($writeAll) {
            $languageFiles = $this->discoverLanguageFiles();

            if (!$languageFiles) {
                throw new InvalidArgumentException('No language files found under app/lang to update');
            }

            $format     = $writeFormat
                ? $this->normalizeFormat((string) $input->getOption('format'))
                : $this->detectLanguageFormat($languageFiles);
            $allTargets = $this->languageTargets($languageFiles, $format);
        } else {
            $format   = $writeFormat
                ? $this->normalizeFormat((string) $input->getOption('format'))
                : $this->detectLanguageFormat();
            $language = $this->resolveLanguage($input);
        }

        $this->assertFormatAvailable($format);

        $manager = $this->createExtractorManager();
        $paths   = $this->scanPaths($input);
        $exclude = array_values(array_unique(array_merge(
            (array) config('lang.extract.exclude', []),
            $input->getOption('exclude')
        )));

        $files = $this->collectFiles($paths, $exclude, $manager);
        $keys  = $this->extractKeys($files, $manager);

        if ($writeAll) {
            $prepared = [];
            foreach ($allTargets as $target) {
                $prepared[] = $this->prepareLanguageFile(
                    $target['path'],
                    $keys,
                    $format,
                    $target['language']
                );
            }

            foreach ($prepared as $item) {
                $this->writeLanguageFile($item['path'], $item['content']);
            }
        } else {
            $outputPath = $this->resolveOutputPath($input, $format, $language);
            $prepared   = $this->prepareLanguageFile($outputPath, $keys, $format, $language);
            $this->writeLanguageFile($prepared['path'], $prepared['content']);
        }

        return 0;
    }

    private function createExtractorManager(): ExtractorManager
    {
        $manager = $this->app->make(ExtractorManager::class);
        $manager->add(new PhpExtractor());

        foreach ((array) config('lang.extract.extractors', []) as $extractor) {
            if (is_string($extractor)) {
                $extractor = $this->app->make($extractor);
            }

            if (!$extractor instanceof ExtractorInterface) {
                throw new InvalidArgumentException(sprintf(
                    'Language extractor must implement %s',
                    ExtractorInterface::class
                ));
            }

            $manager->add($extractor);
        }

        return $manager;
    }

    /**
     * @return string[]
     */
    private function scanPaths(Input $input): array
    {
        $paths = $input->getOption('path');
        if (!$paths) {
            $paths = (array) config('lang.extract.paths', []);
        }

        if (!$paths) {
            $paths = array_values(array_filter(
                ['app', 'route', 'view'],
                fn (string $path): bool => is_dir($this->app->getRootPath() . $path)
            ));
        }

        $resolved = [];
        foreach ($paths as $path) {
            $path = $this->resolvePath((string) $path);
            $real = realpath($path);

            if ($real === false || (!is_file($real) && !is_dir($real)) || !is_readable($real)) {
                throw new InvalidArgumentException(sprintf('Scan path does not exist or is not readable: %s', $path));
            }

            $resolved[$real] = $real;
        }

        return array_values($resolved);
    }

    /**
     * @param string[] $paths
     * @param string[] $exclude
     * @return string[]
     */
    private function collectFiles(array $paths, array $exclude, ExtractorManager $manager): array
    {
        $files = [];

        foreach ($paths as $path) {
            if (is_file($path)) {
                if ($manager->supports($path)) {
                    $files[$path] = $path;
                }
                continue;
            }

            $directory = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
            $filter    = new RecursiveCallbackFilterIterator(
                $directory,
                function (SplFileInfo $file) use ($path, $exclude): bool {
                    if (!$file->isDir()) {
                        return true;
                    }

                    return !$this->isExcluded($file->getPathname(), $path, $exclude);
                }
            );

            $iterator = new RecursiveIteratorIterator($filter);
            foreach ($iterator as $file) {
                if ($file instanceof SplFileInfo && $file->isFile() && $manager->supports($file->getPathname())) {
                    $pathname         = $file->getPathname();
                    $files[$pathname] = $pathname;
                }
            }
        }

        $files = array_values($files);
        sort($files);

        return $files;
    }

    private function isExcluded(string $path, string $root, array $exclude): bool
    {
        $relative = str_replace('\\', '/', ltrim(substr($path, strlen($root)), '/\\'));
        $basename = basename($path);

        foreach ($exclude as $rule) {
            $rule = trim(str_replace('\\', '/', (string) $rule), '/');
            if ($rule === '') {
                continue;
            }

            if ($basename === $rule || $relative === $rule || str_starts_with($relative, $rule . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string[] $files
     * @return array<int, array{key: string, plural: bool, files: string[]}>
     */
    private function extractKeys(array $files, ExtractorManager $manager): array
    {
        $keys = [];

        foreach ($files as $file) {
            $source = $this->relativePath($file);

            foreach ($manager->extract($file) as $entry) {
                $key = $entry->getName();
                $id = mb_strtolower($key, 'UTF-8');

                if (!isset($keys[$id])) {
                    $keys[$id] = [
                        'key'    => $key,
                        'plural' => $entry->isPlural(),
                        'files'  => [],
                    ];
                } elseif ($keys[$id]['plural'] !== $entry->isPlural()) {
                    $keys[$id]['conflict'] = true;
                }

                $keys[$id]['files'][$source] = $source;
            }
        }

        foreach ($keys as $item) {
            if (isset($item['conflict'])) {
                throw new InvalidArgumentException(sprintf(
                    'Language key %s is used with both normal and count translations: %s',
                    $item['key'],
                    implode(', ', $item['files'])
                ));
            }
        }

        uasort($keys, static fn (array $left, array $right): int => strnatcasecmp($left['key'], $right['key']));

        return array_map(static function (array $item): array {
            unset($item['conflict']);
            $item['files'] = array_values($item['files']);
            return $item;
        }, array_values($keys));
    }

    /**
     * @param array<int, array{key: string, plural: bool, files: string[]}> $keys
     */
    private function prepareLanguageFile(string $path, array $keys, string $format, string $language): array
    {
        $messages = $this->readLanguageFile($path, $format);
        $default  = (string) config('lang.default_lang', 'zh-cn');

        foreach ($keys as $item) {
            $exists = array_key_exists($item['key'], $messages);
            $base   = $language === $default ? $item['key'] : '';

            if (!$item['plural']) {
                if (!$exists) {
                    $messages[$item['key']] = $base;
                }
                continue;
            }

            $categories = PluralRules::categories($language);
            if ($categories === ['other']) {
                if (!$exists) {
                    $messages[$item['key']] = $base;
                } elseif (is_array($messages[$item['key']])) {
                    $messages[$item['key']] = $messages[$item['key']]['other'] ?? $base;
                }
                continue;
            }

            $forms = $exists && is_array($messages[$item['key']])
                ? $messages[$item['key']]
                : [];

            if ($exists && !is_array($messages[$item['key']])) {
                $base = $messages[$item['key']];
            }

            foreach ($categories as $category) {
                if (!array_key_exists($category, $forms)) {
                    $forms[$category] = $base;
                }
            }

            $messages[$item['key']] = $forms;
        }

        ksort($messages, SORT_NATURAL | SORT_FLAG_CASE);

        $content = match ($format) {
            'php' => $this->phpArray($messages),
            'json' => $this->json($messages),
            'yml', 'yaml' => $this->yaml($messages),
            default => throw new InvalidArgumentException(sprintf('Unsupported language file format: %s', $format)),
        };

        return [
            'path'    => $path,
            'content' => $content,
        ];
    }

    private function writeLanguageFile(string $path, string $content): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new InvalidArgumentException(sprintf('Unable to create language file directory: %s', $directory));
        }

        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException(sprintf('Unable to write language file: %s', $path));
        }
    }

    private function resolveLanguage(Input $input): string
    {
        $language = (string) $input->getOption('lang');

        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._@-]*$/', $language) || str_contains($language, '..')) {
            throw new InvalidArgumentException(sprintf('Invalid language name: %s', $language));
        }

        return $language;
    }

    private function detectLanguageFormat(?array $languageFiles = null): string
    {
        $languageFiles ??= $this->discoverLanguageFiles();
        $formats       = array_values(array_unique(array_column($languageFiles, 'format')));

        if (count($formats) > 1) {
            throw new InvalidArgumentException(sprintf(
                'Multiple language file formats detected (%s); specify the output format with --format',
                implode(', ', array_values($formats))
            ));
        }

        return $formats[0] ?? 'php';
    }

    /**
     * @return array<int, array{language: string, path: string, format: string}>
     */
    private function discoverLanguageFiles(): array
    {
        $directory = $this->languageDirectory();
        $files     = [];

        foreach (is_dir($directory) ? scandir($directory) ?: [] : [] as $file) {
            $path = $directory . DIRECTORY_SEPARATOR . $file;
            if (!is_file($path)) {
                continue;
            }

            $format   = pathinfo($file, PATHINFO_EXTENSION);
            $language = pathinfo($file, PATHINFO_FILENAME);

            if (!in_array($format, self::FORMATS, true)
                || $language === ''
                || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._@-]*$/', $language)
                || str_contains($language, '..')
            ) {
                continue;
            }

            $files[] = [
                'language' => $language,
                'path'     => $path,
                'format'   => $format,
            ];
        }

        usort($files, static fn (array $left, array $right): int => strnatcasecmp($left['language'], $right['language']));

        return $files;
    }

    /**
     * @param array<int, array{language: string, path: string, format: string}> $languageFiles
     * @return array<int, array{language: string, path: string, format: string}>
     */
    private function languageTargets(array $languageFiles, string $format): array
    {
        foreach ($languageFiles as $file) {
            if ($file['format'] !== $format) {
                throw new InvalidArgumentException(sprintf(
                    'Language file %s has format .%s, which does not match the specified format %s',
                    $this->relativePath($file['path']),
                    $file['format'],
                    $format
                ));
            }
        }

        return $languageFiles;
    }

    private function normalizeFormat(string $format): string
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

    private function assertFormatAvailable(string $format): void
    {
        if (($format === 'yml' || $format === 'yaml')
            && (!function_exists('yaml_parse_file') || !function_exists('yaml_emit'))
        ) {
            throw new RuntimeException('The PHP yaml extension is required to read and write YAML language files');
        }
    }

    private function resolveOutputPath(Input $input, string $format, string $language): string
    {
        $path = $input->getOption('output');
        if (!is_string($path) || $path === '') {
            return $this->languageDirectory() . DIRECTORY_SEPARATOR . $language . '.' . $format;
        }

        if (str_starts_with($path, '=')) {
            $path = substr($path, 1);
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        if ($extension === '') {
            throw new InvalidArgumentException('The file specified by --output must have a language file extension');
        }

        if ($extension !== $format) {
            throw new InvalidArgumentException(sprintf(
                'Output file extension .%s does not match the language file format %s',
                $extension,
                $format
            ));
        }

        return $this->resolvePath($path);
    }

    private function languageDirectory(): string
    {
        return rtrim($this->app->getAppPath(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'lang';
    }

    /**
     * @return array<string, mixed>
     */
    private function readLanguageFile(string $path, string $format): array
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

    private function json(array $messages): string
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

    private function yaml(array $messages): string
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
    private function phpArray(array $messages): string
    {
        return '<?php' . PHP_EOL . PHP_EOL
            . 'return ' . $this->phpValue($messages, 0) . ';' . PHP_EOL;
    }

    private function phpValue(mixed $value, int $level): string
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
        $keyWidth    = 0;

        if (!$isList) {
            foreach (array_keys($value) as $key) {
                $keyWidth = max($keyWidth, mb_strwidth(var_export($key, true), 'UTF-8'));
            }
        }

        foreach ($value as $key => $item) {
            $exported = $this->phpValue($item, $level + 1);
            if ($isList) {
                $entries[] = $childIndent . $exported . ',';
                continue;
            }

            $exportedKey = var_export($key, true);
            $padding     = $keyWidth - mb_strwidth($exportedKey, 'UTF-8') + 1;
            $entries[]   = $childIndent . $exportedKey . str_repeat(' ', $padding) . '=> ' . $exported . ',';
        }

        return '[' . PHP_EOL
            . implode(PHP_EOL, $entries) . PHP_EOL
            . $indent . ']';
    }

    private function resolvePath(string $path): string
    {
        if (preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/])/', $path)) {
            return $path;
        }

        return $this->app->getRootPath() . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), '/\\');
    }

    private function relativePath(string $path): string
    {
        $root = rtrim(str_replace('\\', '/', $this->app->getRootPath()), '/') . '/';
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }
}
