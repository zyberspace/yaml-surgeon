<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeParser\AbstractNodeParser;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(AbstractNodeParser::class)]
#[UsesClass(Comment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class AbstractNodeParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testCreateLazyYamlNodeReturnsLazyNode(): void
    {
        $testYaml = $this->createYaml('foo: bar', setLength: true);

        $node = $this->createStub(YamlNode::class);
        $parentNode = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('supports')->with($testYaml)->willReturn(true);
        $nodeParser->expects($this->once())->method('willReturn')->willReturn($node::class);

        $nodeParserCollection = $this->createNodeParserCollectionMock([$nodeParser]);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        // Set available node parsers
        $reflection = new \ReflectionClass($incompleteParser);
        $incompleteParser->setNodeParsers($nodeParserCollection);
        $this->assertSame($nodeParserCollection, $reflection->getProperty('nodeParsers')->getValue($incompleteParser));

        // `createLazyYamlNode` should be protected
        $this->assertFalse(
            $reflection->getMethod('createLazyYamlNode')->isPublic(),
            'createLazyYamlNode should not be public',
        );
        $this->assertTrue(
            $reflection->getMethod('createLazyYamlNode')->isProtected(),
            'createLazyYamlNode should be protected',
        );
        $this->assertFalse(
            $reflection->getMethod('createLazyYamlNode')->isPrivate(),
            'createLazyYamlNode should not be private',
        );

        // Check that createLazyYamlNode returns an array with the lazy node and a callable (the setParent function)
        $createLazyReturnsValues = $reflection->getMethod('createLazyYamlNode')->invoke($incompleteParser, $testYaml);
        $this->assertIsArray($createLazyReturnsValues, 'createLazyYamlNode should return an array');
        $this->assertCount(2, $createLazyReturnsValues, 'createLazyYamlNode should return an array with 2 elements');

        $lazyNode = $createLazyReturnsValues[0];
        $setParent = $createLazyReturnsValues[1];

        // Check that lazy node is an instance of the expected class and not initialized yet
        $this->assertInstanceOf($node::class, $lazyNode);
        $lazyNodeReflection = new \ReflectionClass($lazyNode);
        $this->assertTrue(
            $lazyNodeReflection->isUninitializedLazyObject($lazyNode),
            'createLazyYamlNode should return an uninitialized lazy object',
        );

        // Check that passed yaml reference is set and node is marked as not changed
        $this->assertSame($testYaml, $lazyNode->yaml, 'Lazy node should have the passed yaml reference set');
        $this->assertFalse($lazyNode->wasChanged, 'Created lazy node should not be marked as changed');

        // Check that set parent is a callable and actually sets the parent
        $this->assertIsCallable($setParent, 'createLazyYamlNode should return a callable to set the parent');
        $setParent($parentNode);
        $this->assertSame($parentNode, $lazyNode->parent, 'setParent should set the parent of the lazy node');
        $this->assertTrue(
            $lazyNodeReflection->isUninitializedLazyObject($lazyNode),
            'Lazy node should still be uninitialized after setting the parent',
        );
    }

    public function testCreateLazyYamlNodePassesParserOptionsOnToTheParser(): void
    {
        $testYaml = $this->createStub(YamlReference::class);
        $node = $this->createStub(YamlNode::class);
        $parentNode = $this->createStub(YamlNode::class);
        $options = ['documentHeader' => "---\n"];

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($testYaml, $parentNode, $options)
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode($incompleteParser, $testYaml, $nodeParser, $parentNode, $options);

        // Initializing the node is when the options reach the parser
        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    public function testCreateLazyYamlNodeDefaultsToNoParserOptions(): void
    {
        $testYaml = $this->createStub(YamlReference::class);
        $node = $this->createStub(YamlNode::class);
        $parentNode = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($testYaml, $parentNode, [])
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode($incompleteParser, $testYaml, $nodeParser, $parentNode);

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    public function testFindParserForYaml(): void
    {
        $testYaml = $this->createYaml('foo: bar', setLength: true);

        $nodeParserNotSupport = $this->createMock(NodeParserInterface::class);
        $nodeParserNotSupport->expects($this->once())->method('supports')->with($testYaml)->willReturn(false);
        $nodeParserSupported = $this->createMock(NodeParserInterface::class);
        $nodeParserSupported->expects($this->once())->method('supports')->with($testYaml)->willReturn(true);
        $nodeParserNotCalledAnymore = $this->createMock(NodeParserInterface::class);
        $nodeParserNotCalledAnymore->expects($this->never())->method('supports');

        $nodeParserCollection = $this->createNodeParserCollectionMock([
            $nodeParserNotSupport,
            $nodeParserSupported,
            $nodeParserNotCalledAnymore,
        ]);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        // Set available node parsers
        $reflection = new \ReflectionClass($incompleteParser);
        $incompleteParser->setNodeParsers($nodeParserCollection);
        $this->assertSame($nodeParserCollection, $reflection->getProperty('nodeParsers')->getValue($incompleteParser));

        // `findParserForYaml` should be protected
        $this->assertFalse(
            $reflection->getMethod('findParserForYaml')->isPublic(),
            'findParserForYaml should not be public',
        );
        $this->assertTrue(
            $reflection->getMethod('findParserForYaml')->isProtected(),
            'findParserForYaml should be protected',
        );
        $this->assertFalse(
            $reflection->getMethod('findParserForYaml')->isPrivate(),
            'findParserForYaml should not be private',
        );

        // Check if the correct parser is returned
        $parser = $reflection->getMethod('findParserForYaml')->invoke($incompleteParser, $testYaml);
        $this->assertSame($nodeParserSupported, $parser);
    }

    public function testFindParserForYamlDetectsOnTheFirstContentLineWithoutItsTrailingComment(): void
    {
        $testYaml = $this->createYaml(<<<'YAML'
            # lead
            foo: bar # trailing

            YAML, setLength: true);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('supports')->willReturnCallback(
            function (YamlReference $yaml): bool {
                $this->assertSame(
                    'foo: bar',
                    (string) $yaml,
                    'Detection should see the first content line without its trailing comment.',
                );

                return true;
            }
        );

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($this->createNodeParserCollectionMock([$nodeParser]));

        $parser = new \ReflectionClass($incompleteParser)->getMethod('findParserForYaml')
            ->invoke($incompleteParser, $testYaml)
        ;
        $this->assertSame($nodeParser, $parser, 'The parser accepting the stripped line should be returned.');
    }

    public function testFindParserForYamlThrowsParserException(): void
    {
        $testYaml = $this->createYaml(<<<'YAML'
            # lead
            foo: bar # trailing

            YAML, setLength: true);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('No parser found for the given YAML:');

        try {
            $reflection = new \ReflectionClass($incompleteParser);
            $reflection->getMethod('findParserForYaml')->invoke($incompleteParser, $testYaml);

            // We check that the exception is thrown via the expectException() call above
            // @phpstan-ignore catch.neverThrown
        } catch (ParserException $e) {
            $this->assertSame(
                $testYaml,
                $e->yaml,
                'ParserException should contain the whole passed yaml reference, not the stripped one',
            );

            throw $e;
        }
    }

    /**
     * Calls the protected `createLazyYamlNode()` and returns the lazy node with its parent already set.
     *
     * @param NodeParserInterface<YamlNode<mixed>> $nodeParser
     * @param YamlNode<mixed>                      $parentNode
     * @param array<string, mixed>                 $parserOptions
     *
     * @return YamlNode<mixed>
     */
    private function createLazyYamlNode(
        AbstractNodeParser $parser,
        YamlReference $yaml,
        NodeParserInterface $nodeParser,
        YamlNode $parentNode,
        array $parserOptions = [],
    ): YamlNode {
        $returnValues = new \ReflectionClass($parser)->getMethod('createLazyYamlNode')
            ->invoke($parser, $yaml, $nodeParser, $parserOptions)
        ;

        $this->assertIsArray($returnValues);
        $this->assertCount(2, $returnValues);

        [$lazyNode, $setParent] = $returnValues;
        $this->assertInstanceOf(YamlNode::class, $lazyNode);
        $this->assertIsCallable($setParent);

        $setParent($parentNode);

        return $lazyNode;
    }

    /**
     * @param NodeParserInterface<YamlNode<mixed>>[] $nodeParsers
     */
    private function createNodeParserCollectionMock(array $nodeParsers): NodeParserCollection
    {
        $nodeParserCollection = $this->createMock(NodeParserCollection::class);
        $nodeParserCollection->expects($this->once())->method('getIterator')
            ->willReturn(new \ArrayIterator($nodeParsers))
        ;

        return $nodeParserCollection;
    }
}
