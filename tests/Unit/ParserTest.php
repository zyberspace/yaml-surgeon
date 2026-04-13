<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlDocument;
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
    public function testParseFileCreatesYamlDocument(): void
    {
        $testYamlFile = tempnam(sys_get_temp_dir(), 'test').'.yaml';
        file_put_contents($testYamlFile, "foo: bar\n");

        $document = $this->createStub(YamlDocument::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('parse')->willReturn($document);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->with(YamlDocument::class)->willReturn($nodeParser);

        $parser = new Parser($nodeParsers);
        $result = $parser->parseFile($testYamlFile);

        $this->assertSame($document, $result);

        unlink($testYamlFile);
    }

    public function testParseStringCreatesYamlDocument(): void
    {
        $document = $this->createStub(YamlDocument::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('parse')->willReturn($document);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->with(YamlDocument::class)->willReturn($nodeParser);

        $parser = new Parser($nodeParsers);
        $result = $parser->parse("foo: bar\n");

        $this->assertSame($document, $result);
    }

    public function testParseThrowsErrorIfYamlDocumentParserDoesNotReturnYamlDocument(): void
    {
        $notDocument = $this->createStub(YamlString::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('parse')->willReturn($notDocument);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->with(YamlDocument::class)->willReturn($nodeParser);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('YamlDocument parser did not return a YamlDocument');

        $parser = new Parser($nodeParsers);
        $parser->parse("foo: bar\n");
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
