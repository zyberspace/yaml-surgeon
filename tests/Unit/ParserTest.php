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
        $this->expectExceptionMessage('YamlDocumentCollection parser did not return a YamlDocumentCollection');

        $parser = new Parser($nodeParsers);
        $parser->parseString("foo: bar\n");
    }

    public function testDoParseIsProtected(): void
    {
        $reflection = new \ReflectionClass(Parser::class);
        $method = $reflection->getMethod('doParse');

        $this->assertFalse($method->isPublic());
        $this->assertTrue($method->isProtected());
        $this->assertFalse($method->isPrivate());
    }
}
