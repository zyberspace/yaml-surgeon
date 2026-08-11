<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ReadException;
use YamlSurgeon\Exception\SeekException;
use YamlSurgeon\Tests\Support\FakeFileWrapper;
use YamlSurgeon\YamlDataHolder;

/**
 * @internal
 */
#[CoversClass(YamlDataHolder::class)]
final class YamlDataHolderTest extends TestCase
{
    protected function setUp(): void
    {
        stream_wrapper_register('fakefile', FakeFileWrapper::class);
    }

    protected function tearDown(): void
    {
        stream_wrapper_unregister('fakefile');
    }

    public function testCreatingWithoutAnyArgumentsThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Either yaml, filepath or stream must be provided');

        new YamlDataHolder();
    }

    public function testCreatingWithYamlStringAndFilepathThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Only one of yaml, filepath or stream must be provided');

        new YamlDataHolder(yamlString: 'foo: bar', filepath: 'test.yaml');
    }

    public function testCreatingWithYamlStringAndStreamThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Only one of yaml, filepath or stream must be provided');

        new YamlDataHolder(yamlString: 'foo: bar', stream: fopen('php://temp', 'r+'));
    }

    public function testCreatingWithFilepathAndStreamThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Only one of yaml, filepath or stream must be provided');

        new YamlDataHolder(filepath: 'test.yaml', stream: fopen('php://temp', 'r+'));
    }

    public function testCreatingWithInvalidStreamThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Stream must be a valid resource');

        new YamlDataHolder(stream: 'invalid stream');
    }

    public function testStreamShouldBeUsedAsIs(): void
    {
        $stream = fopen('php://temp', 'r+');
        $yaml = new YamlDataHolder(stream: $stream);

        $reflection = new \ReflectionClass(YamlDataHolder::class);
        $this->assertSame($stream, $reflection->getProperty('stream')->getValue($yaml));
    }

    public function testFilepathWithNotExistingFileThrowsError(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Can not get size of file test.yaml.');

        new YamlDataHolder(filepath: 'test.yaml');
    }

    public function testNotReadableFilepathWithBigFileThrowsError(): void
    {
        $filepath = 'fakefile://test.yaml?size=30M&fail_to_open=true';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(\sprintf('Can not open file %s for reading.', $filepath));

        new YamlDataHolder(filepath: $filepath, memoryThreshold: 0);
    }

    public function testNotReadableFilepathWithSmallFileThrowsError(): void
    {
        $filepath = 'fakefile://test.yaml?size=3K&fail_to_open=true';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(\sprintf('Can not read file %s.', $filepath));

        new YamlDataHolder(filepath: $filepath);
    }

    public function testBigFilesAreReadDirectlyFromFilesystem(): void
    {
        $reflection = new \ReflectionClass(YamlDataHolder::class);

        // Test with one byte above the default memory threshold (20MB)
        $filepath = 'fakefile://test.yaml?size='.(20 * 1024 * 1024 + 1);
        $yaml = new YamlDataHolder(filepath: $filepath);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertSame($filepath, stream_get_meta_data($stream)['uri'] ?? null);

        // Test with custom threshold
        $customThreshold = 10 * 1024 * 1024; // 10MB
        $filepath = 'fakefile://test.yaml?size='.($customThreshold + 1);
        $yaml = new YamlDataHolder(filepath: $filepath, memoryThreshold: $customThreshold);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertSame($filepath, stream_get_meta_data($stream)['uri'] ?? null);

        // Test with threshold set to 0 (always read from filesystem)
        $filepath = 'fakefile://test.yaml?size=1';
        $yaml = new YamlDataHolder(filepath: $filepath, memoryThreshold: 0);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertSame($filepath, stream_get_meta_data($stream)['uri'] ?? null);
    }

    public function testSmallFilesAreReadIntoMemory(): void
    {
        $reflection = new \ReflectionClass(YamlDataHolder::class);

        // Test with exactly the default memory threshold (20MB)
        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest').'.yaml';
        $this->assertSame(
            20 * 1024 * 1024,
            file_put_contents($filepath, str_repeat('a', 20 * 1024 * 1024)),
            'Test file should be exactly 20MB.',
        );
        $yaml = new YamlDataHolder(filepath: $filepath);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertNotSame(
            $filepath,
            stream_get_meta_data($stream)['uri'] ?? null,
            'Stream URI should not be the same as the original test file path.',
        );
        $this->assertSame('php://temp/maxmemory:20971520', stream_get_meta_data($stream)['uri'] ?? null);
        unlink($filepath);

        // Test with one byte below the default memory threshold (20MB)
        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest').'.yaml';
        $this->assertSame(
            20 * 1024 * 1024 - 1,
            file_put_contents($filepath, str_repeat('a', 20 * 1024 * 1024 - 1)),
            'Test file should be exactly 20MB - 1 byte.',
        );
        $yaml = new YamlDataHolder(filepath: $filepath);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertNotSame(
            $filepath,
            stream_get_meta_data($stream)['uri'] ?? null,
            'Stream URI should not be the same as the original test file path.',
        );
        $this->assertSame('php://temp/maxmemory:20971520', stream_get_meta_data($stream)['uri'] ?? null);
        unlink($filepath);

        // Test with custom threshold
        $customThreshold = 10 * 1024 * 1024; // 10MB
        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest').'.yaml';
        $this->assertSame(
            $customThreshold,
            file_put_contents($filepath, str_repeat('a', $customThreshold)),
            'Test file should be exactly the custom threshold (10MB).',
        );
        $yaml = new YamlDataHolder(filepath: $filepath, memoryThreshold: $customThreshold);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertNotSame(
            $filepath,
            stream_get_meta_data($stream)['uri'] ?? null,
            'Stream URI should not be the same as the original test file path.',
        );
        $this->assertSame('php://temp/maxmemory:10485760', stream_get_meta_data($stream)['uri'] ?? null);
        unlink($filepath);
    }

    public function testYamlStringCreatesAStream(): void
    {
        $yamlString = <<<'YAML'
            foo: bar
            baz:
                - lorem
                - ipsum

            YAML;
        $yaml = new YamlDataHolder(yamlString: $yamlString);

        $reflection = new \ReflectionClass(YamlDataHolder::class);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertSame('php://temp/maxmemory:20971520', stream_get_meta_data($stream)['uri'] ?? null);
    }

    public function testErrorWhenOpeningTheTemporaryStreamFails(): void
    {
        FakeFileWrapper::setDefaultFailToOpen(true);
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', FakeFileWrapper::class);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Opening temporary stream failed. Please make sure PHP has write access to its configured temp dir.');

        try {
            new YamlDataHolder(yamlString: 'foo: bar');
        } finally {
            stream_wrapper_restore('php');
            FakeFileWrapper::resetDefaultOptions();
        }
    }

    public function testSeek(): void
    {
        $yamlString = <<<'YAML'
            foo: bar
            baz:
                - lorem
                - ipsum

            YAML;
        $yaml = new YamlDataHolder(yamlString: $yamlString);
        $reflection = new \ReflectionClass(YamlDataHolder::class);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertSame(0, ftell($stream), 'After initialization, stream should be at offset 0.');
        $yaml->seek(4);
        $this->assertSame(4, ftell($stream), 'Stream should be at offset 4 after seeking to 4.');
        $yaml->seek(6);
        $this->assertSame(6, ftell($stream), 'Stream should be at offset 6 after seeking to 6.');
        $yaml->seek(2, relative: true);
        $this->assertSame(8, ftell($stream), 'Stream should be at offset 8 after seeking 2 bytes forward.');
        $yaml->seek(-2, relative: true);
        $this->assertSame(6, ftell($stream), 'Stream should be at offset 6 after seeking 2 bytes backward.');
    }

    public function testInvalidSeekThrowsError(): void
    {
        $yamlString = <<<'YAML'
            foo: bar
            baz:
                - lorem
                - ipsum

            YAML;
        $yaml = new YamlDataHolder(yamlString: $yamlString);
        $this->expectException(SeekException::class);
        $this->expectExceptionMessage('Error while seeking yaml stream to offset -1.');
        $yaml->seek(-1);
    }

    public function testRead(): void
    {
        $yamlString = <<<'YAML'
            foo: bar
            baz:
                - lorem
                - ipsum

            YAML;

        $yaml = new YamlDataHolder(yamlString: $yamlString);
        $this->assertSame($yamlString, $yaml->read(\strlen($yamlString)));
    }

    public function testReadOfNoBytes(): void
    {
        $yamlString = <<<'YAML'
            foo: bar
            baz:
                - lorem
                - ipsum

            YAML;

        $yaml = new YamlDataHolder(yamlString: $yamlString);

        $this->assertSame('b', $yaml->seekAndRead(9, 1), 'Reading a single byte returns that byte.');
        $this->assertSame('', $yaml->seekAndRead(9, 0), 'Reading zero bytes returns the empty string.');
        $this->assertSame('baz:', $yaml->seekAndRead(9, 4), 'A read of no bytes leaves the stream usable.');
    }

    public function testReadWithNegativeLengthThrowsError(): void
    {
        $yamlString = <<<'YAML'
            foo: bar
            baz:
                - lorem
                - ipsum

            YAML;

        $yaml = new YamlDataHolder(yamlString: $yamlString);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Can\'t read less than 0 bytes. Given length was -1.');

        $yaml->seekAndRead(9, -1);
    }

    public function testFailedReadThrowsError(): void
    {
        $filepath = 'fakefile://test.yaml?size=30M&fail_to_read=true';
        $yaml = new YamlDataHolder(filepath: $filepath);
        $this->expectException(ReadException::class);
        $this->expectExceptionMessage('Error while reading 100 bytes from yaml stream.');
        $yaml->read(100);
    }

    public function testSeekAndRead(): void
    {
        $yamlString = <<<'YAML'
            foo: bar
            baz:
                - lorem
                - ipsum

            YAML;

        $yaml = new YamlDataHolder(yamlString: $yamlString);
        $this->assertSame('baz:', $yaml->seekAndRead(9, 4));
        $this->assertSame("baz:\n", $yaml->seekAndRead(9, 5));
        $this->assertSame('lorem', $yaml->seekAndRead(20, 5));
        $this->assertSame("ar\nba", $yaml->seekAndRead(6, 5));
    }

    public function testReadLine(): void
    {
        $yamlString = <<<'YAML'
            foo: bar
            baz:
                - lorem
                - ipsum

            YAML;

        $yaml = new YamlDataHolder(yamlString: $yamlString);
        $this->assertSame("foo: bar\n", $yaml->readLine());
        $this->assertSame("baz:\n", $yaml->readLine());
        $this->assertSame("    - lorem\n", $yaml->readLine());
        $this->assertSame("    - ipsum\n", $yaml->readLine());
        $this->assertFalse($yaml->readLine());
        $this->assertFalse($yaml->readLine());
    }
}
