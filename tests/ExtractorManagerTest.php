<?php

namespace think\tests;

use PHPUnit\Framework\TestCase;
use think\lang\ExtractedKey;
use think\lang\ExtractorInterface;
use think\lang\ExtractorManager;
use UnexpectedValueException;

class ExtractorManagerTest extends TestCase
{
    public function testRejectsNonStringFileExtension()
    {
        $extractor = new class implements ExtractorInterface {
            public function fileExtensions(): array
            {
                return [123];
            }

            public function extract(string $file): iterable
            {
                return [];
            }
        };

        $this->assertExtractorError(
            'returned a non-string file extension',
            $extractor
        );
    }

    public function testRejectsEmptyFileExtension()
    {
        $extractor = new class implements ExtractorInterface {
            public function fileExtensions(): array
            {
                return ['.'];
            }

            public function extract(string $file): iterable
            {
                return [];
            }
        };

        $this->assertExtractorError(
            'returned an empty file extension',
            $extractor
        );
    }

    public function testRejectsInvalidExtractedValue()
    {
        $extractor = new class implements ExtractorInterface {
            public function fileExtensions(): array
            {
                return ['txt'];
            }

            public function extract(string $file): iterable
            {
                yield new \stdClass();
            }
        };

        $manager = (new ExtractorManager())->add($extractor);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage(sprintf(
            'Extractor %s must return instances of %s',
            $extractor::class,
            ExtractedKey::class
        ));

        $manager->extract('test.txt');
    }

    private function assertExtractorError(string $message, ExtractorInterface $extractor): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage(sprintf('Extractor %s %s', $extractor::class, $message));

        (new ExtractorManager())->add($extractor);
    }
}
