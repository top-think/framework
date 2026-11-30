<?php
declare(strict_types=1);

namespace think\lang;

use UnexpectedValueException;

/**
 * 按文件后缀调度语言 key 提取器。
 */
final class ExtractorManager
{
    /**
     * @var array<string, ExtractorInterface[]>
     */
    private array $extractors = [];

    /**
     * @var array<class-string<ExtractorInterface>, true>
     */
    private array $registered = [];

    public function add(ExtractorInterface $extractor): self
    {
        if (isset($this->registered[$extractor::class])) {
            return $this;
        }

        $this->registered[$extractor::class] = true;

        foreach ($extractor->fileExtensions() as $extension) {
            if (!is_string($extension)) {
                throw new UnexpectedValueException(sprintf('Extractor %s returned a non-string file extension', $extractor::class));
            }

            $extension = strtolower(ltrim($extension, '.'));

            if ($extension === '') {
                throw new UnexpectedValueException(sprintf('Extractor %s returned an empty file extension', $extractor::class));
            }

            $this->extractors[$extension][] = $extractor;
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public function fileExtensions(): array
    {
        $extensions = array_keys($this->extractors);
        sort($extensions);

        return $extensions;
    }

    public function supports(string $file): bool
    {
        return isset($this->extractors[$this->extension($file)]);
    }

    /**
     * @return ExtractedKey[]
     */
    public function extract(string $file): array
    {
        $extractors = $this->extractors[$this->extension($file)] ?? [];
        $entries    = [];

        foreach ($extractors as $extractor) {
            foreach ($extractor->extract($file) as $entry) {
                if (!$entry instanceof ExtractedKey) {
                    throw new UnexpectedValueException(sprintf(
                        'Extractor %s must return instances of %s',
                        $extractor::class,
                        ExtractedKey::class
                    ));
                }

                if ($entry->getName() === '') {
                    continue;
                }

                $id = $entry->getName() . "\0" . (int) $entry->isPlural();
                if (!isset($entries[$id])) {
                    $entries[$id] = $entry;
                }
            }
        }

        return array_values($entries);
    }

    private function extension(string $file): string
    {
        return strtolower(pathinfo($file, PATHINFO_EXTENSION));
    }
}
