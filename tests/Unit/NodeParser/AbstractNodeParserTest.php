<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\PossibleAnchorsInterface;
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
#[UsesClass(Anchor::class)]
#[UsesClass(YamlNode::class)]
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
        $parser = $reflection->getMethod('findParserForYaml')->invoke($incompleteParser, $testYaml, false);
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
            ->invoke($incompleteParser, $testYaml, false)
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
            $reflection->getMethod('findParserForYaml')->invoke($incompleteParser, $testYaml, false);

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

    public function testCreateLazyYamlNodeCutsAnAnchorOffTheRegionAndPresetsIt(): void
    {
        // A region that begins in the middle of the YAML, the way the value of a key does
        $testYaml = $this->createYaml('x:   &base bar')->newFromSelf(2, 12);
        $node = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(
                static fn (YamlReference $yaml): bool => (string) $yaml === 'bar' && $yaml->length === 3,
            ))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $testYaml,
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
        );

        $anchor = $lazyNode->anchor;
        $this->assertTrue(
            new \ReflectionClass($lazyNode)->isUninitializedLazyObject($lazyNode),
            'Reading the anchor of a node must not parse it, or the lookup it serves would parse everything.',
        );
        $this->assertInstanceOf(Anchor::class, $anchor, 'The node should carry the anchor that was cut off it.');
        $this->assertSame('base', $anchor->name, 'The anchor should carry the name that was written.');
        $this->assertSame(' ', $anchor->whitespaceAfter, 'It should carry the whitespace behind it.');
        $this->assertSame(5, $anchor->start, 'It should carry the offset the "&" sits at, indentation included.');

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame('base', $node->anchor?->name, 'The anchor survives the node being parsed.');
        $this->assertFalse($node->wasChanged, 'Taking the anchor of a freshly parsed node does not change it.');
    }

    public function testCreateLazyYamlNodeKeepsAnUnboundedRegionUnbounded(): void
    {
        $node = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(static fn (YamlReference $yaml): bool => $yaml->length === null))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('&base bar'),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    public function testCreateLazyYamlNodeLeavesAnAnchorAloneWithoutTheOption(): void
    {
        $testYaml = $this->createYaml('&base bar', setLength: true);
        $node = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(static fn (YamlReference $yaml): bool => (string) $yaml === '&base bar'))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $testYaml,
            $nodeParser,
            $this->createStub(YamlNode::class),
        );

        $this->assertNull(
            $lazyNode->anchor,
            'A region that no node opens keeps its "&": `k:` with `&x a: 1` below it is the key "&x a" in Symfony.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    #[DataProvider('provideCreateLazyYamlNodeMovesTheFirstLineColumnBehindTheAnchorCases')]
    public function testCreateLazyYamlNodeMovesTheFirstLineColumnBehindTheAnchor(
        string $yaml,
        int $regionStart,
        int $firstLineColumn,
        int $expectedColumn,
    ): void {
        $node = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                $this->callback(static fn (array $options): bool => $options[
                    AbstractNodeParser::OPTION_FIRST_LINE_COLUMN
                ] === $expectedColumn),
            )
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml($yaml)->newFromSelf($regionStart, \strlen($yaml) - $regionStart),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_FIRST_LINE_COLUMN => $firstLineColumn,
            ],
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     regionStart: int,
     *     firstLineColumn: int,
     *     expectedColumn: int
     * }>
     */
    public static function provideCreateLazyYamlNodeMovesTheFirstLineColumnBehindTheAnchorCases(): iterable
    {
        yield 'the node begins behind the anchor on the same line' => [
            // A region beginning in the middle of the YAML, so that the shift is measured and not just the offset
            'yaml' => 'x: &base bar',
            'regionStart' => 3,
            'firstLineColumn' => 3,
            'expectedColumn' => 9,
        ];

        yield 'the node begins on the next line and therefore at its start' => [
            'yaml' => <<<'YAML'
                &base
                  bar
                YAML,
            'regionStart' => 0,
            'firstLineColumn' => 5,
            'expectedColumn' => 0,
        ];
    }

    public function testCreateLazyYamlNodePresetsThePossibleAnchorsOfABranchingNode(): void
    {
        $node = new class([], null) extends YamlNode implements PossibleAnchorsInterface {
            /**
             * @var string[]
             */
            public array $possibleAnchors = [];

            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->method('parse')->willReturn($node);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('bar', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base', 'other']],
        );

        $this->assertInstanceOf(PossibleAnchorsInterface::class, $lazyNode);
        $possibleAnchors = $lazyNode->possibleAnchors;
        $this->assertTrue(
            new \ReflectionClass($lazyNode)->isUninitializedLazyObject($lazyNode),
            'Reading the candidate list of a branch must not parse it, or the pruning would buy nothing.',
        );
        $this->assertSame(['base', 'other'], $possibleAnchors, 'The candidate list should be the one passed in.');

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame(
            ['base', 'other'],
            $node->possibleAnchors,
            'The candidate list survives the node being parsed.',
        );
    }

    public function testCreateLazyYamlNodeThrowsOnAPossibleAnchorsOptionOfTheWrongType(): void
    {
        $node = $this->createStub(YamlNode::class);
        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Option "resolvedPossibleAnchors" has to be an array of strings, int given.');

        $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('bar', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base', 2]],
        );
    }

    public function testCreateLazyYamlNodeThrowsOnAPossibleAnchorsOptionThatIsNoArray(): void
    {
        $node = $this->createStub(YamlNode::class);
        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Option "resolvedPossibleAnchors" has to be an array of strings, string given.');

        $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('bar', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => 'base'],
        );
    }

    #[DataProvider('provideCreateLazyYamlNodeReadsNoAnchorCases')]
    public function testCreateLazyYamlNodeReadsNoAnchor(string $yaml, string $expectedParseYaml): void
    {
        $node = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(
                static fn (YamlReference $parsed): bool => (string) $parsed === $expectedParseYaml,
            ))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml($yaml, setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
        );

        $this->assertNull($lazyNode->anchor, 'Nothing that is no anchor name should be read as one.');

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    /**
     * @return iterable<string, array{yaml: string, expectedParseYaml: string}>
     */
    public static function provideCreateLazyYamlNodeReadsNoAnchorCases(): iterable
    {
        yield 'a lone indicator names nothing' => ['yaml' => '&', 'expectedParseYaml' => '&'];

        yield 'a flow indicator behind it names nothing' => ['yaml' => '&,base', 'expectedParseYaml' => '&,base'];

        yield 'the indicator has to open the region' => ['yaml' => 'x &base', 'expectedParseYaml' => 'x &base'];
    }

    public function testFindParserForYamlDetectsThroughAnAnchor(): void
    {
        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('supports')
            ->with($this->callback(static fn (YamlReference $yaml): bool => (string) $yaml === '[1, 2]'))
            ->willReturn(true)
        ;
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$nodeParser]));

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $found = new \ReflectionClass($incompleteParser)->getMethod('findParserForYaml')
            ->invoke($incompleteParser, $this->createYaml('&base [1, 2]', setLength: true), true)
        ;

        $this->assertSame(
            $nodeParser,
            $found,
            'Detection has to see through an anchor, or `a: &x [1, 2]` would stay a plain scalar.',
        );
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
