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
        $this->expectExceptionMessageIs('Either yaml, filepath or stream must be provided');

        new YamlDataHolder();
    }

    public function testCreatingWithYamlStringAndFilepathThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Only one of yaml, filepath or stream must be provided');

        new YamlDataHolder(yamlString: 'foo: bar', filepath: 'test.yaml');
    }

    public function testCreatingWithYamlStringAndStreamThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Only one of yaml, filepath or stream must be provided');

        new YamlDataHolder(yamlString: 'foo: bar', stream: fopen('php://temp', 'r+'));
    }

    public function testCreatingWithFilepathAndStreamThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Only one of yaml, filepath or stream must be provided');

        new YamlDataHolder(filepath: 'test.yaml', stream: fopen('php://temp', 'r+'));
    }

    public function testCreatingWithInvalidStreamThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Stream must be a valid resource');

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
        $this->expectExceptionMessageIs('File "test.yaml" does not exist.');

        new YamlDataHolder(filepath: 'test.yaml');
    }

    public function testFilepathToADirectoryThrowsError(): void
    {
        $filepath = sys_get_temp_dir();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageIs(\sprintf('File "%s" does not exist.', $filepath));

        new YamlDataHolder(filepath: $filepath);
    }

    public function testNotReadableFilepathWithBigFileThrowsError(): void
    {
        $filepath = 'fakefile://test.yaml?size=30M&fail_to_open=true';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageIs(\sprintf('Can not open file %s for reading.', $filepath));

        new YamlDataHolder(filepath: $filepath, memoryThreshold: 0);
    }

    public function testNotReadableFilepathWithSmallFileThrowsError(): void
    {
        $filepath = 'fakefile://test.yaml?size=3K&fail_to_open=true';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageIs(\sprintf('Can not read file %s.', $filepath));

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

    public function testAMemoryThresholdOfMinusOneNeverSwitchesToATemporaryFile(): void
    {
        $reflection = new \ReflectionClass(YamlDataHolder::class);

        $yaml = new YamlDataHolder(yamlString: "foo: bar\n", memoryThreshold: -1);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertSame(
            'php://memory',
            stream_get_meta_data($stream)['uri'] ?? null,
            'A yaml string should be held in a stream that never switches to a temporary file.',
        );
        $this->assertSame("foo: bar\n", $yaml->read(9), 'The yaml string should be readable from memory.');

        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest').'.yaml';
        file_put_contents($filepath, "foo: bar\n");
        $yaml = new YamlDataHolder(filepath: $filepath, memoryThreshold: -1);
        $stream = $reflection->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertSame(
            'php://memory',
            stream_get_meta_data($stream)['uri'] ?? null,
            'A file should be read into a stream that never switches to a temporary file.',
        );
        $this->assertSame("foo: bar\n", $yaml->read(9), 'The file contents should be readable from memory.');
        unlink($filepath);
    }

    public function testABigFileIsStillReadIntoMemoryWhenTheMemoryThresholdIsMinusOne(): void
    {
        $filepath = 'fakefile://test.yaml?size=30M';
        $yaml = new YamlDataHolder(filepath: $filepath, memoryThreshold: -1);

        $stream = new \ReflectionClass(YamlDataHolder::class)->getProperty('stream')->getValue($yaml);
        $this->assertIsResource($stream);
        $this->assertSame(
            'php://memory',
            stream_get_meta_data($stream)['uri'] ?? null,
            'A memory threshold of -1 should read a file into memory no matter how big it is.',
        );
    }

    public function testErrorWhenOpeningTheTemporaryStreamFails(): void
    {
        FakeFileWrapper::setDefaultFailToOpen(true);
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', FakeFileWrapper::class);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageIs(
            'Opening temporary stream failed. Please make sure PHP has write access to its configured temp dir.',
        );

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
        $this->expectExceptionMessageIs('Error while seeking yaml stream to offset -1.');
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
        $this->expectExceptionMessageIs('Can\'t read less than 0 bytes. Given length was -1.');

        $yaml->seekAndRead(9, -1);
    }

    public function testFailedReadThrowsError(): void
    {
        $filepath = 'fakefile://test.yaml?size=30M&fail_to_read=true';
        $yaml = new YamlDataHolder(filepath: $filepath);
        $this->expectException(ReadException::class);
        $this->expectExceptionMessageIs('Error while reading 100 bytes from yaml stream.');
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

    public function testReadLineStopsAtTheMaxLength(): void
    {
        $yamlString = <<<'YAML'
            foo: bar
            baz:

            YAML;

        $yaml = new YamlDataHolder(yamlString: $yamlString);
        $this->assertSame('foo', $yaml->readLine(3), 'The read should stop after the max length.');
        $this->assertSame(": bar\n", $yaml->readLine(100), 'A max length past the line break should stop at it.');
        $this->assertFalse($yaml->readLine(0), 'A max length of 0 should read nothing.');
        $this->assertSame("baz:\n", $yaml->readLine(5), 'A max length that ends at the line break should read it.');
    }

    public function testReadLineThrowsOnANegativeMaxLength(): void
    {
        $yaml = new YamlDataHolder(yamlString: "foo: bar\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Can\'t read less than 0 bytes. Given max length was -1.');

        $yaml->readLine(-1);
    }

    public function testBigFilesAreLockedWithASharedLock(): void
    {
        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest');
        file_put_contents($filepath, "foo: bar\n");
        $yaml = new YamlDataHolder(filepath: $filepath, memoryThreshold: 0, lockWaitTimeout: 100);
        $otherHandle = fopen($filepath, 'r');
        $this->assertIsResource($otherHandle, 'The test needs a second handle on the file.');

        $this->assertFalse(
            flock($otherHandle, LOCK_EX | LOCK_NB),
            'A file read from the filesystem can not be locked exclusively by someone else.',
        );
        $this->assertTrue(
            flock($otherHandle, LOCK_SH | LOCK_NB),
            'A file read from the filesystem can still be locked with another shared lock.',
        );
        $this->assertSame("foo: bar\n", $yaml->read(9), 'The locked file can be read from.');

        fclose($otherHandle);
        unlink($filepath);
    }

    public function testSmallFilesReadIntoMemoryAreNotLocked(): void
    {
        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest');
        file_put_contents($filepath, "foo: bar\n");
        $yaml = new YamlDataHolder(filepath: $filepath);
        $otherHandle = fopen($filepath, 'r');
        $this->assertIsResource($otherHandle, 'The test needs a second handle on the file.');

        $this->assertTrue(
            flock($otherHandle, LOCK_EX | LOCK_NB),
            'A file that was read into memory is not locked.',
        );
        $this->assertSame("foo: bar\n", $yaml->read(9), 'The file was read into memory.');

        fclose($otherHandle);
        unlink($filepath);
    }

    public function testAnExclusivelyLockedFileThrowsWhenNotWaitingForTheLock(): void
    {
        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest');
        file_put_contents($filepath, "foo: bar\n");
        $otherHandle = fopen($filepath, 'r');
        $this->assertIsResource($otherHandle, 'The test needs a second handle on the file.');
        $this->assertTrue(flock($otherHandle, LOCK_EX), 'The test needs an exclusive lock on the file.');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageIs(\sprintf('Can not lock file %s for reading.', $filepath));

        try {
            new YamlDataHolder(filepath: $filepath, memoryThreshold: 0, lockWaitTimeout: 0);
        } finally {
            fclose($otherHandle);
            unlink($filepath);
        }
    }

    public function testTheLockIsRetriedUntilTheWaitTimeoutIsReached(): void
    {
        FakeFileWrapper::$lockAttempts = 0;
        $filepath = 'fakefile://test.yaml?size=30M&fail_to_lock=true';
        $exception = null;

        $start = microtime(true);

        try {
            new YamlDataHolder(filepath: $filepath, lockWaitTimeout: 200);
        } catch (\RuntimeException $caught) {
            $exception = $caught;
        }

        $elapsed = microtime(true) - $start;

        $this->assertNotNull($exception, 'A file that can not be locked should throw.');
        $this->assertSame(
            \sprintf('Can not lock file %s for reading.', $filepath),
            $exception->getMessage(),
            'The exception should name the file that could not be locked.',
        );
        $this->assertGreaterThanOrEqual(0.2, $elapsed, 'The lock should be waited for until the timeout is reached.');
        $this->assertGreaterThan(1, FakeFileWrapper::$lockAttempts, 'Acquiring the lock should be retried.');
        $this->assertLessThan(
            2000,
            FakeFileWrapper::$lockAttempts,
            'Retries should be spread over the wait time instead of looping as fast as possible.',
        );
    }

    public function testReleaseFileLock(): void
    {
        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest');
        file_put_contents($filepath, "foo: bar\n");
        $yaml = new YamlDataHolder(filepath: $filepath, memoryThreshold: 0, lockWaitTimeout: 100);
        $otherHandle = fopen($filepath, 'r');
        $this->assertIsResource($otherHandle, 'The test needs a second handle on the file.');

        $this->assertTrue($yaml->releaseFileLock(), 'Releasing a held file lock reports the release.');

        $this->assertTrue(
            flock($otherHandle, LOCK_EX | LOCK_NB),
            'A released file can be locked exclusively by someone else.',
        );
        $this->assertSame("foo: bar\n", $yaml->read(9), 'An unlocked file can still be read from.');
        $this->assertTrue($yaml->releaseFileLock(), 'Releasing the lock twice does nothing.');

        fclose($otherHandle);
        unlink($filepath);
    }

    public function testDestructingTheDataHolderReleasesTheFileLock(): void
    {
        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest');
        file_put_contents($filepath, "foo: bar\n");
        $yaml = new YamlDataHolder(filepath: $filepath, memoryThreshold: 0, lockWaitTimeout: 100);
        $otherHandle = fopen($filepath, 'r');
        $this->assertIsResource($otherHandle, 'The test needs a second handle on the file.');
        $this->assertFalse(flock($otherHandle, LOCK_EX | LOCK_NB), 'The file should be locked while parsing.');

        unset($yaml);

        $this->assertTrue(
            flock($otherHandle, LOCK_EX | LOCK_NB),
            'The file lock should be released with the data holder.',
        );

        fclose($otherHandle);
        unlink($filepath);
    }

    public function testReleasingTheFileLockLeavesACallerProvidedStreamAlone(): void
    {
        $filepath = tempnam(sys_get_temp_dir(), 'YamlDataHolderTest');
        file_put_contents($filepath, "foo: bar\n");
        $stream = fopen($filepath, 'r');
        $this->assertIsResource($stream, 'The test needs a handle on the file.');
        $this->assertTrue(flock($stream, LOCK_EX), 'The test needs an exclusive lock on the file.');
        $yaml = new YamlDataHolder(stream: $stream);
        $otherHandle = fopen($filepath, 'r');
        $this->assertIsResource($otherHandle, 'The test needs a second handle on the file.');

        $this->assertTrue(
            $yaml->releaseFileLock(),
            'A data holder given a stream holds no file lock of its own to release.',
        );
        $this->assertFalse(
            flock($otherHandle, LOCK_SH | LOCK_NB),
            'A lock on a stream the data holder did not open should be left alone.',
        );

        fclose($otherHandle);
        fclose($stream);
        unlink($filepath);
    }

    public function testReleasingTheFileLockOfAYamlStringDoesNothing(): void
    {
        $yaml = new YamlDataHolder(yamlString: "foo: bar\n");

        $this->assertTrue($yaml->releaseFileLock(), 'A yaml string holds no file lock to release.');
        $this->assertSame("foo: bar\n", $yaml->read(9), 'An unlocked yaml string can still be read from.');
    }
}
