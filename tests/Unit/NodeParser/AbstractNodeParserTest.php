<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\PossibleAnchorsInterface;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\AbstractNodeParser;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlMappingParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(AbstractNodeParser::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(Tag::class)]
#[UsesClass(YamlNode::class)]
#[UsesClass(YamlNull::class)]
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
        $this->assertSame(
            $parentNode,
            $lazyNode->originalParent,
            'setParent should set the original parent of the lazy node as well',
        );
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

    public function testCreateLazyYamlNodeParsesANodeMovedBeforeItWasReadBelowItsOriginalParent(): void
    {
        $testYaml = $this->createStub(YamlReference::class);
        $node = $this->createStub(YamlNode::class);
        $originalParent = $this->createStub(YamlNode::class);
        $newParent = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->expects($this->once())->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($testYaml, $originalParent, [])
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode($incompleteParser, $testYaml, $nodeParser, $originalParent);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($lazyNode, $newParent);

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame($newParent, $lazyNode->parent, 'The node should keep the parent it was moved below.');
    }

    public function testCreateLazyYamlNodeKeepsAnEditMadeBeforeTheNodeWasRead(): void
    {
        $node = new YamlNull();
        $anchor = new Anchor('edited');
        $tag = new Tag('!edited');
        $lineComment = $this->createStub(LineComment::class);
        $trailingComment = $this->createStub(TrailingComment::class);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->method('parse')->willReturn($node);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('&x !x foo'),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
                AbstractNodeParser::OPTION_LINE_COMMENT => $this->createStub(LineComment::class),
                AbstractNodeParser::OPTION_TRAILING_COMMENT => $this->createStub(TrailingComment::class),
            ],
        );
        $reflection = new \ReflectionClass($lazyNode);
        $reflection->getProperty('anchor')->setRawValueWithoutLazyInitialization($lazyNode, $anchor);
        $reflection->getProperty('tag')->setRawValueWithoutLazyInitialization($lazyNode, $tag);
        $reflection->getProperty('lineComment')->setRawValueWithoutLazyInitialization($lazyNode, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValueWithoutLazyInitialization($lazyNode, $trailingComment);
        $reflection->getProperty('wasChanged')->setRawValueWithoutLazyInitialization($lazyNode, true);

        $reflection->initializeLazyObject($lazyNode);

        $this->assertSame($anchor, $node->anchor, 'An anchor set before the node was read survives the parse.');
        $this->assertSame($tag, $node->tag, 'A tag set before the node was read survives the parse.');
        $this->assertSame(
            $lineComment,
            $node->lineComment,
            'A comment set before the node was read survives the parse.',
        );
        $this->assertSame(
            $trailingComment,
            $node->trailingComment,
            'A trailing comment set before the node was read survives the parse.',
        );
        $this->assertTrue($node->wasChanged, 'An edit made before the node was read keeps the node changed.');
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
        $parser = $reflection->getMethod('findParserForYaml')->invoke($incompleteParser, $testYaml, false, false);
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
            ->invoke($incompleteParser, $testYaml, false, false)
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
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            No parser found for the given YAML:
            """
            # lead
            foo: bar # trailing
            """
            MESSAGE);

        try {
            $reflection = new \ReflectionClass($incompleteParser);
            $reflection->getMethod('findParserForYaml')->invoke($incompleteParser, $testYaml, false, false);

            // The expectException() call above checks the exception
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
        // The YAML string begins mid-line, the way the value of a key does
        $testYaml = $this->createYaml('x:   &base bar')->newFromSelf(2, 12);
        $node = new YamlNull();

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

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame('base', $node->anchor?->name, 'The anchor survives the node being parsed.');
        $this->assertFalse($node->wasChanged, 'Taking the anchor of a freshly parsed node does not change it.');
    }

    public function testCreateLazyYamlNodePresetsTheLineCommentAndHandsItToTheNode(): void
    {
        $node = new YamlNull();
        $lineComment = $this->createStub(LineComment::class);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->method('parse')->willReturn($node);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('foo'),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_LINE_COMMENT => $lineComment],
        );

        $this->assertSame($lineComment, $lazyNode->lineComment, 'The node should carry the comment it was handed.');
        $this->assertTrue(
            new \ReflectionClass($lazyNode)->isUninitializedLazyObject($lazyNode),
            'Reading the handed comment of a node must not parse it.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame($lineComment, $node->lineComment, 'The handed comment survives the node being parsed.');
        $this->assertFalse($node->wasChanged, 'Handing a comment to a freshly parsed node does not change it.');
    }

    public function testCreateLazyYamlNodeKeepsTheLineCommentTheParserRead(): void
    {
        $node = $this->createStub(YamlNode::class);
        $lineComment = $this->createStub(LineComment::class);
        $node->method(PropertyHook::get('lineComment'))->willReturn($lineComment);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->method('parse')->willReturn($node);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('# own\nfoo'),
            $nodeParser,
            $this->createStub(YamlNode::class),
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame(
            $lineComment,
            $node->lineComment,
            'Without a comment handed to it, the node keeps the one its parser read.',
        );
    }

    public function testCreateLazyYamlNodePresetsTheTrailingCommentAndHandsItToTheNode(): void
    {
        $node = new YamlNull();
        $trailingComment = $this->createStub(TrailingComment::class);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->method('parse')->willReturn($node);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('foo'),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_TRAILING_COMMENT => $trailingComment],
        );

        $this->assertSame(
            $trailingComment,
            $lazyNode->trailingComment,
            'The node should carry the trailing comment it was handed.',
        );
        $this->assertTrue(
            new \ReflectionClass($lazyNode)->isUninitializedLazyObject($lazyNode),
            'Reading the handed trailing comment of a node must not parse it.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame(
            $trailingComment,
            $node->trailingComment,
            'The handed trailing comment survives the node being parsed.',
        );
        $this->assertFalse($node->wasChanged, 'Handing a comment to a freshly parsed node does not change it.');
    }

    public function testCreateLazyYamlNodeKeepsTheTrailingCommentTheParserRead(): void
    {
        $node = $this->createStub(YamlNode::class);
        $trailingComment = $this->createStub(TrailingComment::class);
        $node->method(PropertyHook::get('trailingComment'))->willReturn($trailingComment);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->method('parse')->willReturn($node);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('foo # own'),
            $nodeParser,
            $this->createStub(YamlNode::class),
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame(
            $trailingComment,
            $node->trailingComment,
            'Without a trailing comment handed to it, the node keeps the one its parser read.',
        );
    }

    /**
     * @param class-string<YamlNode<mixed>> $nodeClass
     * @param array<string, mixed>          $options
     * @param null|array{0: string, 1: int} $expectedComment
     */
    #[DataProvider('provideCreateLazyYamlNodeHandsACommentBehindThePropertiesToTheNodeBelowCases')]
    public function testCreateLazyYamlNodeHandsACommentBehindThePropertiesToTheNodeBelow(
        string $yaml,
        ?int $regionLength,
        string $nodeClass,
        array $options,
        string $expectedYaml,
        ?array $expectedComment,
    ): void {
        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($nodeClass);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            new YamlReference(new YamlDataHolder($yaml), 0, $regionLength),
            $nodeParser,
            $this->createStub(YamlNode::class),
            $options,
        );

        $this->assertSame($expectedYaml, (string) $lazyNode->yaml, 'The node should start behind a comment it takes.');
        // Reading a trailing comment that was not preset would parse the node
        $this->assertSame(
            $expectedComment,
            new \ReflectionProperty(YamlNode::class, 'trailingComment')->isLazy($lazyNode)
                ? null
                : [$lazyNode->trailingComment?->text, $lazyNode->trailingComment?->spacesBefore],
            'Only a block collection or an empty value should take the comment behind its properties.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     regionLength: ?int,
     *     nodeClass: class-string<YamlNode<mixed>>,
     *     options: array<string, mixed>,
     *     expectedYaml: string,
     *     expectedComment: null|array{0: string, 1: int},
     * }>
     */
    public static function provideCreateLazyYamlNodeHandsACommentBehindThePropertiesToTheNodeBelowCases(): iterable
    {
        yield 'anchor in front of a block mapping' => [
            'yaml' => <<<'YAML'
                &x # c
                  a: 1
                YAML,
            'regionLength' => 13,
            'nodeClass' => YamlMapping::class,
            'options' => [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
            'expectedYaml' => '  a: 1',
            'expectedComment' => ['c', 1],
        ];

        yield 'tag in front of a block sequence, behind a key' => [
            'yaml' => <<<'YAML'
                !t  # c
                       # d
                  - a
                YAML,
            'regionLength' => 24,
            'nodeClass' => YamlSequence::class,
            'options' => [
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
                AbstractNodeParser::OPTION_FIRST_LINE_COLUMN => 3,
            ],
            'expectedYaml' => '  - a',
            'expectedComment' => ["c\nd", 2],
        ];

        yield 'anchor and tag in front of an empty value' => [
            'yaml' => "&x !t # c\r\n",
            'regionLength' => 11,
            'nodeClass' => YamlNull::class,
            'options' => [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
            'expectedYaml' => '',
            'expectedComment' => ['c', 1],
        ];

        yield 'tag and anchor in front of an empty value' => [
            'yaml' => "!t &x # c\n",
            'regionLength' => 10,
            'nodeClass' => YamlNull::class,
            'options' => [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
            'expectedYaml' => '',
            'expectedComment' => ['c', 1],
        ];

        yield 'anchor in front of a scalar, which reads the comment itself' => [
            'yaml' => <<<'YAML'
                &x # c
                  foo
                YAML,
            'regionLength' => 12,
            'nodeClass' => YamlString::class,
            'options' => [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
            'expectedYaml' => "# c\n  foo",
            'expectedComment' => null,
        ];

        yield 'anchor that ends its line' => [
            'yaml' => <<<'YAML'
                &x
                # c
                  a: 1
                YAML,
            'regionLength' => 13,
            'nodeClass' => YamlMapping::class,
            'options' => [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
            'expectedYaml' => "# c\n  a: 1",
            'expectedComment' => null,
        ];

        yield 'anchor without a comment behind it' => [
            'yaml' => '&x a',
            'regionLength' => 4,
            'nodeClass' => YamlMapping::class,
            'options' => [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
            'expectedYaml' => 'a',
            'expectedComment' => null,
        ];

        yield 'block mapping in a region without a length' => [
            'yaml' => "&x # c\n  a: 1\n",
            'regionLength' => null,
            'nodeClass' => YamlMapping::class,
            'options' => [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
            'expectedYaml' => "  a: 1\n",
            'expectedComment' => ['c', 1],
        ];

        yield 'block mapping in a region that ends before the next key' => [
            'yaml' => "&x # c\n  a: 1\nb: 2\n",
            'regionLength' => 13,
            'nodeClass' => YamlMapping::class,
            'options' => [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
            'expectedYaml' => '  a: 1',
            'expectedComment' => ['c', 1],
        ];

        yield 'empty value followed by a blank line' => [
            'yaml' => "&x # c\n\n",
            'regionLength' => 8,
            'nodeClass' => YamlNull::class,
            'options' => [AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true],
            'expectedYaml' => "\n",
            'expectedComment' => ['c', 1],
        ];
    }

    public function testCreateLazyYamlNodeHandsTheNodeBelowACommentBehindThePropertiesTheColumnZero(): void
    {
        $node = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with(
                $this->callback(static fn (YamlReference $parsed): bool => (string) $parsed === ''),
                $this->anything(),
                $this->callback(
                    static fn (array $options): bool => $options[AbstractNodeParser::OPTION_FIRST_LINE_COLUMN] === 0
                        && !isset($options[YamlMappingParser::OPTION_FIRST_LINE_INDENT]),
                ),
            )
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml("&x # c\n", setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_FIRST_LINE_COLUMN => 5,
                YamlMappingParser::OPTION_FIRST_LINE_INDENT => 5,
            ],
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    public function testCreateLazyYamlNodeKeepsAHandedTrailingCommentInFrontOfACommentBehindTheProperties(): void
    {
        $trailingComment = $this->createStub(TrailingComment::class);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn(YamlMapping::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml("!t # c\n  a: 1", setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
                AbstractNodeParser::OPTION_TRAILING_COMMENT => $trailingComment,
            ],
        );

        $this->assertSame(
            $trailingComment,
            $lazyNode->trailingComment,
            'A trailing comment passed in the options should stay on the node.',
        );
        $this->assertSame("# c\n  a: 1", (string) $lazyNode->yaml, 'The comment behind the tag should stay in place.');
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
            // The YAML string begins mid-line, so the test measures the shift and not just the offset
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
        $node = new class([], new \stdClass()) extends YamlNode implements PossibleAnchorsInterface {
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

            protected function guardFormat(object $format): void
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
        $this->expectExceptionMessageIs('Option "resolvedPossibleAnchors" has to be an array of strings, int given.');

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
        $this->expectExceptionMessageIs(
            'Option "resolvedPossibleAnchors" has to be an array of strings, string given.',
        );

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
        yield 'a lone indicator names nothing' => [
            'yaml' => '&',
            'expectedParseYaml' => '&',
        ];

        yield 'a flow indicator behind it names nothing' => [
            'yaml' => '&,base',
            'expectedParseYaml' => '&,base',
        ];

        yield 'the indicator has to open the region' => [
            'yaml' => 'x &base',
            'expectedParseYaml' => 'x &base',
        ];

        yield 'blank lines in front of no anchor' => [
            'yaml' => "\n\n  bar",
            'expectedParseYaml' => "\n\n  bar",
        ];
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
            ->invoke($incompleteParser, $this->createYaml('&base [1, 2]', setLength: true), true, false)
        ;

        $this->assertSame(
            $nodeParser,
            $found,
            'Detection has to see through an anchor, or `a: &x [1, 2]` would stay a plain scalar.',
        );
    }

    public function testCreateLazyYamlNodeCutsATagOffTheRegionAndPresetsIt(): void
    {
        // The YAML string begins mid-line, the way the value of a key does
        $testYaml = $this->createYaml('x:   !!str bar')->newFromSelf(2, 12);
        $node = new YamlNull();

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
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $tag = $lazyNode->tag;
        $this->assertTrue(
            new \ReflectionClass($lazyNode)->isUninitializedLazyObject($lazyNode),
            'Reading the tag of a node must not parse it, the same way reading its anchor does not.',
        );
        $this->assertInstanceOf(Tag::class, $tag, 'The node should carry the tag that was cut off it.');
        $this->assertSame('!!str', $tag->name, 'The tag should keep its "!" signs, which are part of its identity.');

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame('!!str', $node->tag?->name, 'The tag survives the node being parsed.');
        $this->assertFalse($node->wasChanged, 'Taking the tag of a freshly parsed node does not change it.');
    }

    public function testCreateLazyYamlNodeCutsATagBelowBlankLines(): void
    {
        $node = new YamlNull();

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(
                static fn (YamlReference $yaml): bool => (string) $yaml === '  bar' && $yaml->length === 5,
            ))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml("\n\n  !Foo\n  bar", setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertSame('!Foo', $lazyNode->tag?->name, 'A tag below blank lines should be cut off the YAML string.');

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    public function testCreateLazyYamlNodeCutsATagBelowCommentLinesAndHandsTheCommentToTheNode(): void
    {
        $node = new YamlNull();

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(
                static fn (YamlReference $yaml): bool => (string) $yaml === '  bar' && $yaml->length === 5,
            ))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml("\n  # c\n\n  !Foo\n  bar", setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertSame(
            '!Foo',
            $lazyNode->tag?->name,
            'A tag below comment lines should be cut off the YAML string.',
        );
        $this->assertSame('c', $lazyNode->lineComment?->text, 'The node should hold the comment above its tag.');
        $this->assertSame(
            [0 => 1, 1 => 1],
            $lazyNode->lineComment->blankLines,
            'The comment should hold the blank lines around it.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);

        $this->assertSame('c', $node->lineComment?->text, 'The comment survives the node being parsed.');
    }

    public function testCreateLazyYamlNodePrefersTheHandedLineCommentOverTheOneAboveTheTag(): void
    {
        $node = new YamlNull();
        $lineComment = $this->createStub(LineComment::class);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->method('parse')->willReturn($node);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml("# c\n!Foo\nbar", setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
                AbstractNodeParser::OPTION_LINE_COMMENT => $lineComment,
            ],
        );

        $this->assertSame(
            $lineComment,
            $lazyNode->lineComment,
            'The node should take the comment from the caller over the comment above the tag.',
        );
    }

    #[DataProvider('provideCreateLazyYamlNodeKeepsTheCommentAboveBothPropertiesCases')]
    public function testCreateLazyYamlNodeKeepsTheCommentAboveBothProperties(string $yaml): void
    {
        $node = new YamlNull();
        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml($yaml, setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
        );

        $this->assertSame(
            'c',
            $lazyNode->lineComment?->text,
            'The second property should not drop the comment above the first.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideCreateLazyYamlNodeKeepsTheCommentAboveBothPropertiesCases(): iterable
    {
        yield 'the anchor first' => [
            'yaml' => "# c\n&a !Foo bar",
        ];

        yield 'the tag first' => [
            'yaml' => "# c\n!Foo &a bar",
        ];
    }

    #[DataProvider('provideCreateLazyYamlNodeThrowsOnACommentLineBetweenTheTwoPropertiesCases')]
    public function testCreateLazyYamlNodeThrowsOnACommentLineBetweenTheTwoProperties(
        string $yaml,
        string $expectedMessage,
    ): void {
        $node = $this->createStub(YamlNode::class);
        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml($yaml, setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideCreateLazyYamlNodeThrowsOnACommentLineBetweenTheTwoPropertiesCases(): iterable
    {
        yield 'the anchor first' => [
            'yaml' => <<<'YAML'
                &a
                  # c
                  !Foo bar
                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse node properties. A comment line can not stand between the anchor and the tag.
                """
                  !Foo bar"""
                MESSAGE,
        ];

        yield 'the tag first' => [
            'yaml' => <<<'YAML'
                !Foo
                  # c
                  &a bar
                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse node properties. A comment line can not stand between the tag and the anchor.
                """
                  &a bar"""
                MESSAGE,
        ];
    }

    public function testCreateLazyYamlNodeThrowsOnCommentLinesAboveAndBelowTheTagOfAScalar(): void
    {
        $node = $this->createStub(YamlNode::class);
        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse node. Comment lines can not stand both in front of its properties and behind them.
            """
            # d
            bar"""
            MESSAGE);

        $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml(
                <<<'YAML'
                    # c
                    !Foo
                    # d
                    bar
                    YAML,
                setLength: true,
            ),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );
    }

    #[DataProvider('provideCreateLazyYamlNodeGivesTheFirstEntryTheCommentLinesBelowATagCases')]
    public function testCreateLazyYamlNodeGivesTheFirstEntryTheCommentLinesBelowATag(
        string $nodeClass,
    ): void {
        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($nodeClass);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml("# c\n!Foo\n# d\nx", setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertSame("# d\nx", (string) $lazyNode->yaml, 'The first entry should read the comment below the tag.');
        $this->assertSame(
            'c',
            $lazyNode->lineComment?->text,
            'The collection should hold the comment above its tag.',
        );
    }

    /**
     * @return iterable<string, array{nodeClass: class-string<YamlNode<mixed>>}>
     */
    public static function provideCreateLazyYamlNodeGivesTheFirstEntryTheCommentLinesBelowATagCases(): iterable
    {
        yield 'a mapping' => [
            'nodeClass' => YamlMapping::class,
        ];

        yield 'a sequence' => [
            'nodeClass' => YamlSequence::class,
        ];
    }

    public function testCreateLazyYamlNodeHandsTheTagToTheParserItPicks(): void
    {
        $node = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                $this->callback(static fn (array $options): bool => ($options[
                    AbstractNodeParser::OPTION_TAG
                ] ?? null) instanceof Tag),
            )
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('!!float 3', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    public function testCreateLazyYamlNodeKeepsAnUnboundedRegionUnboundedBehindATag(): void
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
            $this->createYaml('!!str bar'),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    public function testCreateLazyYamlNodeLeavesATagAloneWithoutTheOption(): void
    {
        $testYaml = $this->createYaml('!!str bar', setLength: true);
        $node = $this->createStub(YamlNode::class);

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(static fn (YamlReference $yaml): bool => (string) $yaml === '!!str bar'))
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
            $lazyNode->tag,
            'A region whose leading bytes belong to a structure keeps its "!", or the node would lose its own YAML.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    #[DataProvider('provideCreateLazyYamlNodeMovesTheFirstLineColumnBehindTheTagCases')]
    public function testCreateLazyYamlNodeMovesTheFirstLineColumnBehindTheTag(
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
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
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
    public static function provideCreateLazyYamlNodeMovesTheFirstLineColumnBehindTheTagCases(): iterable
    {
        yield 'the node begins behind the tag on the same line' => [
            // The YAML string begins mid-line, so the test measures the shift and not just the offset
            'yaml' => 'x: !!str bar',
            'regionStart' => 3,
            'firstLineColumn' => 3,
            'expectedColumn' => 9,
        ];

        yield 'the node begins behind both properties on the same line' => [
            'yaml' => 'x: &base !!str bar',
            'regionStart' => 3,
            'firstLineColumn' => 3,
            'expectedColumn' => 15,
        ];

        yield 'the node begins on the next line and therefore at its start' => [
            'yaml' => <<<'YAML'
                !!str
                  bar
                YAML,
            'regionStart' => 0,
            'firstLineColumn' => 5,
            'expectedColumn' => 0,
        ];

        yield 'a tag behind a line break puts the node back on a line of its own' => [
            'yaml' => "x: &base\n!!str bar",
            'regionStart' => 3,
            'firstLineColumn' => 3,
            'expectedColumn' => 6,
        ];
    }

    #[DataProvider('provideCreateLazyYamlNodeCutsBothPropertiesInEitherOrderCases')]
    public function testCreateLazyYamlNodeCutsBothPropertiesInEitherOrder(
        string $yaml,
        bool $expectedIsTagInFrontOfAnchor,
        string $expectedWhitespaceBetweenProperties,
    ): void {
        $node = new YamlNull();

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(static fn (YamlReference $parsed): bool => (string) $parsed === 'bar'))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
            /**
             * @return array{0: YamlReference, 1: null|Anchor, 2: null|Tag, 3: null|LineComment, 4: string, 5: string}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripNodeProperties($yaml, true, true);
            }
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml($yaml, setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
        );

        $this->assertSame('base', $lazyNode->anchor?->name, 'The anchor should be found in either order.');
        $this->assertSame('!Foo', $lazyNode->tag?->name, 'The tag should be found in either order.');
        $this->assertSame(
            $expectedIsTagInFrontOfAnchor,
            $lazyNode->tag->isInFrontOfAnchor,
            'The tag should record whether it was written in front of the anchor.',
        );
        $this->assertSame(
            [$expectedWhitespaceBetweenProperties, ' '],
            \array_slice($incompleteParser->strip($this->createYaml($yaml, setLength: true)), 4),
            'The whitespace between the properties should end in the indentation of the second one.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedIsTagInFrontOfAnchor: bool,
     *     expectedWhitespaceBetweenProperties: string,
     * }>
     */
    public static function provideCreateLazyYamlNodeCutsBothPropertiesInEitherOrderCases(): iterable
    {
        yield 'the anchor first' => [
            'yaml' => '&base !Foo bar',
            'expectedIsTagInFrontOfAnchor' => false,
            'expectedWhitespaceBetweenProperties' => ' ',
        ];

        yield 'the tag first' => [
            'yaml' => '!Foo &base bar',
            'expectedIsTagInFrontOfAnchor' => true,
            'expectedWhitespaceBetweenProperties' => ' ',
        ];

        yield 'the tag on the line below the anchor' => [
            'yaml' => "&base\n  !Foo bar",
            'expectedIsTagInFrontOfAnchor' => false,
            'expectedWhitespaceBetweenProperties' => "\n  ",
        ];

        yield 'the anchor on the line below the tag' => [
            'yaml' => "!Foo\n  &base bar",
            'expectedIsTagInFrontOfAnchor' => true,
            'expectedWhitespaceBetweenProperties' => "\n  ",
        ];

        yield 'the tag below a blank line under the anchor' => [
            'yaml' => "&base\n\n  !Foo bar",
            'expectedIsTagInFrontOfAnchor' => false,
            'expectedWhitespaceBetweenProperties' => "\n\n  ",
        ];

        yield 'the anchor below two blank lines under the tag' => [
            'yaml' => "!Foo\n\n\n  &base bar",
            'expectedIsTagInFrontOfAnchor' => true,
            'expectedWhitespaceBetweenProperties' => "\n\n\n  ",
        ];
    }

    #[DataProvider('provideCreateLazyYamlNodeReadsNoTagCases')]
    public function testCreateLazyYamlNodeReadsNoTag(string $yaml, string $expectedParseYaml): void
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
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertNull($lazyNode->tag, 'Nothing that is no tag should be read as one.');

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    /**
     * @return iterable<string, array{yaml: string, expectedParseYaml: string}>
     */
    public static function provideCreateLazyYamlNodeReadsNoTagCases(): iterable
    {
        yield 'a verbatim tag that never closes on its line' => [
            'yaml' => "!<tag:yaml.org\n  bar",
            'expectedParseYaml' => "!<tag:yaml.org\n  bar",
        ];

        yield 'the indicator has to open the region' => [
            'yaml' => 'x !Foo',
            'expectedParseYaml' => 'x !Foo',
        ];

        yield 'blank lines in front of no tag' => [
            'yaml' => "\n\n  bar",
            'expectedParseYaml' => "\n\n  bar",
        ];

        yield 'comment lines in front of no tag' => [
            'yaml' => "# c\nbar",
            'expectedParseYaml' => "# c\nbar",
        ];
    }

    public function testCreateLazyYamlNodeCutsTheNonSpecificTag(): void
    {
        $node = new YamlNull();

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(static fn (YamlReference $parsed): bool => (string) $parsed === 'bar'))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('! bar', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertSame(
            '!',
            $lazyNode->tag?->name,
            'A lone "!" is the non-specific tag, where a lone "&" names nothing.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    #[DataProvider('provideCreateLazyYamlNodeReadsThePhpTagsOfTheSymfonyComponentCases')]
    public function testCreateLazyYamlNodeReadsThePhpTagsOfTheSymfonyComponent(
        string $yaml,
        string $expectedName,
        string $expectedParseYaml,
    ): void {
        $node = new YamlNull();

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
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertSame(
            $expectedName,
            $lazyNode->tag?->name,
            'A "!php/…" tag is recorded as written; this library resolves no PHP values.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    /**
     * @return iterable<string, array{yaml: string, expectedName: string, expectedParseYaml: string}>
     */
    public static function provideCreateLazyYamlNodeReadsThePhpTagsOfTheSymfonyComponentCases(): iterable
    {
        yield 'the tag and its scalar' => [
            'yaml' => '!php/const App\Foo::BAR',
            'expectedName' => '!php/const',
            'expectedParseYaml' => 'App\Foo::BAR',
        ];

        yield 'the colon spelling, which greedy lexing swallows whole' => [
            'yaml' => '!php/const:App\Foo::BAR',
            'expectedName' => '!php/const:App\Foo::BAR',
            'expectedParseYaml' => '',
        ];

        yield 'an enum' => [
            'yaml' => '!php/enum App\Suit::Hearts',
            'expectedName' => '!php/enum',
            'expectedParseYaml' => 'App\Suit::Hearts',
        ];

        yield 'an object' => [
            'yaml' => '!php/object O:8:"stdClass":0:{}',
            'expectedName' => '!php/object',
            'expectedParseYaml' => 'O:8:"stdClass":0:{}',
        ];
    }

    public function testCreateLazyYamlNodeCutsAVerbatimTag(): void
    {
        $node = new YamlNull();

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(static fn (YamlReference $parsed): bool => (string) $parsed === 'bar'))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('!<tag:yaml.org,2002:str> bar', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertSame(
            '!<tag:yaml.org,2002:str>',
            $lazyNode->tag?->name,
            'A verbatim tag ends at its ">" and keeps the flow indicators a shorthand may not carry.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    public function testCreateLazyYamlNodeCutsAVerbatimTagOutOfAnIndentedRegion(): void
    {
        $node = new YamlNull();

        $nodeParser = $this->createMock(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);
        $nodeParser->expects($this->once())->method('parse')
            ->with($this->callback(static fn (YamlReference $parsed): bool => (string) $parsed === 'bar'))
            ->willReturn($node)
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('  !<x> bar', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertSame(
            '!<x>',
            $lazyNode->tag?->name,
            'A verbatim tag behind indentation should be cut off the YAML string.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    public function testCreateLazyYamlNodeThrowsOnAVerbatimTagWithNoUriInIt(): void
    {
        $node = $this->createStub(YamlNode::class);
        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse tag "!<>". Tag $name of a verbatim tag must be closed with a ">".
            """
            !<> bar"""
            MESSAGE);

        $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('!<> bar', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );
    }

    public function testCreateLazyYamlNodeThrowsOnATagThatCouldNotBeWrittenBack(): void
    {
        $node = $this->createStub(YamlNode::class);
        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse tag "!!". Tag $name must not end with a "!".
            """
            !! bar"""
            MESSAGE);

        $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('!! bar', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );
    }

    #[DataProvider('provideCreateLazyYamlNodeHoldsATagBackForAMappingKeyCases')]
    public function testCreateLazyYamlNodeHoldsATagBackForAMappingKey(
        string $yaml,
        bool $mappingSupportsTheRest,
        string $expectedParseYaml,
        ?string $expectedTagName,
    ): void {
        $node = new YamlNull();

        $mappingParser = $this->createStub(NodeParserInterface::class);
        $mappingParser->method('supports')->willReturn($mappingSupportsTheRest);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($mappingParser);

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
        $incompleteParser->setNodeParsers($nodeParsers);

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml($yaml, setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertSame(
            $expectedTagName,
            $lazyNode->tag?->name,
            'A tag in front of a mapping key on that key\'s own line belongs to the key, not to the mapping.',
        );

        new \ReflectionClass($lazyNode)->initializeLazyObject($lazyNode);
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     mappingSupportsTheRest: bool,
     *     expectedParseYaml: string,
     *     expectedTagName: null|string
     * }>
     */
    public static function provideCreateLazyYamlNodeHoldsATagBackForAMappingKeyCases(): iterable
    {
        yield 'a mapping opening on the tag\'s own line keeps the tag on its key' => [
            'yaml' => '!!str a: 1',
            'mappingSupportsTheRest' => true,
            'expectedParseYaml' => '!!str a: 1',
            'expectedTagName' => null,
        ];

        yield 'a mapping below the tag takes it' => [
            'yaml' => "!Foo\na: 1",
            'mappingSupportsTheRest' => true,
            'expectedParseYaml' => 'a: 1',
            'expectedTagName' => '!Foo',
        ];

        yield 'anything that is no mapping takes the tag on its own line' => [
            'yaml' => '!Foo 1',
            'mappingSupportsTheRest' => false,
            'expectedParseYaml' => '1',
            'expectedTagName' => '!Foo',
        ];

        yield 'an empty key behind the tag keeps the tag on it' => [
            'yaml' => '!!str : v',
            'mappingSupportsTheRest' => false,
            'expectedParseYaml' => '!!str : v',
            'expectedTagName' => null,
        ];

        yield 'an empty key without a value keeps the tag on it' => [
            'yaml' => '!!str :',
            'mappingSupportsTheRest' => false,
            'expectedParseYaml' => '!!str :',
            'expectedTagName' => null,
        ];

        yield 'a mapping colon inside a quoted scalar behind the tag opens no key' => [
            'yaml' => '!!str "a: b"',
            'mappingSupportsTheRest' => false,
            'expectedParseYaml' => '"a: b"',
            'expectedTagName' => '!!str',
        ];

        yield 'a colon glued to the text behind the tag opens no key' => [
            'yaml' => '!!str :x',
            'mappingSupportsTheRest' => false,
            'expectedParseYaml' => ':x',
            'expectedTagName' => '!!str',
        ];
    }

    public function testCreateLazyYamlNodeAsksTheMappingParserAboutTheTaggedYamlWithoutItsComment(): void
    {
        $node = new YamlNull();

        $mappingParser = $this->createMock(NodeParserInterface::class);
        $mappingParser->expects($this->once())->method('supports')
            ->with($this->callback(static fn (YamlReference $yaml): bool => (string) $yaml === 'x'))
            ->willReturn(false)
        ;
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($mappingParser);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml('!Foo x # c: d', setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
        );

        $this->assertSame(
            '!Foo',
            $lazyNode->tag?->name,
            'A colon in the comment behind a tagged value opens no mapping, so the value keeps its tag.',
        );
    }

    /**
     * @param array<string, mixed> $parserOptions
     */
    #[DataProvider('provideCreateLazyYamlNodeChecksTheYamlBehindAnAnchorItCutsForAMappingKeyCases')]
    public function testCreateLazyYamlNodeChecksTheYamlBehindAnAnchorItCutsForAMappingKey(
        string $yaml,
        array $parserOptions,
        string $expectedSupportsYaml,
        ?string $expectedAnchorName,
    ): void {
        $node = new YamlNull();

        $mappingParser = $this->createMock(NodeParserInterface::class);
        $mappingParser->expects($this->once())->method('supports')
            ->with($this->callback(static fn (YamlReference $yaml): bool => (string) $yaml === $expectedSupportsYaml))
            ->willReturn(false)
        ;
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($mappingParser);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml($yaml, setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            $parserOptions,
        );

        $this->assertSame('!Foo', $lazyNode->tag?->name, 'The tag belongs to the node, because no key follows it.');
        $this->assertSame(
            $expectedAnchorName,
            $lazyNode->anchor?->name,
            'Only an anchor the region can hold is cut behind the tag.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     parserOptions: array<string, mixed>,
     *     expectedSupportsYaml: string,
     *     expectedAnchorName: null|string
     * }>
     */
    public static function provideCreateLazyYamlNodeChecksTheYamlBehindAnAnchorItCutsForAMappingKeyCases(): iterable
    {
        yield 'an anchor behind the tag' => [
            'yaml' => '!Foo &a {x: 1}',
            'parserOptions' => [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
            'expectedSupportsYaml' => '{x: 1}',
            'expectedAnchorName' => 'a',
        ];

        yield 'an anchor the region can not hold' => [
            'yaml' => '!Foo &a {x: 1}',
            'parserOptions' => [AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true],
            'expectedSupportsYaml' => '&a {x: 1}',
            'expectedAnchorName' => null,
        ];

        yield 'a second anchor behind the tag' => [
            'yaml' => '&a !Foo &b {x: 1}',
            'parserOptions' => [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
            'expectedSupportsYaml' => '&b {x: 1}',
            'expectedAnchorName' => 'a',
        ];
    }

    public function testCreateLazyYamlNodeGivesTheTagToTheNodeBelowAnAnchorThatEndsTheLine(): void
    {
        $node = new YamlNull();

        $mappingParser = $this->createMock(NodeParserInterface::class);
        $mappingParser->expects($this->never())->method('supports');
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($mappingParser);

        $nodeParser = $this->createStub(NodeParserInterface::class);
        $nodeParser->method('willReturn')->willReturn($node::class);

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $lazyNode = $this->createLazyYamlNode(
            $incompleteParser,
            $this->createYaml("!Foo &a\nb: 1", setLength: true),
            $nodeParser,
            $this->createStub(YamlNode::class),
            [
                AbstractNodeParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                AbstractNodeParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
        );

        $this->assertSame(
            '!Foo',
            $lazyNode->tag?->name,
            'A key on the line below the anchor is not the key the tag stands in front of.',
        );
    }

    public function testFindParserForYamlSkipsTheParsersThatTakeNoUnclaimedTag(): void
    {
        $scalarParser = $this->createMock(NodeParserInterface::class);
        $scalarParser->expects($this->once())->method('parsesUnclaimedTags')->willReturn(false);
        $scalarParser->expects($this->never())->method('supports');
        $collectionParser = $this->createMock(NodeParserInterface::class);
        $collectionParser->expects($this->once())->method('parsesUnclaimedTags')->willReturn(true);
        $collectionParser->expects($this->once())->method('supports')
            ->with($this->callback(static fn (YamlReference $yaml): bool => (string) $yaml === '[1, 2]'))
            ->willReturn(true)
        ;
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParsersForTag')->willReturn([]);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$scalarParser, $collectionParser]));

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $found = new \ReflectionClass($incompleteParser)->getMethod('findParserForYaml')
            ->invoke($incompleteParser, $this->createYaml('!Foo [1, 2]', setLength: true), false, true)
        ;

        $this->assertSame(
            $collectionParser,
            $found,
            'Behind an unclaimed tag, only a parser that takes unclaimed tags should see the YAML.',
        );
    }

    public function testFindParserForYamlAsksEveryParserWithoutATag(): void
    {
        $scalarParser = $this->createMock(NodeParserInterface::class);
        $scalarParser->expects($this->never())->method('parsesUnclaimedTags');
        $scalarParser->expects($this->once())->method('supports')->willReturn(false);
        $collectionParser = $this->createMock(NodeParserInterface::class);
        $collectionParser->expects($this->never())->method('parsesUnclaimedTags');
        $collectionParser->expects($this->once())->method('supports')->willReturn(true);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$scalarParser, $collectionParser]));

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $found = new \ReflectionClass($incompleteParser)->getMethod('findParserForYaml')
            ->invoke($incompleteParser, $this->createYaml('[1, 2]', setLength: true), false, true)
        ;

        $this->assertSame($collectionParser, $found, 'Without a tag, every parser should be asked in turn.');
    }

    public function testFindParserForYamlPicksTheClaimantThatSupportsTheYaml(): void
    {
        $decliningParser = $this->createStub(NodeParserInterface::class);
        $decliningParser->method('supports')->willReturn(false);
        $claimingParser = $this->createStub(NodeParserInterface::class);
        $claimingParser->method('supports')->willReturn(true);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParsersForTag')->willReturn([$decliningParser, $claimingParser]);

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $found = new \ReflectionClass($incompleteParser)->getMethod('findParserForYaml')
            ->invoke($incompleteParser, $this->createYaml('!!seq [1, 2]', setLength: true), false, true)
        ;

        $this->assertSame(
            $claimingParser,
            $found,
            'Two parsers claiming one tag are told apart by supports(), which the tag itself can not do.',
        );
    }

    public function testFindParserForYamlFallsBackToTheLatestClaimantOfATag(): void
    {
        $latestClaimant = $this->createStub(NodeParserInterface::class);
        $latestClaimant->method('supports')->willReturn(false);
        $earlierClaimant = $this->createStub(NodeParserInterface::class);
        $earlierClaimant->method('supports')->willReturn(false);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParsersForTag')->willReturn([$latestClaimant, $earlierClaimant]);

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $found = new \ReflectionClass($incompleteParser)->getMethod('findParserForYaml')
            ->invoke($incompleteParser, $this->createYaml('!!bool maybe', setLength: true), false, true)
        ;

        $this->assertSame(
            $latestClaimant,
            $found,
            'A tag nobody supports still goes to its latest claimant, whose error names the type that was asked for.',
        );
    }

    public function testFindParserForYamlLooksATagUpUnderItsResolvedName(): void
    {
        $claimingParser = $this->createStub(NodeParserInterface::class);
        $claimingParser->method('supports')->willReturn(true);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParsersForTag')->with('!!str')
            ->willReturn([$claimingParser])
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $found = new \ReflectionClass($incompleteParser)->getMethod('findParserForYaml')
            ->invoke($incompleteParser, $this->createYaml('!<tag:yaml.org,2002:str> 1', setLength: true), false, true)
        ;

        $this->assertSame(
            $claimingParser,
            $found,
            'A verbatim tag names its type outright, so it routes the way the shorthand it spells does.',
        );
    }

    public function testFindParserForYamlLooksUpNoTagWithoutAParserCollection(): void
    {
        $incompleteParser = new class extends AbstractNodeParser {
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            No parser found for the given YAML:
            """
            !Foo bar"""
            MESSAGE);

        new \ReflectionClass($incompleteParser)->getMethod('findParserForYaml')
            ->invoke($incompleteParser, $this->createYaml('!Foo bar', setLength: true), false, true)
        ;
    }

    public function testFindParserForYamlUsesTheTagTheCallerAlreadyCutOff(): void
    {
        $claimingParser = $this->createStub(NodeParserInterface::class);
        $claimingParser->method('supports')->willReturn(true);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParsersForTag')->with('!!str')
            ->willReturn([$claimingParser])
        ;

        $incompleteParser = new class extends AbstractNodeParser {
        };
        $incompleteParser->setNodeParsers($nodeParsers);

        $found = new \ReflectionClass($incompleteParser)->getMethod('findParserForYaml')->invoke(
            $incompleteParser,
            $this->createYaml('1', setLength: true),
            false,
            false,
            new Tag('!!str'),
        );

        $this->assertSame($claimingParser, $found, 'A tag the caller cut off already still routes the YAML.');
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
