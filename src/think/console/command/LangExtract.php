<?php
declare(strict_types=1);

namespace think\console\command;

use FilesystemIterator;
use InvalidArgumentException;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\lang\ExtractorInterface;
use think\lang\ExtractorManager;
use think\lang\extractor\PhpExtractor;
use think\lang\LanguageFile;
use think\lang\PluralRules;

/**
 * Extract language keys used in PHP and template files.
 */
class LangExtract extends Command
{
    protected function configure()
    {
        $this->setName('lang:extract')
            ->addOption('path', 'p', Option::VALUE_REQUIRED | Option::VALUE_IS_ARRAY, 'Files or directories to scan; may be specified multiple times')
            ->addOption('exclude', null, Option::VALUE_REQUIRED | Option::VALUE_IS_ARRAY, 'Directory names or relative paths to exclude; may be specified multiple times')
            ->addOption('output', 'o', Option::VALUE_REQUIRED, 'Write to the specified language file')
            ->addOption('lang', null, Option::VALUE_REQUIRED, 'Target language')
            ->addOption('all', null, Option::VALUE_NONE, 'Update app.<format> for all existing languages under app/lang')
            ->addOption('format', 'f', Option::VALUE_REQUIRED, 'Language file format: php, json, yml, or yaml; auto-detected when omitted')
            ->addOption('prune', null, Option::VALUE_NONE, 'Remove messages that are no longer extracted')
            ->setDescription('Extract language keys used by lang() and registered extractors');
    }

    protected function execute(Input $input, Output $output)
    {
        $writeFormat = $input->hasOption('format');
        $writeAll    = $input->hasOption('all');
        $writeLang   = $input->hasOption('lang');
        $prune       = $input->hasOption('prune');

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
            $languages     = LanguageFile::discoverLanguages($this->languageDirectory());

            if (!$languages) {
                throw new InvalidArgumentException('No language files found under app/lang to update');
            }

            $format     = $writeFormat
                ? LanguageFile::normalizeFormat((string) $input->getOption('format'))
                : $this->detectLanguageFormat($languageFiles);
            $allTargets = $this->languageTargets($languages, $format, $languageFiles);
        } else {
            $format   = $writeFormat
                ? LanguageFile::normalizeFormat((string) $input->getOption('format'))
                : $this->detectLanguageFormat();
            $language = $this->resolveLanguage($input);
        }

        LanguageFile::assertFormatAvailable($format);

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
                    $target['language'],
                    $prune
                );
            }

            foreach ($prepared as $item) {
                LanguageFile::write($item['path'], $item['content']);
            }
        } else {
            $outputPath = $this->resolveOutputPath($input, $format, $language);
            $prepared   = $this->prepareLanguageFile($outputPath, $keys, $format, $language, $prune);
            LanguageFile::write($prepared['path'], $prepared['content']);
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
    private function prepareLanguageFile(string $path, array $keys, string $format, string $language, bool $prune = false): array
    {
        $messages = LanguageFile::read($path, $format);
        $default  = (string) config('lang.default_lang', 'zh-cn');

        if ($prune) {
            $current = [];
            foreach ($keys as $item) {
                $current[strtolower($item['key'])] = true;
            }

            foreach (array_keys($messages) as $key) {
                if (!isset($current[strtolower((string) $key)])) {
                    unset($messages[$key]);
                }
            }
        }

        $messageKeys = [];
        foreach (array_keys($messages) as $key) {
            $messageKeys[strtolower((string) $key)] = $key;
        }

        foreach ($keys as $item) {
            $id     = strtolower($item['key']);
            $key    = $messageKeys[$id] ?? null;
            $exists = $key !== null;
            $base   = $language === $default ? $item['key'] : '';

            if (!$item['plural']) {
                if (!$exists) {
                    $messages[$item['key']] = $base;
                    $messageKeys[$id]       = $item['key'];
                }
                continue;
            }

            $categories = PluralRules::categories($language);
            if ($categories === ['other']) {
                if (!$exists) {
                    $messages[$item['key']] = $base;
                    $messageKeys[$id]       = $item['key'];
                } elseif (is_array($messages[$key])) {
                    $messages[$key] = $messages[$key]['other'] ?? $base;
                }
                continue;
            }

            $forms = $exists && is_array($messages[$key])
                ? $messages[$key]
                : [];

            if ($exists && !is_array($messages[$key])) {
                $base = $messages[$key];
            }

            foreach ($categories as $category) {
                if (!array_key_exists($category, $forms)) {
                    $forms[$category] = $base;
                }
            }

            if ($exists) {
                $messages[$key] = $forms;
            } else {
                $messages[$item['key']] = $forms;
                $messageKeys[$id]       = $item['key'];
            }
        }

        ksort($messages, SORT_NATURAL | SORT_FLAG_CASE);

        $content = LanguageFile::encode($messages, $format);

        return [
            'path'    => $path,
            'content' => $content,
        ];
    }

    private function resolveLanguage(Input $input): string
    {
        return LanguageFile::validateLanguage((string) $input->getOption('lang'));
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
     * @return array<int, array{language: string, path: string, format: string, legacy: bool}>
     */
    private function discoverLanguageFiles(): array
    {
        $directory = $this->languageDirectory();
        $files     = [];

        foreach (is_dir($directory) ? scandir($directory) ?: [] : [] as $file) {
            $path = $directory . DIRECTORY_SEPARATOR . $file;

            if (is_file($path)) {
                $format   = pathinfo($file, PATHINFO_EXTENSION);
                $language = pathinfo($file, PATHINFO_FILENAME);

                if (!in_array($format, LanguageFile::FORMATS, true)
                    || !LanguageFile::isValidLanguage($language)
                ) {
                    continue;
                }

                $files[] = [
                    'language' => $language,
                    'path'     => $path,
                    'format'   => $format,
                    'legacy'   => true,
                ];
                continue;
            }

            if (!is_dir($path) || !LanguageFile::isValidLanguage($file)) {
                continue;
            }

            foreach (scandir($path) ?: [] as $languageFile) {
                $languagePath = $path . DIRECTORY_SEPARATOR . $languageFile;
                $format       = pathinfo($languageFile, PATHINFO_EXTENSION);

                if (!is_file($languagePath)
                    || pathinfo($languageFile, PATHINFO_FILENAME) !== 'app'
                    || !in_array($format, LanguageFile::FORMATS, true)
                ) {
                    continue;
                }

                $files[] = [
                    'language' => $file,
                    'path'     => $languagePath,
                    'format'   => $format,
                    'legacy'   => false,
                ];
            }
        }

        usort($files, static function (array $left, array $right): int {
            return strnatcasecmp($left['language'], $right['language'])
                ?: ((int) $left['legacy'] <=> (int) $right['legacy'])
                ?: strnatcasecmp($left['path'], $right['path']);
        });

        return $files;
    }

    /**
     * @param string[] $languages
     * @param array<int, array{language: string, path: string, format: string, legacy: bool}> $languageFiles
     * @return array<int, array{language: string, path: string, format: string}>
     */
    private function languageTargets(array $languages, string $format, array $languageFiles): array
    {
        $existingFormats = [];
        $existingPaths   = [];

        foreach ($languageFiles as $file) {
            if (!$file['legacy']) {
                $existingFormats[$file['language']][] = $file['format'];
                $existingPaths[$file['language']][$file['format']] = $file['path'];
            }
        }

        $targets = [];

        foreach ($languages as $language) {
            if (isset($existingFormats[$language]) && !in_array($format, $existingFormats[$language], true)) {
                $existingFormat = $existingFormats[$language][0];
                throw new InvalidArgumentException(sprintf(
                    'Language file %s has format .%s, which does not match the specified format %s',
                    $this->relativePath($existingPaths[$language][$existingFormat]),
                    $existingFormat,
                    $format
                ));
            }

            $targets[] = [
                'language' => $language,
                'path'     => $this->languagePath($language, 'app.' . $format),
                'format'   => $format,
            ];
        }

        return $targets;
    }

    private function resolveOutputPath(Input $input, string $format, string $language): string
    {
        $path = $input->getOption('output');
        if (!is_string($path) || $path === '') {
            return $this->languagePath($language, 'app.' . $format);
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

    private function languagePath(string $language, string $file): string
    {
        return $this->languageDirectory() . DIRECTORY_SEPARATOR
            . $language . DIRECTORY_SEPARATOR . $file;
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
