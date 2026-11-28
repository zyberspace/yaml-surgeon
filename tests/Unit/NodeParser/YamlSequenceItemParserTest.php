<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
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
#[UsesClass(Anchor::class)]
#[UsesClass(Tag::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlMapping::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlSequence::class)]
#[UsesClass(YamlSequenceItem::class)]
#[UsesClass(SequenceItemFormat::class)]
#[UsesClass(YamlNull::class)]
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

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlSequenceItemParser()->parsesUnclaimedTags(),
            'The parser is reached through getParser() alone, so it should take no unclaimed tag.',
        );
    }

    public function testParseThrowsErrorWithoutAYamlLength(): void
    {
        $parser = new YamlSequenceItemParser();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlSequenceItemParser requires the length of yaml reference to be set.');

        $parser->parse($this->createYaml('- foo'), $this->createStub(YamlSequence::class));
    }

    public function testParseThrowsErrorOnAWrongParent(): void
    {
        $parser = new YamlSequenceItemParser();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlSequenceItemParser can only be parsed with a parent of type YamlSequence.',
        );

        $parser->parse($this->createYaml('- foo', setLength: true), $this->createStub(YamlNode::class));
    }

    public function testParseThrowsErrorIfNodeParsersAreNotSet(): void
    {
        $parser = new YamlSequenceItemParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('YamlSequenceItemParser requires the node parser collection to be set.');

        $parser->parse($this->createYaml('- foo', setLength: true), $this->createStub(YamlSequence::class));
    }

    public function testParseThrowsErrorWithoutAnIndicator(): void
    {
        $parser = new YamlSequenceItemParser()->setNodeParsers($this->createStub(NodeParserCollection::class));

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            <<<'MESSAGE'
                Can not parse sequence item "foo: bar". It has to start with a "-" indicator.
                """
                foo: bar"""
                MESSAGE,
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
            YamlMapping::class => new YamlMapping(format: $this->createStub(BlockCollectionFormat::class)),
            YamlSequence::class => new YamlSequence(format: $this->createStub(BlockCollectionFormat::class)),
            default => $this->createStub(YamlNode::class),
        };
        $sequence = $this->createStub(YamlSequence::class);

        $valueParser = $this->createMock(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('parsesUnclaimedTags')->willReturn(true);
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
                YamlSequenceItemParser::OPTION_TAG => new Tag('!Foo'),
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

    /**
     * In `- - foo` the inner item starts behind the outer indicator, so its value starts two columns further right in
     * the file than in the YAML string of the item.
     */
    #[DataProvider('provideParseCountsTheValueColumnFromTheColumnOfTheItemCases')]
    public function testParseCountsTheValueColumnFromTheColumnOfTheItem(string $yaml, int $expectedColumn): void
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
                    YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => $expectedColumn,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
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
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlSequence::class),
            [YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 2],
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        new \ReflectionClass($item->value)->initializeLazyObject($item->value);
    }

    /**
     * @return iterable<string, array{yaml: string, expectedColumn: int}>
     */
    public static function provideParseCountsTheValueColumnFromTheColumnOfTheItemCases(): iterable
    {
        yield 'an item behind an indicator' => [
            'yaml' => "- foo\n",
            'expectedColumn' => 4,
        ];

        yield 'an item behind comment lines starts its own line' => [
            'yaml' => <<<'YAML'
                # c
                - foo

                YAML,
            'expectedColumn' => 2,
        ];
    }

    #[DataProvider('provideParseCountsTheCommentColumnFromTheColumnOfTheItemCases')]
    public function testParseCountsTheCommentColumnFromTheColumnOfTheItem(string $yaml, int $firstLineColumn): void
    {
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlNull::class);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlSequence::class),
            [YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => $firstLineColumn],
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            "Behind the indicator\nContinued",
            $item->value->trailingComment?->text,
            'A comment line aligned in the file should continue the comment behind the indicator.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, firstLineColumn: int}>
     */
    public static function provideParseCountsTheCommentColumnFromTheColumnOfTheItemCases(): iterable
    {
        yield 'an inner item of `- - # c`, which starts behind the outer indicator' => [
            'yaml' => <<<'YAML'
                - # Behind the indicator
                    # Continued

                YAML,
            'firstLineColumn' => 2,
        ];

        yield 'an indented item' => [
            'yaml' => <<<'YAML'
                  - # Behind the indicator
                    # Continued

                YAML,
            'firstLineColumn' => 0,
        ];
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

    public function testParseHandsTheLineCommentToTheValueAndFindsTheIndicatorBehindIt(): void
    {
        $value = new YamlNull();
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
        $this->assertSame(
            'A comment',
            $item->value->lineComment?->text,
            'The comment line above the indicator should describe the value.',
        );
        $this->assertNull($item->lineComment, 'The item should give the comment line above it to its value.');
        $this->assertNull($item->trailingComment, 'The trailing comment belongs to the value, not to the item.');
        $this->assertSame("foo\n", (string) $item->value->yaml, 'The indicator should be cut off the content line.');
    }

    /**
     * A scalar reads the comment lines in front of it, so "Above the value" belongs to the scalar. The item keeps
     * "Above the indicator", because a node holds only one line comment and the scalar's own comment would replace it.
     */
    public function testParseKeepsTheCommentAboveTheIndicatorWhenTheScalarHasItsOwn(): void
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
                # Above the indicator
                -
                  # Above the value
                  foo

                YAML, setLength: true),
            $this->createStub(YamlSequence::class),
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            'Above the indicator',
            $item->lineComment?->text,
            'A value opening with comment lines of its own should leave the item its comment.',
        );
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueNodeClass
     */
    #[DataProvider('provideParseHandsTheCommentAboveTheTagToTheValueCases')]
    public function testParseHandsTheCommentAboveTheTagToTheValue(string $valueNodeClass, string $valueYaml): void
    {
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('parsesUnclaimedTags')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($valueNodeClass);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml("# Above the indicator\n-\n  # Above the tag\n  !t\n  ".$valueYaml."\n", setLength: true),
            $this->createStub(YamlSequence::class),
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            'Above the tag',
            $item->value->lineComment?->text,
            'The value should hold the comment lines above its tag.',
        );
        $this->assertSame(
            'Above the indicator',
            $item->lineComment?->text,
            'The item should keep the comment lines above the indicator.',
        );
    }

    /**
     * @return iterable<string, array{valueNodeClass: class-string<YamlNode<mixed>>, valueYaml: string}>
     */
    public static function provideParseHandsTheCommentAboveTheTagToTheValueCases(): iterable
    {
        yield 'a scalar' => [
            'valueNodeClass' => YamlString::class,
            'valueYaml' => 'foo',
        ];

        yield 'a block mapping' => [
            'valueNodeClass' => YamlMapping::class,
            'valueYaml' => 'a: 1',
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueNodeClass
     */
    #[DataProvider('provideParseHandsTheLineCommentToABlockCollectionThatOpensWithCommentsCases')]
    public function testParseHandsTheLineCommentToABlockCollectionThatOpensWithComments(string $valueNodeClass): void
    {
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($valueNodeClass);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml(<<<'YAML'
                # Above the indicator
                -
                  # Above the first entry
                  a: 1

                YAML, setLength: true),
            $this->createStub(YamlSequence::class),
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            'Above the indicator',
            $item->value->lineComment?->text,
            'A block collection should get the comment lines above the indicator, because its first entry has its own.',
        );
        $this->assertNull($item->lineComment, 'The item should give the comment lines above it to its value.');
    }

    /**
     * @return iterable<string, array{valueNodeClass: class-string<YamlNode<mixed>>}>
     */
    public static function provideParseHandsTheLineCommentToABlockCollectionThatOpensWithCommentsCases(): iterable
    {
        yield 'block mapping' => [
            'valueNodeClass' => YamlMapping::class,
        ];

        yield 'block sequence' => [
            'valueNodeClass' => YamlSequence::class,
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueNodeClass
     */
    #[DataProvider('provideParseHandsTheCommentBehindTheIndicatorToTheValueCases')]
    public function testParseHandsTheCommentBehindTheIndicatorToTheValue(
        string $yaml,
        string $valueNodeClass,
        string $expectedComment,
        string $expectedValueYaml,
    ): void {
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($valueNodeClass);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlSequence::class));

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            $expectedComment,
            $item->value->trailingComment?->text,
            'The comment behind the indicator should be the trailing comment of the value.',
        );
        $this->assertNull(
            $item->trailingComment,
            'The item should give the comment behind the indicator to its value.',
        );
        $this->assertSame(
            $expectedValueYaml,
            (string) $item->value->yaml,
            'The value should start on the line below the comment.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     valueNodeClass: class-string<YamlNode<mixed>>,
     *     expectedComment: string,
     *     expectedValueYaml: string
     * }>
     */
    public static function provideParseHandsTheCommentBehindTheIndicatorToTheValueCases(): iterable
    {
        yield 'block mapping' => [
            'yaml' => <<<'YAML'
                - # Behind the indicator
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedComment' => 'Behind the indicator',
            'expectedValueYaml' => "  a: 1\n",
        ];

        yield 'block sequence' => [
            'yaml' => <<<'YAML'
                - # Behind the indicator
                  - a

                YAML,
            'valueNodeClass' => YamlSequence::class,
            'expectedComment' => 'Behind the indicator',
            'expectedValueYaml' => "  - a\n",
        ];

        yield 'indented indicator' => [
            'yaml' => <<<'YAML'
                  - # Behind the indicator
                    a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedComment' => 'Behind the indicator',
            'expectedValueYaml' => "    a: 1\n",
        ];

        yield 'empty value' => [
            'yaml' => "- # Behind the indicator\n",
            'valueNodeClass' => YamlNull::class,
            'expectedComment' => 'Behind the indicator',
            'expectedValueYaml' => '',
        ];

        yield 'comment over more than one line' => [
            'yaml' => <<<'YAML'
                - # Behind the indicator
                  # and below it
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedComment' => "Behind the indicator\nand below it",
            'expectedValueYaml' => "  a: 1\n",
        ];

        yield 'comment above the first entry' => [
            'yaml' => <<<'YAML'
                - # Behind the indicator
                   # Above the first entry
                   a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedComment' => 'Behind the indicator',
            'expectedValueYaml' => "   # Above the first entry\n   a: 1\n",
        ];
    }

    public function testParseReadsTheCommentBehindTheIndicatorOnlyInsideTheItem(): void
    {
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlNull::class);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml(<<<'YAML'
                    - # Behind the indicator
                      # Outside the item

                YAML)->newFromSelf(0, 29),
            $this->createStub(YamlSequence::class),
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            'Behind the indicator',
            $item->value->trailingComment?->text,
            'The comment behind the indicator should end where the YAML string of the item ends.',
        );
    }

    public function testParseKeepsTheCommentBehindTheIndicatorForAScalarOnALaterLine(): void
    {
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml(<<<'YAML'
                - # Behind the indicator
                  foo # Behind the value

                YAML, setLength: true),
            $this->createStub(YamlSequence::class),
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            'Behind the indicator',
            $item->trailingComment?->text,
            'A scalar can have its own trailing comment, so the item should keep the comment behind the indicator.',
        );
        $this->assertSame(
            "  foo # Behind the value\n",
            (string) $item->value->yaml,
            'The value should start on the line below the comment.',
        );
    }

    public function testParseDetectsTheValueBehindItsTag(): void
    {
        $value = new YamlNull();

        $flowParser = $this->createMock(NodeParserInterface::class);
        $flowParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => str_starts_with(trim((string) $yaml), '['),
        );
        $flowParser->method('parsesUnclaimedTags')->willReturn(true);
        $flowParser->method('willReturn')->willReturn($value::class);
        $flowParser->expects($this->once())->method('parse')->willReturn($value);

        $catchAllParser = $this->createMock(NodeParserInterface::class);
        $catchAllParser->method('supports')->willReturn(true);
        $catchAllParser->method('parsesUnclaimedTags')->willReturn(true);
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

    /**
     * @param class-string<YamlNode<mixed>> $valueNodeClass
     */
    #[DataProvider('provideParseRecordsHowTheItemIsSpacedCases')]
    public function testParseRecordsHowTheItemIsSpaced(
        string $yaml,
        string $valueNodeClass,
        SequenceItemFormat $expectedFormat,
    ): void {
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('parsesUnclaimedTags')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($valueNodeClass);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlSequence::class));

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($item->format),
            'The whitespace around the item should be recorded.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     valueNodeClass: class-string<YamlNode<mixed>>,
     *     expectedFormat: SequenceItemFormat,
     * }>
     */
    public static function provideParseRecordsHowTheItemIsSpacedCases(): iterable
    {
        yield 'value behind the indicator' => [
            'yaml' => "- a\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat(),
        ];

        yield 'spaces behind the indicator' => [
            'yaml' => "  -   a\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withSpacesBeforeValue(3),
        ];

        yield 'anchor and tag behind the indicator' => [
            'yaml' => "- &x !t b\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat(),
        ];

        yield 'spaces between the anchor and the tag' => [
            'yaml' => "- &x  !t b\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withSpacesBetweenProperties(2),
        ];

        yield 'tag below the anchor and scalar below the tag' => [
            'yaml' => <<<'YAML'
                - &x
                  !t
                  b

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()
                ->withLineBreaksBetweenProperties(1)
                ->withLineBreaksBeforeValue(1),
        ];

        yield 'blank lines in front' => [
            'yaml' => "\n  \n- a\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withBlankLinesBefore(2),
        ];

        yield 'blank lines in front of the comment lines' => [
            'yaml' => <<<'YAML'

                # c

                - a

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withBlankLinesBefore(1),
        ];

        yield 'scalar below the indicator' => [
            'yaml' => <<<'YAML'
                -
                  a

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'scalar below the indicator and a blank line' => [
            'yaml' => "-  \n\n    a\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeValue(2)->withSpacesBeforeValue(4),
        ];

        yield 'scalar spanning lines below the indicator' => [
            'yaml' => <<<'YAML'
                -
                  a

                    b

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'block mapping below the indicator' => [
            'yaml' => <<<'YAML'
                -
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new SequenceItemFormat(),
        ];

        yield 'scalar below a comment behind the indicator' => [
            'yaml' => <<<'YAML'
                - # c
                  a

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'scalar below a comment behind the indicator and a blank line' => [
            'yaml' => "- # c\n\n     a\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeValue(2)->withSpacesBeforeValue(5),
        ];

        yield 'tag below a comment behind the indicator' => [
            'yaml' => <<<'YAML'
                - # c
                  !t a

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeProperties(1),
        ];

        yield 'block mapping below its tag below the indicator' => [
            'yaml' => <<<'YAML'
                -
                  !t
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeProperties(1),
        ];

        yield 'block mapping below its tag below a comment behind the indicator' => [
            'yaml' => <<<'YAML'
                - # c
                  !t
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new SequenceItemFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withIsValueTrailingCommentBehindIndicator(true),
        ];

        yield 'block mapping below a comment behind its tag' => [
            'yaml' => <<<'YAML'
                - !t # c
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new SequenceItemFormat(),
        ];

        yield 'block mapping below a comment behind its tag below the indicator' => [
            'yaml' => <<<'YAML'
                -
                  !t # c
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeProperties(1),
        ];

        yield 'empty value below its tag below a comment behind the indicator' => [
            'yaml' => <<<'YAML'
                - # c
                  !t

                YAML,
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new SequenceItemFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withIsValueTrailingCommentBehindIndicator(true),
        ];

        yield 'no value behind a comment behind the indicator' => [
            'yaml' => "- # c\n",
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new SequenceItemFormat()->withIsValueTrailingCommentBehindIndicator(true),
        ];

        yield 'comment lines of the value below the indicator' => [
            'yaml' => <<<'YAML'
                -

                  # c
                  a

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'comment lines of the value behind its tag' => [
            'yaml' => <<<'YAML'
                - !t # c
                  a

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];

        yield 'scalar below its tag below comment lines' => [
            'yaml' => <<<'YAML'
                -

                  # c

                  !t
                  a

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'block mapping below its tag below comment lines' => [
            'yaml' => <<<'YAML'
                -
                  # c
                  !t
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new SequenceItemFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'empty value below its tag' => [
            'yaml' => <<<'YAML'
                -
                  !t

                YAML,
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeProperties(1),
        ];

        yield 'comment lines of the value below its tag' => [
            'yaml' => <<<'YAML'
                - !t
                  # c
                    a

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(4)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];

        yield 'scalar below its tag and a blank line' => [
            'yaml' => "- !t\n\n  a\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeValue(2),
        ];

        yield 'tag in front of the value' => [
            'yaml' => "- !t a\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat(),
        ];

        yield 'no value behind a tag and a comment' => [
            'yaml' => "- !t # c\n",
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new SequenceItemFormat(),
        ];

        yield 'scalar below two blank lines' => [
            'yaml' => "-\n\n\n  a\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeValue(3),
        ];

        yield 'no value' => [
            'yaml' => "-\n",
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new SequenceItemFormat(),
        ];

        yield 'tag on the indicator line' => [
            'yaml' => <<<'YAML'
                -  !t
                  a

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withSpacesBeforeProperties(2)->withLineBreaksBeforeValue(1),
        ];

        yield 'spaces behind the indicator in front of a scalar' => [
            'yaml' => "-   a\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withSpacesBeforeValue(3),
        ];

        yield 'scalar below its tag and a blank line at the usual column' => [
            'yaml' => <<<'YAML'
                - !t

                  b

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeValue(2),
        ];

        yield 'block mapping behind spaces behind the indicator, whose format holds the column' => [
            'yaml' => <<<'YAML'
                -   a: 1
                    b: 2

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new SequenceItemFormat(),
        ];
    }

    #[DataProvider('provideParseCountsTheGapsFromTheColumnOfTheIndicatorCases')]
    public function testParseCountsTheGapsFromTheColumnOfTheIndicator(
        string $yaml,
        SequenceItemFormat $expectedFormat,
    ): void {
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('parsesUnclaimedTags')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlSequence::class),
            [YamlSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 2],
        );

        $this->assertInstanceOf(YamlSequenceItem::class, $item);
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($item->format),
            'A value two columns right of the indicator in the file should stand at the usual indentation.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedFormat: SequenceItemFormat}>
     */
    public static function provideParseCountsTheGapsFromTheColumnOfTheIndicatorCases(): iterable
    {
        yield 'value below its tag' => [
            'yaml' => <<<'YAML'
                  - !t
                      a

                YAML,
            'expectedFormat' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'value below its comment lines' => [
            'yaml' => <<<'YAML'
                  - !t
                      # c
                      a

                YAML,
            'expectedFormat' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];
    }
}
