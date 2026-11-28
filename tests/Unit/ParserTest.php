<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\Parser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(Parser::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class ParserTest extends TestCase
{
    public function testParseFileCreatesYamlDocumentCollection(): void
    {
        $testYamlFile = tempnam(sys_get_temp_dir(), 'test').'.yaml';
        file_put_contents($testYamlFile, "foo: bar\n");

        $documents = $this->createStub(YamlDocumentCollection::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('parse')->willReturn($documents);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())
            ->method('getParser')
            ->with(YamlDocumentCollection::class)
            ->willReturn($nodeParser)
        ;

        $parser = new Parser($nodeParsers);
        $result = $parser->parseFile($testYamlFile);

        $this->assertSame($documents, $result);

        unlink($testYamlFile);
    }

    public function testParseStringCreatesYamlDocumentCollection(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('parse')->willReturn($documents);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())
            ->method('getParser')
            ->with(YamlDocumentCollection::class)
            ->willReturn($nodeParser)
        ;

        $parser = new Parser($nodeParsers);
        $result = $parser->parseString("foo: bar\n");

        $this->assertSame($documents, $result);
    }

    public function testParseStringThrowsErrorIfYamlDocumentCollectionParserDoesNotReturnYamlDocumentCollection(): void
    {
        $notACollection = $this->createStub(YamlString::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('parse')->willReturn($notACollection);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())
            ->method('getParser')
            ->with(YamlDocumentCollection::class)
            ->willReturn($nodeParser)
        ;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageIs(\sprintf(
            'The parser %s returned a %s instead of a YamlDocumentCollection.',
            $nodeParser::class,
            $notACollection::class,
        ));

        $parser = new Parser($nodeParsers);
        $parser->parseString("foo: bar\n");
    }

    public function testParseFileForwardsTheMemoryThreshold(): void
    {
        $testYamlFile = tempnam(sys_get_temp_dir(), 'test').'.yaml';
        file_put_contents($testYamlFile, "foo: bar\n");

        $documents = $this->createStub(YamlDocumentCollection::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('parse')->willReturnCallback(
            function (YamlReference $yaml) use ($documents, $testYamlFile): YamlDocumentCollection {
                $this->assertSame(
                    $testYamlFile,
                    $this->readStreamUri($yaml),
                    'A memory threshold of 0 should read even a small file directly from the filesystem.',
                );

                return $documents;
            },
        );

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())
            ->method('getParser')
            ->with(YamlDocumentCollection::class)
            ->willReturn($nodeParser)
        ;

        new Parser($nodeParsers)->parseFile($testYamlFile, memoryThreshold: 0);

        unlink($testYamlFile);
    }

    public function testParseFileForwardsTheLockWaitTimeout(): void
    {
        $testYamlFile = tempnam(sys_get_temp_dir(), 'test').'.yaml';
        file_put_contents($testYamlFile, "foo: bar\n");
        $otherHandle = fopen($testYamlFile, 'r');
        $this->assertIsResource($otherHandle, 'The test needs a second handle on the file.');
        $this->assertTrue(flock($otherHandle, LOCK_EX), 'The test needs an exclusive lock on the file.');

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->never())->method('getParser');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageIs(\sprintf('Can not lock file %s for reading.', $testYamlFile));

        try {
            new Parser($nodeParsers)->parseFile($testYamlFile, memoryThreshold: 0, lockWaitTimeout: 0);
        } finally {
            fclose($otherHandle);
            unlink($testYamlFile);
        }
    }

    public function testParseStringForwardsTheMemoryThreshold(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('parse')->willReturnCallback(
            function (YamlReference $yaml) use ($documents): YamlDocumentCollection {
                $this->assertSame(
                    'php://temp/maxmemory:4',
                    $this->readStreamUri($yaml),
                    'The given memory threshold should be the one the temporary stream switches to a file at.',
                );

                return $documents;
            },
        );

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())
            ->method('getParser')
            ->with(YamlDocumentCollection::class)
            ->willReturn($nodeParser)
        ;

        new Parser($nodeParsers)->parseString("foo: bar\n", memoryThreshold: 4);
    }

    public function testParseStringKeepsTheYamlInMemoryWhenTheMemoryThresholdIsMinusOne(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('parse')->willReturnCallback(
            function (YamlReference $yaml) use ($documents): YamlDocumentCollection {
                $this->assertSame(
                    'php://memory',
                    $this->readStreamUri($yaml),
                    'A memory threshold of -1 should open a stream that never switches to a temporary file.',
                );

                return $documents;
            },
        );

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())
            ->method('getParser')
            ->with(YamlDocumentCollection::class)
            ->willReturn($nodeParser)
        ;

        new Parser($nodeParsers)->parseString("foo: bar\n", memoryThreshold: -1);
    }

    public function testDoParseIsProtected(): void
    {
        $reflection = new \ReflectionClass(Parser::class);
        $method = $reflection->getMethod('doParse');

        $this->assertFalse($method->isPublic());
        $this->assertTrue($method->isProtected());
        $this->assertFalse($method->isPrivate());
    }

    private function readStreamUri(YamlReference $yaml): string
    {
        $dataHolder = new \ReflectionObject($yaml)->getProperty('yaml')->getValue($yaml);
        $this->assertInstanceOf(YamlDataHolder::class, $dataHolder);

        $stream = new \ReflectionObject($dataHolder)->getProperty('stream')->getValue($dataHolder);
        $this->assertIsResource($stream);

        $uri = stream_get_meta_data($stream)['uri'] ?? null;
        $this->assertIsString($uri);

        return $uri;
    }
}
