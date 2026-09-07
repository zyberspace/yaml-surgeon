<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlMappingParser;
use YamlSurgeon\NodeParser\YamlSequenceItemParser;
use YamlSurgeon\NodeParser\YamlSequenceParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlSequenceItemParser::class)]
#[UsesClass(Tag::class)]
#[UsesClass(Comment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlMapping::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlSequence::class)]
#[UsesClass(YamlSequenceItem::class)]
final class YamlSequenceItemParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $this->assertInstanceOf(NodeParserInterface::class, new YamlSequenceItemParser());
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::SEQUENCE_ITEM_PARSER, new YamlSequenceItemParser()->getPriority());
    }

    public function testSupportsIsAlwaysFalse(): void
    {
        // @phpstan-ignore method.impossibleType
        $this->assertFalse(
            new YamlSequenceItemParser()->supports($this->createYaml('- foo')),
            'The item parser is only ever used by the sequence parser and detects nothing on its own.',
        );
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlSequenceItem::class, new YamlSequenceItemParser()->willReturn());
    }

    public function testParseThrowsErrorWithoutAYamlLength(): void
    {
        $parser = new YamlSequenceItemParser();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlSequenceItemParser requires the length of yaml reference to be set.');

        $parser->parse($this->createYaml('- foo'), $this->createStub(YamlSequence::class));
    }

    public function testParseThrowsErrorOnAWrongParent(): void
    {
        $parser = new YamlSequenceItemParser();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlSequenceItemParser can only be parsed with a parent of type YamlSequence.');

        $parser->parse($this->createYaml('- foo', setLength: true), $this->createStub(YamlNode::class));
    }

    public function testParseThrowsErrorIfNodeParsersAreNotSet(): void
    {
        $parser = new YamlSequenceItemParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('YamlSequenceItemParser requires the node parser collection to be set.');

        $parser->parse($this->createYaml('- foo', setLength: true), $this->createStub(YamlSequence::class));
    }

    public function testParseThrowsErrorWithoutAnIndicator(): void
    {
        $parser = new YamlSequenceItemParser()->setNodeParsers($this->createStub(NodeParserCollection::class));

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(
            'Can not parse sequence item "foo: bar". It has to start with a "-" indicator.',
        );

        $parser->parse($this->createYaml('foo: bar', setLength: true), $this->createStub(YamlSequence::class));
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueNodeClass
     * @param array<string, mixed>          $expectedOptions
     */
    #[DataProvider('provideParseCutsOffTheIndicatorCases')]
    public function testParseCutsOffTheIndicator(
        string $yaml,
        string $expectedValueYaml,
        string $valueNodeClass,
        array $expectedOptions,
    ): void {
        $expectedValueLength = \strlen($expectedValueYaml);

        // A lazy proxy only accepts a real instance of the very class it proxies, so the two node types the parser
        // picks an option for can not be doubled here. Every other value type takes the stub, whose own class name
        // is what the parser then sees.
        $value = match ($valueNodeClass) {
            YamlMapping::class => new YamlMapping([], null),
            YamlSequence::class => new YamlSequence([], null),
            default => $this->createStub(YamlNode::class),
        };
        $sequence = $this->createStub(YamlSequence::class);

        $valueParser = $this->createMock(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($value::class);
        $valueParser->expects($this->once())->method('parse')
            ->with(
                $this->callback(
                    static fn (YamlReference $valueYaml): bool => (string) $valueYaml === $expectedValueYaml
                        && $valueYaml->length === $expectedValueLength,
                ),
                $this->anything(),
                $expectedOptions,
            )
            ->willReturn($value)
        ;

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse($this->createYaml($yaml, setLength: true), $sequence);

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame($sequence, $item->parent, 'The sequence should be the parent of the item.');
        $this->assertSame($item, $item->value->parent, 'The item should be the parent of its value.');

        new \ReflectionClass($item->value)->initializeLazyObject($item->value);
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedValueYaml: string,
     *     valueNodeClass: class-string<YamlNode<mixed>>,
     *     expectedOptions: array<string, mixed>
     * }>
     */
    public static function provideParseCutsOffTheIndicatorCases(): iterable
    {
        yield 'mapping behind the indicator' => [
            'yaml' => <<<'YAML'
                - name: first
                  type: second

                YAML,
            'expectedValueYaml' => "name: first\n  type: second\n",
            'valueNodeClass' => YamlMapping::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 2,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                YamlMappingParser::OPTION_FIRST_LINE_INDENT => 2,
            ],
        ];

        yield 'mapping behind more than one space' => [
            'yaml' => <<<'YAML'
                -   name: first
                    type: second

                YAML,
            'expectedValueYaml' => "name: first\n    type: second\n",
            'valueNodeClass' => YamlMapping::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 4,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                YamlMappingParser::OPTION_FIRST_LINE_INDENT => 4,
            ],
        ];

        yield 'mapping behind a tab' => [
            'yaml' => "-\tname: first\n",
            'expectedValueYaml' => "name: first\n",
            'valueNodeClass' => YamlMapping::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 2,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                YamlMappingParser::OPTION_FIRST_LINE_INDENT => 2,
            ],
        ];

        yield 'indented entry' => [
            'yaml' => <<<'YAML'
                  - name: first
                    type: second

                YAML,
            'expectedValueYaml' => "name: first\n    type: second\n",
            'valueNodeClass' => YamlMapping::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 4,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                YamlMappingParser::OPTION_FIRST_LINE_INDENT => 4,
            ],
        ];

        yield 'mapping behind a tag on the next line counts its indent from the mapping, not from the indicator' => [
            'yaml' => <<<'YAML'
                - !Foo
                  name: first
                  type: second

                YAML,
            'expectedValueYaml' => "  name: first\n  type: second\n",
            'valueNodeClass' => YamlMapping::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 0,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                YamlSequenceItemParser::OPTION_TAG => new Tag('!Foo', "\n", 2),
                YamlMappingParser::OPTION_FIRST_LINE_INDENT => 0,
            ],
        ];

        yield 'mapping on the next line keeps its own indent' => [
            'yaml' => <<<'YAML'
                -
                  name: first
                  type: second

                YAML,
            'expectedValueYaml' => "  name: first\n  type: second\n",
            'valueNodeClass' => YamlMapping::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 0,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => false,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                YamlMappingParser::OPTION_FIRST_LINE_INDENT => 0,
            ],
        ];

        yield 'sequence behind the indicator gets the option of the sequence parser' => [
            'yaml' => <<<'YAML'
                - - first
                  - second

                YAML,
            'expectedValueYaml' => "- first\n  - second\n",
            'valueNodeClass' => YamlSequence::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 2,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                YamlSequenceParser::OPTION_FIRST_LINE_INDENT => 2,
            ],
        ];

        yield 'scalar behind the indicator needs no option' => [
            'yaml' => "- foo\n",
            'expectedValueYaml' => "foo\n",
            'valueNodeClass' => YamlNode::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 2,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
        ];

        yield 'lone indicator' => [
            'yaml' => "-\n",
            'expectedValueYaml' => '',
            'valueNodeClass' => YamlNode::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 0,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => false,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
        ];

        yield 'lone indicator without a line break' => [
            'yaml' => '-',
            'expectedValueYaml' => '',
            'valueNodeClass' => YamlNode::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 0,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => false,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
        ];

        yield 'lone indicator with trailing whitespace' => [
            'yaml' => "-  \n",
            'expectedValueYaml' => '',
            'valueNodeClass' => YamlNode::class,
            'expectedOptions' => [
                YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 0,
                YamlStringParser::OPTION_PARENT_INDENT => 0,
                YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => false,
                YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
            ],
        ];
    }

    public function testParseDetectsTheValueParserForABareExplicitKeyIndicatorOnItsOwnLine(): void
    {
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->never())->method('getParser');
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse($this->createYaml("-\n  ?\n", setLength: true), $this->createStub(YamlSequence::class));

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertNotNull($item->value->yaml);
        $this->assertSame(
            "  ?\n",
            (string) $item->value->yaml,
            'A value that starts its own line goes through the detection, indicator or not.',
        );
    }

    public function testParseSelectsStringParserForABareExplicitKeyIndicatorOnTheIndicatorsLine(): void
    {
        $stringParser = $this->createStub(YamlStringParser::class);
        $stringParser->method('willReturn')->willReturn(YamlString::class);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->with(YamlString::class)->willReturn($stringParser);
        $nodeParsers->expects($this->never())->method('getIterator');

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse($this->createYaml("- ? \n", setLength: true), $this->createStub(YamlSequence::class));

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertNotNull($item->value->yaml);
        $this->assertSame(
            "? \n",
            (string) $item->value->yaml,
            'Behind the "-" indicator the explicit key indicator starts nothing, so the string parser is picked for '
                .'it without asking the detection.',
        );
    }

    public function testParseRelaysThePossibleAnchorsToTheValue(): void
    {
        $value = $this->createStub(YamlNode::class);
        $valueParser = $this->createMock(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($value::class);
        $valueParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 2,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                    YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base'],
                    YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                ],
            )
            ->willReturn($value)
        ;

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml("- foo\n", setLength: true),
            $this->createStub(YamlSequence::class),
            [YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base']],
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        new \ReflectionClass($item->value)->initializeLazyObject($item->value);
    }

    public function testParseRelaysTheParentIndentToTheValue(): void
    {
        $value = $this->createStub(YamlNode::class);
        $valueParser = $this->createMock(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($value::class);
        $valueParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 4,
                    YamlStringParser::OPTION_PARENT_INDENT => 2,
                    YamlSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                ],
            )
            ->willReturn($value)
        ;

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml("  - foo\n", setLength: true),
            $this->createStub(YamlSequence::class),
            [YamlStringParser::OPTION_PARENT_INDENT => 2],
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        new \ReflectionClass($item->value)->initializeLazyObject($item->value);
    }

    public function testParseReadsTheLineCommentAndFindsTheIndicatorBehindIt(): void
    {
        $value = $this->createStub(YamlNode::class);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($value::class);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml(<<<'YAML'
                # A comment
                - foo

                YAML, setLength: true),
            $this->createStub(YamlSequence::class),
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame('A comment', $item->lineComment?->comment, 'The comment line above should be read.');
        $this->assertNull($item->trailingComment, 'The trailing comment belongs to the value, not to the item.');
        $this->assertSame("foo\n", (string) $item->value->yaml, 'The indicator should be cut off the content line.');
    }

    public function testParseDetectsTheValueBehindItsTag(): void
    {
        $value = $this->createStub(YamlNode::class);

        $flowParser = $this->createMock(NodeParserInterface::class);
        $flowParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => str_starts_with(trim((string) $yaml), '['),
        );
        $flowParser->method('willReturn')->willReturn($value::class);
        $flowParser->expects($this->once())->method('parse')->willReturn($value);

        $catchAllParser = $this->createMock(NodeParserInterface::class);
        $catchAllParser->method('supports')->willReturn(true);
        $catchAllParser->method('willReturn')->willReturn($value::class);
        $catchAllParser->expects($this->never())->method('parse');

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$flowParser, $catchAllParser]),
        );

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml('- !Foo [1, 2]', setLength: true),
            $this->createStub(YamlSequence::class),
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            '!Foo',
            $item->value->tag?->name,
            'Detection has to see through a tag, or `- !Foo [1, 2]` would stay a plain scalar.',
        );

        new \ReflectionClass($item->value)->initializeLazyObject($item->value);
    }
}
