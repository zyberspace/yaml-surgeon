<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Dumper;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\Tests\Support\InMemoryFileWrapper;

/**
 * @internal
 */
#[CoversClass(Dumper::class)]
#[CoversClass(DumperException::class)]
final class DumperTest extends TestCase
{
    #[DataProvider('provideForceRecreateCases')]
    public function testAsStringJoinsTheChunksOfTheNodeDumper(bool $forceRecreate): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($documents, $forceRecreate)
            ->willReturn(["foo: bar\n", "---\n", "baz: qux\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())
            ->method('getDumper')
            ->with($documents::class)
            ->willReturn($nodeDumper)
        ;

        $this->assertSame(
            "foo: bar\n---\nbaz: qux\n",
            new Dumper($nodeDumpers)->asString($documents, $forceRecreate),
            'The dumper should join the chunks the node dumper yields.',
        );
    }

    #[DataProvider('provideForceRecreateCases')]
    public function testWriteFileWritesTheChunksOfTheNodeDumper(bool $forceRecreate): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        $documents = $this->createStub(YamlDocumentCollection::class);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($documents, $forceRecreate)
            ->willReturn(["foo: bar\n", "---\n", "baz: qux\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())
            ->method('getDumper')
            ->with($documents::class)
            ->willReturn($nodeDumper)
        ;

        new Dumper($nodeDumpers)->writeFile($documents, $filename, $forceRecreate);

        $this->assertSame(
            "foo: bar\n---\nbaz: qux\n",
            file_get_contents($filename),
            'The file should hold the chunks the node dumper yields.',
        );

        unlink($filename);
    }

    /**
     * @return iterable<string, array{forceRecreate: bool}>
     */
    public static function provideForceRecreateCases(): iterable
    {
        yield 'copy unchanged nodes' => [
            'forceRecreate' => false,
        ];

        yield 'regenerate every node' => [
            'forceRecreate' => true,
        ];
    }

    public function testAsStringDoesNotRegenerateByDefault(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())->method('dump')->with($documents, false)->willReturn([]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->asString($documents);
    }

    public function testWriteFileDoesNotRegenerateByDefault(): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        $documents = $this->createStub(YamlDocumentCollection::class);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())->method('dump')->with($documents, false)->willReturn([]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile($documents, $filename);

        unlink($filename);
    }

    public function testWriteFileLeavesTheFileAsItWasWhenTheNodeDumperFails(): void
    {
        $directory = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($directory);
        mkdir($directory);
        file_put_contents($directory.'/config.yaml', "old: value\n");

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturnCallback(static function (): \Generator {
            yield "new: value\n";

            throw new \RuntimeException('Dumping failed.');
        });

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        try {
            new Dumper($nodeDumpers)->writeFile(
                $this->createStub(YamlDocumentCollection::class),
                $directory.'/config.yaml',
            );
            $this->fail('A failing node dumper should throw.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Dumping failed.', $exception->getMessage(), 'The exception should be passed on.');
            $this->assertSame(
                [$directory.'/config.yaml'],
                glob($directory.'/*'),
                'The temporary file should be removed.',
            );
            $this->assertStringEqualsFile(
                $directory.'/config.yaml',
                "old: value\n",
                'The file should be untouched.',
            );
        } finally {
            unlink($directory.'/config.yaml');
            rmdir($directory);
        }
    }

    public function testWriteFileReplacesTheFileAndLeavesNoTemporaryFileBehind(): void
    {
        $directory = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($directory);
        mkdir($directory);
        file_put_contents($directory.'/config.yaml', "old: value\n");

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["new: value\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile(
            $this->createStub(YamlDocumentCollection::class),
            $directory.'/config.yaml',
        );

        $this->assertSame(
            "new: value\n",
            file_get_contents($directory.'/config.yaml'),
            'The file should hold the dumped YAML.',
        );
        $this->assertSame(
            [$directory.'/config.yaml'],
            glob($directory.'/*'),
            'The temporary file should be gone after it replaced the file.',
        );

        unlink($directory.'/config.yaml');
        rmdir($directory);
    }

    public function testWriteFileCreatesAMissingFileWithTheDefaultPermissions(): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($filename);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["foo: bar\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile($this->createStub(YamlDocumentCollection::class), $filename);

        $this->assertSame("foo: bar\n", file_get_contents($filename), 'A missing file should be created.');
        $this->assertSame(
            0o666 & ~umask(),
            fileperms($filename) & 0o777,
            'A new file should get the permissions any new file gets.',
        );

        unlink($filename);
    }

    #[DataProvider('provideWriteFileKeepsThePermissionsCases')]
    public function testWriteFileKeepsThePermissions(int $permissions): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        chmod($filename, $permissions);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["foo: bar\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile($this->createStub(YamlDocumentCollection::class), $filename);

        clearstatcache();
        $this->assertSame(
            $permissions,
            fileperms($filename) & 0o7777,
            'The new file should get the permissions of the file it replaces.',
        );

        unlink($filename);
    }

    /**
     * @return iterable<string, array{permissions: int}>
     */
    public static function provideWriteFileKeepsThePermissionsCases(): iterable
    {
        yield 'only the owner may read and write' => [
            'permissions' => 0o600,
        ];

        yield 'everyone may read and execute' => [
            'permissions' => 0o755,
        ];
    }

    public function testWriteFileReplacesTheFileASymbolicLinkPointsTo(): void
    {
        $directory = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($directory);
        mkdir($directory);
        file_put_contents($directory.'/config.yaml', "old: value\n");
        symlink($directory.'/config.yaml', $directory.'/link.yaml');

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["new: value\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile(
            $this->createStub(YamlDocumentCollection::class),
            $directory.'/link.yaml',
        );

        $this->assertTrue(is_link($directory.'/link.yaml'), 'The symbolic link should stay in place.');
        $this->assertSame(
            "new: value\n",
            file_get_contents($directory.'/config.yaml'),
            'The file the symbolic link points to should hold the dumped YAML.',
        );

        unlink($directory.'/link.yaml');
        unlink($directory.'/config.yaml');
        rmdir($directory);
    }

    public function testWriteFileThrowsWhenTheTemporaryFileCanNotBeCreated(): void
    {
        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["foo: bar\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessageMatches(
            '#^Can not create temporary file "/missing/directory/config\.yaml\.[0-9a-f]{8}\.tmp"\.$#',
        );

        new Dumper($nodeDumpers)->writeFile(
            $this->createStub(YamlDocumentCollection::class),
            '/missing/directory/config.yaml',
        );
    }

    public function testWriteFileThrowsWhenThePermissionsCanNotBeCopied(): void
    {
        InMemoryFileWrapper::$files['memory://config.yaml'] = ['content' => "old: value\n", 'mode' => 0o100600];
        InMemoryFileWrapper::$failToChmod = true;
        stream_wrapper_register('memory', InMemoryFileWrapper::class);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["new: value\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        try {
            new Dumper($nodeDumpers)->writeFile(
                $this->createStub(YamlDocumentCollection::class),
                'memory://config.yaml',
            );
            $this->fail('A failed chmod() should throw.');
        } catch (DumperException $exception) {
            $this->assertMatchesRegularExpression(
                '#^Can not copy the permissions of "memory://config\.yaml" to temporary file '
                .'"memory://config\.yaml\.[0-9a-f]{8}\.tmp"\.$#',
                $exception->getMessage(),
                'The message should name the file and the temporary file.',
            );
            $this->assertSame(
                ['memory://config.yaml' => ['content' => "old: value\n", 'mode' => 0o100600]],
                InMemoryFileWrapper::$files,
                'The file should be untouched and the temporary file removed.',
            );
        } finally {
            stream_wrapper_unregister('memory');
            InMemoryFileWrapper::reset();
        }
    }

    public function testWriteFileThrowsWhenTheTemporaryFileCanNotBeWritten(): void
    {
        InMemoryFileWrapper::$files['memory://config.yaml'] = ['content' => "old: value\n", 'mode' => 0o100644];
        InMemoryFileWrapper::$failToWrite = true;
        stream_wrapper_register('memory', InMemoryFileWrapper::class);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["new: value\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        try {
            new Dumper($nodeDumpers)->writeFile(
                $this->createStub(YamlDocumentCollection::class),
                'memory://config.yaml',
            );
            $this->fail('A failed fwrite() should throw.');
        } catch (DumperException $exception) {
            $this->assertMatchesRegularExpression(
                '#^Can not write to temporary file "memory://config\.yaml\.[0-9a-f]{8}\.tmp"\.$#',
                $exception->getMessage(),
                'The message should name the temporary file.',
            );
            $this->assertSame(
                ['memory://config.yaml' => ['content' => "old: value\n", 'mode' => 0o100644]],
                InMemoryFileWrapper::$files,
                'The file should be untouched and the temporary file removed.',
            );
        } finally {
            stream_wrapper_unregister('memory');
            InMemoryFileWrapper::reset();
        }
    }

    public function testWriteFileThrowsWhenTheTemporaryFileCanNotBeMoved(): void
    {
        $directory = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($directory);
        mkdir($directory);
        mkdir($directory.'/config.yaml');

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["foo: bar\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        try {
            new Dumper($nodeDumpers)->writeFile(
                $this->createStub(YamlDocumentCollection::class),
                $directory.'/config.yaml',
            );
            $this->fail('A failed rename() should throw.');
        } catch (DumperException $exception) {
            $this->assertMatchesRegularExpression(
                '#^Can not move temporary file "(/.+/config\.yaml)\.[0-9a-f]{8}\.tmp" to "\1"\.$#',
                $exception->getMessage(),
                'The message should name the temporary file and the file.',
            );
            $this->assertSame(
                [$directory.'/config.yaml'],
                glob($directory.'/*'),
                'The temporary file should be removed.',
            );
            $this->assertDirectoryExists($directory.'/config.yaml', 'The target should be untouched.');
        } finally {
            rmdir($directory.'/config.yaml');
            rmdir($directory);
        }
    }
}
