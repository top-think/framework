<?php
declare(strict_types=1);

namespace think\console\command;

use InvalidArgumentException;
use RuntimeException;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\lang\LanguageFile;
use think\lang\PluralRules;

/**
 * Publish framework language messages into the application.
 */
class LangPublish extends Command
{
    private const SOURCE_LANGUAGE = 'zh-cn';

    protected function configure()
    {
        $this->setName('lang:publish')
            ->addOption('lang', null, Option::VALUE_REQUIRED, 'Target language')
            ->addOption('all', null, Option::VALUE_NONE, 'Publish all existing languages under app/lang')
            ->addOption('prune', null, Option::VALUE_NONE, 'Remove messages no longer present in the framework source')
            ->setDescription('Publish framework language messages into app/lang');
    }

    protected function execute(Input $input, Output $output)
    {
        $writeAll  = $input->hasOption('all');
        $writeLang = $input->hasOption('lang');
        $prune     = $input->hasOption('prune');

        if ($writeAll && $writeLang) {
            throw new InvalidArgumentException('--all and --lang cannot be used together');
        }

        if (!$writeAll && !$writeLang) {
            throw new InvalidArgumentException('Either --all or --lang must be specified');
        }

        $sourcePath = $this->app->getThinkPath() . 'lang' . DIRECTORY_SEPARATOR . self::SOURCE_LANGUAGE . '.php';
        if (!is_file($sourcePath)) {
            throw new RuntimeException(sprintf('Framework language source not found: %s', $sourcePath));
        }

        $source = LanguageFile::read($sourcePath, 'php');

        if ($writeAll) {
            $languages = LanguageFile::discoverLanguages($this->languageDirectory());
            if (!$languages) {
                throw new InvalidArgumentException('No language files found under app/lang to publish');
            }
        } else {
            $languages = [
                LanguageFile::validateLanguage((string) $input->getOption('lang')),
            ];
        }

        $prepared = [];
        foreach ($languages as $language) {
            $prepared[] = $this->prepareLanguageFile($language, $source, $prune);
        }

        foreach ($prepared as $item) {
            LanguageFile::write($item['path'], $item['content']);
            $output->writeln(sprintf(
                'Published framework language messages to %s (%d added, %d removed).',
                $item['path'],
                $item['added'],
                $item['removed']
            ));
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $source
     * @return array{path: string, content: string, added: int, removed: int}
     */
    private function prepareLanguageFile(string $language, array $source, bool $prune): array
    {
        $target  = $this->languagePath($language, 'think.php');
        $message = LanguageFile::read($target, 'php');
        $legacy  = LanguageFile::read($this->languageDirectory() . DIRECTORY_SEPARATOR . $language . '.php', 'php');

        $existing  = array_change_key_case($message, CASE_LOWER);
        $legacy    = array_change_key_case($legacy, CASE_LOWER);
        $sourceIds = [];
        $added     = 0;
        $removed   = 0;

        foreach ($source as $key => $value) {
            $id = strtolower($key);
            $sourceIds[$id] = true;

            if (array_key_exists($id, $existing)) {
                continue;
            }

            $message[$key] = array_key_exists($id, $legacy)
                ? $legacy[$id]
                : $this->initialValue($key, $value, $language);
            $existing[$id] = $message[$key];
            $added++;
        }

        if ($prune) {
            foreach (array_keys($message) as $key) {
                if (!isset($sourceIds[strtolower((string) $key)])) {
                    unset($message[$key]);
                    $removed++;
                }
            }
        }

        ksort($message, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'path'    => $target,
            'content' => LanguageFile::encode($message, 'php'),
            'added'   => $added,
            'removed' => $removed,
        ];
    }

    private function initialValue(string $key, mixed $value, string $language): mixed
    {
        if (strtolower($language) === self::SOURCE_LANGUAGE) {
            return $value;
        }

        return $this->placeholder($key, $value, $language);
    }

    private function placeholder(string $key, mixed $value, string $language): mixed
    {
        if (!is_array($value)) {
            return $key;
        }

        $categories = PluralRules::categories($language);
        if ($categories === ['other']) {
            return $key;
        }

        return array_fill_keys($categories, $key);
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
}
