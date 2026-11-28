<?php

declare(strict_types=1);

namespace Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\AbstractMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlAliasParser;
use YamlSurgeon\NodeParser\YamlBooleanParser;
use YamlSurgeon\NodeParser\YamlMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\YamlMappingParser;
use YamlSurgeon\NodeParser\YamlNullParser;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\Tests\Unit\NodeParser\CreateYamlTrait;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(AbstractMappingKeyValuePairParser::class)]
#[CoversClass(YamlMappingKeyValuePairParser::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(Tag::class)]
#[UsesClass(YamlMappingKeyValuePair::class)]
#[UsesClass(YamlString::class)]
#[UsesClass(YamlNumber::class)]
#[UsesClass(NumberFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlStringParser::class)]
#[UsesClass(YamlMappingParser::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(MappingKeyValuePairFormat::class)]
#[UsesClass(YamlNull::class)]
final class YamlMappingKeyValuePairParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $parser = new YamlMappingKeyValuePairParser();

        $this->assertInstanceOf(NodeParserInterface::class, $parser);
    }

    public function testGetPriority(): void
    {
        $this->assertSame(
            DefaultPriority::MAPPING_KEY_VALUE_PAIR_PARSER,
            new YamlMappingKeyValuePairParser()->getPriority(),
        );
    }

    public function testSupportsShouldAlwaysReturnFalse(): void
    {
        $parser = new YamlMappingKeyValuePairParser();

        // @phpstan-ignore method.impossibleType
        $this->assertFalse($parser->supports($this->createStub(YamlReference::class)));
    }

    public function testWillReturn(): void
    {
        $this->assertSame(
            YamlMappingKeyValuePair::class,
            new YamlMappingKeyValuePairParser()->willReturn(),
        );
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlMappingKeyValuePairParser()->parsesUnclaimedTags(),
            'The parser is reached through getParser() alone, so it should take no unclaimed tag.',
        );
    }

    public function testParseThrowsErrorIfProvidedYamlReferenceHasNoLength(): void
    {
        $parser = new YamlMappingKeyValuePairParser();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlMappingKeyValuePairParser requires the length of yaml reference to be set.',
        );

        $parser->parse($this->createYaml('Not relevant', setLength: false), $this->createStub(YamlMapping::class));
    }

    /**
     * @param null|YamlNode<mixed> $parent
     */
    #[DataProvider('provideParseThrowsErrorIfParentIsNotAYamlMappingCases')]
    public function testParseThrowsErrorIfParentIsNotAYamlMapping(?YamlNode $parent): void
    {
        $parser = new YamlMappingKeyValuePairParser();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlMappingKeyValuePairParser can only be parsed with a parent of type YamlMapping.',
        );

        $parser->parse($this->createYaml('Not relevant', setLength: true), $parent);
    }

    /**
     * @return iterable<string, array{parent: null|YamlNode<mixed>}>
     */
    public static function provideParseThrowsErrorIfParentIsNotAYamlMappingCases(): iterable
    {
        yield 'no parent' => [
            'parent' => null,
        ];

        yield 'a document as the parent' => [
            'parent' => self::createStub(YamlDocument::class),
        ];

        yield 'another node as the parent' => [
            'parent' => self::createStub(YamlNode::class),
        ];
    }

    public function testParseThrowsErrorIfNodeParsersAreNotSet(): void
    {
        $parser = new YamlMappingKeyValuePairParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('YamlMappingKeyValuePairParser requires the node parser collection to be set.');

        $parser->parse($this->createYaml('Not relevant', setLength: true), $this->createStub(YamlMapping::class));
    }

    #[DataProvider('provideParseThrowsErrorIfTheFirstLineHasNoUnquotedColonCases')]
    public function testParseThrowsErrorIfTheFirstLineHasNoUnquotedColon(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlMapping::class));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsErrorIfTheFirstLineHasNoUnquotedColonCases(): iterable
    {
        yield 'the only colon is inside a quoted scalar' => [
            'yaml' => '"foo: bar" baz',
            'expectedMessage' => 'Can not parse mapping key of "\"foo: bar\" baz". Not valid YAML.',
        ];

        yield 'the only colon is inside a comment' => [
            'yaml' => 'foo # bar: baz',
            'expectedMessage' => 'Can not parse mapping key of "foo # bar: baz". Not valid YAML.',
        ];
    }

    #[DataProvider('provideParseThrowsErrorIfTheQuotedKeyIsNeverClosedCases')]
    public function testParseThrowsErrorIfTheQuotedKeyIsNeverClosed(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlMapping::class));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsErrorIfTheQuotedKeyIsNeverClosedCases(): iterable
    {
        yield 'single quote' => [
            'yaml' => "'foo: bar",
            'expectedMessage' => 'Can not parse mapping key of "\\\'foo: bar". Quoted key is never closed.',
        ];

        yield 'double quote' => [
            'yaml' => '"foo: bar',
            'expectedMessage' => 'Can not parse mapping key of "\"foo: bar". Quoted key is never closed.',
        ];

        yield 'an escaped quote in front of the colon' => [
            'yaml' => "'foo'' bar: baz",
            'expectedMessage' => 'Can not parse mapping key of "\\\'foo\\\'\\\' bar: baz". Quoted key is never closed.',
        ];

        yield 'closed quote later on the line' => [
            'yaml' => '"foo: \'bar: baz\': qux',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping key of "\"foo: \'bar: baz\': qux". Quoted key is never closed.
                MESSAGE,
        ];
    }

    public function testParseThrowsErrorIfNoKeyParserAcceptsTheKey(): void
    {
        $yamlNumberParser = $this->createMock(YamlNumberParser::class);
        $yamlNumberParser->expects($this->once())->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(false);

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Can not parse mapping key "foo".');

        $parser->parse($this->createYaml('foo: bar', setLength: true), $this->createStub(YamlMapping::class));
    }

    public function testParseSelectsNumberParser(): void
    {
        $notAllowedKeyValue = null; // Used to early exit the parse method

        $keyNode = $this->createStub(YamlNumber::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn($notAllowedKeyValue);
        $yamlNumberParser = $this->createMock(YamlNumberParser::class);
        $yamlNumberParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlNumberParser->expects($this->once())->method('parse')->willReturn($keyNode);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->never())->method('supports');

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            <<<'MESSAGE'
                Can not parse mapping key "foo". A key has to be a string or an integer. Quote the key instead.
                """
                foo: bar"""
                MESSAGE,
        );

        $parser->parse($this->createYaml('foo: bar', setLength: true), $this->createStub(YamlMapping::class));
    }

    #[DataProvider('provideParseThrowsErrorOnInvalidKeyTypeCases')]
    public function testParseThrowsErrorOnInvalidKeyType(mixed $notAllowedKeyValue): void
    {
        $keyNode = $this->createStub(YamlNumber::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn($notAllowedKeyValue);
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(true);
        $yamlNumberParser->method('parse')->willReturn($keyNode);

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection($yamlNumberParser, $this->createStub(YamlStringParser::class)),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse mapping key "foo". A key has to be a string or an integer. Quote the key instead.
            """
            foo: bar"""
            MESSAGE);

        $parser->parse($this->createYaml('foo: bar', setLength: true), $this->createStub(YamlMapping::class));
    }

    /**
     * @return iterable<string, array{notAllowedKeyValue: mixed}>
     */
    public static function provideParseThrowsErrorOnInvalidKeyTypeCases(): iterable
    {
        yield 'null' => [
            'notAllowedKeyValue' => null,
        ];

        yield 'float' => [
            'notAllowedKeyValue' => 24.0,
        ];
    }

    public function testParseSelectsStringParser(): void
    {
        $notAllowedKeyValue = null; // Used to early exit the parse method

        $keyNode = $this->createStub(YamlNumber::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn($notAllowedKeyValue);
        $yamlNumberParser = $this->createMock(YamlNumberParser::class);
        $yamlNumberParser->expects($this->once())->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            <<<'MESSAGE'
                Can not parse mapping key "foo". A key has to be a string or an integer. Quote the key instead.
                """
                foo: bar"""
                MESSAGE,
        );

        $parser->parse($this->createYaml('foo: bar', setLength: true), $this->createStub(YamlMapping::class));
    }

    #[DataProvider('provideParseThrowsErrorOnNonStringAndNonIntegerKeyCases')]
    public function testParseThrowsErrorOnNonStringAndNonIntegerKey(
        string $yaml,
        bool $nullParserSupportsKey,
        string $expectedMessage,
    ): void {
        $nullNode = $this->createStub(YamlNull::class);
        $nullNode->method(PropertyHook::get('data'))->willReturn(null);
        $yamlNullParser = $this->createMock(YamlNullParser::class);
        $yamlNullParser->expects($this->once())->method('supports')->willReturn($nullParserSupportsKey);
        $yamlNullParser->expects($nullParserSupportsKey ? $this->once() : $this->never())->method('parse')
            ->willReturn($nullNode)
        ;

        // The match arm stops at the first parser that claims the key, so the boolean parser is only asked once the
        // null parser has declined
        $booleanNode = $this->createStub(YamlBoolean::class);
        $booleanNode->method(PropertyHook::get('data'))->willReturn(true);
        $yamlBooleanParser = $this->createMock(YamlBooleanParser::class);
        $yamlBooleanParser
            ->expects($nullParserSupportsKey ? $this->never() : $this->once())
            ->method('supports')
            ->willReturn(true)
        ;
        $yamlBooleanParser->expects($nullParserSupportsKey ? $this->never() : $this->once())->method('parse')
            ->willReturn($booleanNode)
        ;

        $yamlNumberParser = $this->createMock(YamlNumberParser::class);
        $yamlNumberParser->expects($this->never())->method('supports');
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->never())->method('supports');

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection(
            $yamlNumberParser,
            $yamlStringParser,
            $yamlNullParser,
            $yamlBooleanParser,
        ));

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlMapping::class));
    }

    /**
     * @return iterable<string, array{yaml: string, nullParserSupportsKey: bool, expectedMessage: string}>
     */
    public static function provideParseThrowsErrorOnNonStringAndNonIntegerKeyCases(): iterable
    {
        yield 'null key' => [
            'yaml' => "null: 1\n",
            'nullParserSupportsKey' => true,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping key "null". A key has to be a string or an integer. Quote the key instead.
                """
                null: 1
                """
                MESSAGE,
        ];

        yield 'true key' => [
            'yaml' => "true: 1\n",
            'nullParserSupportsKey' => false,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping key "true". A key has to be a string or an integer. Quote the key instead.
                """
                true: 1
                """
                MESSAGE,
        ];

        yield 'false key' => [
            'yaml' => "false: 1\n",
            'nullParserSupportsKey' => false,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping key "false". A key has to be a string or an integer. Quote the key instead.
                """
                false: 1
                """
                MESSAGE,
        ];
    }

    public function testParseSelectsStringParserForAKeyThatOpensWithTheExplicitKeyIndicator(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('? a');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(false);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createMock(YamlStringParser::class);
        $valueParser->expects($this->once())->method('supports')->willReturn(true);
        $valueParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $keyValuePair = $parser->parse(
            $this->createYaml('? a: b', setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            '? a',
            $keyValuePair->key,
            'A "? " in front of a key is an ordinary character, so the string parser has to parse it even though it '
            .'declines the key itself.',
        );
    }

    public function testParseSelectsStringParserForAValueThatOpensWithTheExplicitKeyIndicatorOnTheKeysLine(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);
        $yamlStringParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $nodeParsers->expects($this->never())->method('getIterator');

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $keyValuePair = $parser->parse(
            $this->createYaml('foo: ? bar', setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertNotNull($keyValuePair->value->yaml);
        $this->assertSame(
            '? bar',
            (string) $keyValuePair->value->yaml,
            'A value that shares the line of its key can not open a complex mapping, so the string parser is picked '
            .'for it without asking the detection.',
        );
    }

    #[DataProvider('provideParseSelectsStringParserForASequenceEntryIndicatorOnTheKeysLineCases')]
    public function testParseSelectsStringParserForASequenceEntryIndicatorOnTheKeysLine(
        string $yaml,
        string $expectedValueYaml,
    ): void {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);
        $yamlStringParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $nodeParsers->expects($this->never())->method('getIterator');

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $keyValuePair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertNotNull($keyValuePair->value->yaml);
        $this->assertSame(
            $expectedValueYaml,
            (string) $keyValuePair->value->yaml,
            'A value that shares the line of its key can not open a block sequence, so the string parser is picked '
                .'for it without asking the detection.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedValueYaml: string}>
     */
    public static function provideParseSelectsStringParserForASequenceEntryIndicatorOnTheKeysLineCases(): iterable
    {
        yield 'value behind the indicator' => [
            'yaml' => 'foo: - bar',
            'expectedValueYaml' => '- bar',
        ];

        yield 'lone indicator' => [
            'yaml' => 'foo: -',
            'expectedValueYaml' => '-',
        ];
    }

    public function testParseDetectsTheValueParserForAnExplicitKeyIndicatorOnItsOwnLine(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);
        $yamlStringParser->expects($this->never())->method('willReturn');

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createMock(YamlStringParser::class);
        $valueParser->expects($this->once())->method('supports')->willReturn(true);
        $valueParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $keyValuePair = $parser->parse(
            $this->createYaml("foo:\n? bar\n", setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertNotNull($keyValuePair->value->yaml);
        $this->assertSame(
            "? bar\n",
            (string) $keyValuePair->value->yaml,
            'A value that starts its own line goes through the detection, which routes an explicit key indicator to '
            .'the mapping parser.',
        );
    }

    public function testParseThrowsErrorOnAnEmptyKey(): void
    {
        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse mapping key of ": 2". A mapping key can not be empty.
            """
            : 2"""
            MESSAGE);

        $parser->parse($this->createYaml(': 2', setLength: true), $this->createStub(YamlMapping::class));
    }

    #[DataProvider('provideParseReadsAKeyThatStartsWithTheAliasIndicatorAsAnAliasCases')]
    public function testParseReadsAKeyThatStartsWithTheAliasIndicatorAsAnAlias(
        string $yaml,
        string $expectedAliasYaml,
    ): void {
        $yamlNumberParser = $this->createMock(YamlNumberParser::class);
        $yamlNumberParser->expects($this->never())->method('supports');
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->never())->method('supports');
        $yamlAliasParser = $this->createMock(YamlAliasParser::class);
        $yamlAliasParser->method('willReturn')->willReturn(YamlAlias::class);
        $yamlAliasParser->expects($this->never())->method('parse');
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers = $this->createNodeParserCollection(
            $yamlNumberParser,
            $yamlStringParser,
            yamlAliasParser: $yamlAliasParser,
        );
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlMapping::class));

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertNotNull($pair->keyAlias, 'A key that starts with the alias indicator should be an alias.');
        $this->assertSame(
            $expectedAliasYaml,
            (string) $pair->keyAlias->yaml,
            'The alias should get the key without the whitespace around it.',
        );
        $this->assertSame($pair, $pair->keyAlias->parent, 'The pair should be the parent of its alias.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedAliasYaml: string}>
     */
    public static function provideParseReadsAKeyThatStartsWithTheAliasIndicatorAsAnAliasCases(): iterable
    {
        yield 'alias' => [
            'yaml' => "*k: v\n",
            'expectedAliasYaml' => '*k',
        ];

        yield 'alias with a space before the colon' => [
            'yaml' => "*k : v\n",
            'expectedAliasYaml' => '*k',
        ];

        yield 'indented alias' => [
            'yaml' => "  *k: v\n",
            'expectedAliasYaml' => '*k',
        ];

        yield 'lone indicator, which the alias parser refuses' => [
            'yaml' => "*: v\n",
            'expectedAliasYaml' => '*',
        ];

        yield 'indicator with a space behind it, which the alias parser refuses' => [
            'yaml' => "* k: v\n",
            'expectedAliasYaml' => '* k',
        ];
    }

    public function testParseReadsAKeyBehindATagThatStartsWithTheAliasIndicatorAsAString(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('*k');
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('parse')->willReturnCallback(
            function (YamlReference $keyYaml) use ($keyNode): YamlString {
                $this->assertSame(
                    '*k',
                    trim((string) $keyYaml),
                    'The string parser should read the key behind its tag.',
                );

                return $keyNode;
            },
        );
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers = $this->createNodeParserCollection($this->createStub(YamlNumberParser::class), $yamlStringParser);
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse(
            $this->createYaml("!!str *k: v\n", setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertNull($pair->keyAlias, 'An alias can not carry a tag, so the tag makes the key a string.');
        $this->assertSame('*k', $pair->key, 'The key should be the text behind the tag.');
    }

    #[DataProvider('provideParseThrowsErrorOnAColonInAnUnquotedValueCases')]
    public function testParseThrowsErrorOnAColonInAnUnquotedValue(string $yaml, string $expectedMessage): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlMapping::class));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsErrorOnAColonInAnUnquotedValueCases(): iterable
    {
        yield 'a plain value carrying a mapping colon' => [
            'yaml' => 'foo: a: b',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. A colon can not be used in an unquoted mapping value.
                """
                foo: a: b"""
                MESSAGE,
        ];

        yield 'behind an explicit key indicator, which starts nothing here' => [
            'yaml' => 'foo: ? a: b',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. A colon can not be used in an unquoted mapping value.
                """
                foo: ? a: b"""
                MESSAGE,
        ];

        yield 'behind a sequence entry indicator, which starts nothing here either' => [
            'yaml' => 'foo: - a: b',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. A colon can not be used in an unquoted mapping value.
                """
                foo: - a: b"""
                MESSAGE,
        ];

        yield 'in front of a comment' => [
            'yaml' => 'foo: a: b # c',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. A colon can not be used in an unquoted mapping value.
                """
                foo: a: b # c"""
                MESSAGE,
        ];

        yield 'behind a \'#\' sign without a space in front, which opens no comment' => [
            'yaml' => 'foo: a#b: c',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. A colon can not be used in an unquoted mapping value.
                """
                foo: a#b: c"""
                MESSAGE,
        ];
    }

    #[DataProvider('provideParseKeepsTheColonOfAFlowCollectionValueCases')]
    public function testParseKeepsTheColonOfAFlowCollectionValue(string $yaml, string $expectedValueYaml): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(YamlStringParser::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $keyValuePair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertNotNull($keyValuePair->value->yaml);
        $this->assertSame(
            $expectedValueYaml,
            (string) $keyValuePair->value->yaml,
            'A flow collection carries its colons inside its brackets, so the value keeps them.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedValueYaml: string}>
     */
    public static function provideParseKeepsTheColonOfAFlowCollectionValueCases(): iterable
    {
        yield 'a flow mapping' => [
            'yaml' => 'foo: {a: b}',
            'expectedValueYaml' => '{a: b}',
        ];

        yield 'a flow sequence' => [
            'yaml' => 'foo: [a: b]',
            'expectedValueYaml' => '[a: b]',
        ];
    }

    #[DataProvider('provideParseKeepsTheColonOfACommentOrAQuotedScalarSpanningLinesCases')]
    public function testParseKeepsTheColonOfACommentOrAQuotedScalarSpanningLines(
        string $yaml,
        string $expectedValueYaml,
    ): void {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(YamlStringParser::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $keyValuePair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertNotNull($keyValuePair->value->yaml);
        $this->assertSame(
            $expectedValueYaml,
            (string) $keyValuePair->value->yaml,
            'A colon in a comment or inside quotes opens no mapping, so the value keeps it.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedValueYaml: string}>
     */
    public static function provideParseKeepsTheColonOfACommentOrAQuotedScalarSpanningLinesCases(): iterable
    {
        yield 'a comment behind a plain value' => [
            'yaml' => 'foo: 1 # TODO: raise',
            'expectedValueYaml' => '1 # TODO: raise',
        ];

        yield 'a comment that ends with the colon' => [
            'yaml' => 'foo: b # c:',
            'expectedValueYaml' => 'b # c:',
        ];

        yield 'a comment behind a quoted value' => [
            'yaml' => "foo: 'x' # c: d",
            'expectedValueYaml' => "'x' # c: d",
        ];

        yield 'a single-quoted value spanning lines' => [
            'yaml' => <<<'YAML'
                foo: 'x: y
                  z'

                YAML,
            'expectedValueYaml' => "'x: y\n  z'\n",
        ];

        yield 'a double-quoted value spanning lines' => [
            'yaml' => <<<'YAML'
                foo: "x: y
                  z"

                YAML,
            'expectedValueYaml' => "\"x: y\n  z\"\n",
        ];
    }

    public function testParseKeepsASequenceEntryIndicatorInsideAQuotedValueSpanningLines(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createMock(YamlStringParser::class);
        $valueParser->expects($this->once())->method('supports')->willReturn(true);
        $valueParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $keyValuePair = $parser->parse(
            $this->createYaml("foo: \"bar\n- baz\"\n", setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertNotNull($keyValuePair->value->yaml);
        $this->assertSame(
            "\"bar\n- baz\"\n",
            (string) $keyValuePair->value->yaml,
            'A quoted value spanning lines owns the "-" of its continuation, so the whole scalar stays the value.',
        );
    }

    #[DataProvider('provideParseThrowsErrorIfASequenceEntryFollowsAScalarValueCases')]
    public function testParseThrowsErrorIfASequenceEntryFollowsAScalarValue(
        string $yaml,
        string $expectedMessage,
    ): void {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlMapping::class));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsErrorIfASequenceEntryFollowsAScalarValueCases(): iterable
    {
        yield 'entry on the line below the value' => [
            'yaml' => <<<'YAML'
                foo: bar
                - baz

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. Invalid mixing of scalar value with block sequence start indicator.
                """
                foo: bar
                - baz
                """
                MESSAGE,
        ];

        yield 'entry without a value of its own' => [
            'yaml' => <<<'YAML'
                foo: bar
                -

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. Invalid mixing of scalar value with block sequence start indicator.
                """
                foo: bar
                -
                """
                MESSAGE,
        ];

        yield 'entry further down the block' => [
            'yaml' => <<<'YAML'
                foo: bar
                  more of the value
                - baz

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. Invalid mixing of scalar value with block sequence start indicator.
                """
                foo: bar
                  more of the value
                - baz
                """
                MESSAGE,
        ];

        yield 'quoted value that closes on the key\'s line' => [
            'yaml' => <<<'YAML'
                foo: "bar"
                - baz

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. Invalid mixing of scalar value with block sequence start indicator.
                """
                foo: "bar"
                - baz
                """
                MESSAGE,
        ];

        yield 'indented key and entry' => [
            'yaml' => <<<'YAML'
                    foo: bar
                    - baz

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping value. Invalid mixing of scalar value with block sequence start indicator.
                """
                    foo: bar
                    - baz
                """
                MESSAGE,
        ];
    }

    #[DataProvider('provideParsePassesTheCorrectValueYamlOnBlockSequenceValuesCases')]
    public function testParsePassesTheCorrectValueYamlOnBlockSequenceValues(
        string $yaml,
        string $expectedValue,
    ): void {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createMock(YamlStringParser::class);
        $valueParser->expects($this->once())->method('supports')->willReturn(true);
        $valueParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);
        $valueParser->expects($this->never())->method('parse');
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $keyValuePair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlMapping::class));

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            $expectedValue,
            (string) $keyValuePair->value->yaml,
            'The value node should cover the correct value YAML.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedValue: string}>
     */
    public static function provideParsePassesTheCorrectValueYamlOnBlockSequenceValuesCases(): iterable
    {
        yield 'key without a value' => [
            'yaml' => <<<'YAML'
                foo:
                - baz

                YAML,
            'expectedValue' => "- baz\n",
        ];

        yield 'key with a trailing comment' => [
            'yaml' => <<<'YAML'
                foo: # A comment is no value
                - baz

                YAML,
            'expectedValue' => "- baz\n",
        ];

        yield 'value on a single line' => [
            'yaml' => 'foo: bar',
            'expectedValue' => 'bar',
        ];

        yield 'dash without whitespace behind it' => [
            'yaml' => <<<'YAML'
                foo: bar
                -1

                YAML,
            'expectedValue' => "bar\n-1\n",
        ];

        yield 'entry indented deeper than the key' => [
            'yaml' => <<<'YAML'
                foo: bar
                  - baz

                YAML,
            'expectedValue' => "bar\n  - baz\n",
        ];

        yield 'line that is no dash at all' => [
            'yaml' => <<<'YAML'
                foo: bar
                b

                YAML,
            'expectedValue' => "bar\nb\n",
        ];

        yield 'key line that looks like a sequence entry itself' => [
            'yaml' => <<<'YAML'
                - foo: bar
                b

                YAML,
            'expectedValue' => "bar\nb\n",
        ];
    }

    #[DataProvider('provideParseCases')]
    public function testParse(
        string $yaml,
        int $expectedKeyStartIndex,
        int $expectedKeyLength,
        int $expectedValueStartIndex,
        int $expectedValueLength,
    ): void {
        // These tests always parse the key with the string parser
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);

        // The string parser for the key is mocked, because its result does not matter here and YamlStringParserTest
        // covers it. This test only checks that the key detection finds the right start and end index.
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('Not part of this test');
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturnCallback(
            function (YamlReference $yaml, ?YamlNode $parent) use (
                $expectedKeyStartIndex,
                $expectedKeyLength,
                $keyNode,
            ): YamlString {
                $this->assertNull($parent, 'Mapping keys should be parsed without providing a parent node.');
                $this->assertSame(
                    $expectedKeyStartIndex,
                    $yaml->start,
                    'Key YAMl should have the expected start index.',
                );
                $this->assertSame(
                    $expectedKeyLength,
                    $yaml->length,
                    'Key YAMl should have the expected length.',
                );

                return $keyNode;
            }
        );

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);

        // We use a different parser for the value to make sure the value is not actually parsed but only lazily
        // instantiated.
        // This works because for the key, the key value parser is directly requesting the number and string parser via
        // the `getParser` method (mocked by the `createNodeParserCollection` method), while, for the value, it
        // iterates over all available parsers via the `getIterator` method, which we then mock here.
        $valueParser = $this->createMock(YamlStringParser::class);
        $valueParser->expects($this->once())->method('supports')->willReturn(true);
        $valueParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);
        $valueParser->expects($this->never())->method('parse');
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([
            $valueParser,
        ]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $yamlReference = $this->createYaml($yaml, setLength: true);
        $keyValuePair = $parser->parse($yamlReference, $this->createStub(YamlMapping::class));

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame('Not part of this test', $keyValuePair->key, 'Key should be parsed.');

        $value = $keyValuePair->value;
        $this->assertSame(
            $keyValuePair,
            $value->parent,
            'Value node should have the mapping key value pair as parent',
        );
        $this->assertTrue(
            new \ReflectionObject($value)->isUninitializedLazyObject($value),
            'Value should not be parsed yet.',
        );
        $this->assertNotNull($value->yaml);
        $this->assertSame(
            $expectedValueStartIndex,
            $value->yaml->start,
            'Value YAMl should have the expected start index.',
        );
        $this->assertSame(
            $expectedValueLength,
            $value->yaml->length,
            'Value YAMl should have the expected length.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedKeyStartIndex: int,
     *     expectedKeyLength: int,
     *     expectedValueStartIndex: int,
     *     expectedValueLength: int,
     * }>
     */
    public static function provideParseCases(): iterable
    {
        yield 'a key with a space and no value behind its colon' => [
            'yaml' => 'foo: ',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 3,
            'expectedValueStartIndex' => 5,
            'expectedValueLength' => 0,
        ];

        yield 'a key with a value' => [
            'yaml' => 'foo: bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 3,
            'expectedValueStartIndex' => 5,
            'expectedValueLength' => 3,
        ];

        // The colon is the last character of the first line, so there is no following character to look at
        yield 'a key with nothing behind its colon' => [
            'yaml' => 'foo:',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 3,
            'expectedValueStartIndex' => 4,
            'expectedValueLength' => 0,
        ];

        // The first line ends on a quote, which must not be read as the start of a quoted key
        yield 'a key with a quoted value' => [
            'yaml' => "foo: 'bar'",
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 3,
            'expectedValueStartIndex' => 5,
            'expectedValueLength' => 5,
        ];

        yield 'a key holding spaces' => [
            'yaml' => 'key with spaces: bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 15,
            'expectedValueStartIndex' => 17,
            'expectedValueLength' => 3,
        ];

        yield 'a key with spaces in front of its colon' => [
            'yaml' => 'key with spaces  : bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 17,
            'expectedValueStartIndex' => 19,
            'expectedValueLength' => 3,
        ];

        yield 'a key holding tabs' => [
            'yaml' => "key\twith\ttabs: bar",
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 13,
            'expectedValueStartIndex' => 15,
            'expectedValueLength' => 3,
        ];

        yield 'a plain key holding a single quote' => [
            'yaml' => 'it\'s: bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 4,
            'expectedValueStartIndex' => 6,
            'expectedValueLength' => 3,
        ];

        yield 'a plain key and value holding double quotes' => [
            'yaml' => 'a"b: c"d',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 3,
            'expectedValueStartIndex' => 5,
            'expectedValueLength' => 3,
        ];

        yield 'an indented key' => [
            'yaml' => '  foo:',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 5,
            'expectedValueStartIndex' => 6,
            'expectedValueLength' => 0,
        ];

        yield 'an indented single-quoted key holding a colon' => [
            'yaml' => '  \'f:oo\': bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 8,
            'expectedValueStartIndex' => 10,
            'expectedValueLength' => 3,
        ];

        yield 'a single-quoted key holding a colon' => [
            'yaml' => '\'f:oo\': bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 6,
            'expectedValueStartIndex' => 8,
            'expectedValueLength' => 3,
        ];

        yield 'a single-quoted key holding two single quotes and a colon' => [
            'yaml' => '\'f\'\'oo: bar\': baz',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 12,
            'expectedValueStartIndex' => 14,
            'expectedValueLength' => 3,
        ];

        yield 'a double-quoted key holding a colon, with spaces behind its own colon' => [
            'yaml' => '"fo:o":    bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 6,
            'expectedValueStartIndex' => 11,
            'expectedValueLength' => 3,
        ];

        yield 'a plain key holding backslashes' => [
            'yaml' => 'fo\\\o:    bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 5,
            'expectedValueStartIndex' => 10,
            'expectedValueLength' => 3,
        ];

        yield 'a plain key ending in a backslash' => [
            'yaml' => 'fo\: bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 3,
            'expectedValueStartIndex' => 5,
            'expectedValueLength' => 3,
        ];

        yield 'a double-quoted key holding an escaped backslash in front of a colon' => [
            'yaml' => '"fo\\\:o":    bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 8,
            'expectedValueStartIndex' => 13,
            'expectedValueLength' => 3,
        ];

        yield 'a key holding a colon without a space behind it' => [
            'yaml' => 'http://example.com/path: bar',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 23,
            'expectedValueStartIndex' => 25,
            'expectedValueLength' => 3,
        ];

        yield 'a tab behind the colon' => [
            'yaml' => "foo:\tbar",
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 3,
            'expectedValueStartIndex' => 5,
            'expectedValueLength' => 3,
        ];

        yield 'a quoted key holding what looks like a comment' => [
            'yaml' => '"a # b": c',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 7,
            'expectedValueStartIndex' => 9,
            'expectedValueLength' => 1,
        ];

        yield 'a \'#\' sign without a space in front, which opens no comment' => [
            'yaml' => 'a#b: c',
            'expectedKeyStartIndex' => 0,
            'expectedKeyLength' => 3,
            'expectedValueStartIndex' => 5,
            'expectedValueLength' => 1,
        ];
    }

    public function testParseHandsTheLineCommentToTheValueAndFindsTheKeyBehindIt(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createMock(YamlStringParser::class);
        $valueParser->expects($this->once())->method('supports')->willReturn(true);
        $valueParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml(<<<'YAML'
                # A comment
                foo: bar

                YAML, setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame('foo', $keyValuePair->key, 'The key should be read from the first content line.');
        $this->assertSame(
            'A comment',
            $keyValuePair->value->lineComment?->text,
            'The comment line above the key should belong to the value.',
        );
        $this->assertNull($keyValuePair->lineComment, 'The pair should give the comment line above it to its value.');
        $this->assertNull(
            $keyValuePair->trailingComment,
            'A trailing comment belongs to the value, not to the key value pair.',
        );
        $this->assertSame("bar\n", (string) $keyValuePair->value->yaml, 'The value region should start behind the key.');
    }

    /**
     * A scalar reads the comment lines in front of it, so "Above the value" belongs to the scalar. The pair keeps
     * "Above the key", because a node holds only one line comment and the scalar's own comment would replace it.
     */
    public function testParseKeepsTheCommentAboveTheKeyWhenTheScalarHasItsOwn(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml(<<<'YAML'
                # Above the key
                foo:
                  # Above the value
                  bar

                YAML, setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            'Above the key',
            $keyValuePair->lineComment?->text,
            'A scalar with its own comment lines should leave the pair the comment lines above the key.',
        );
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueNodeClass
     */
    #[DataProvider('provideParseHandsTheCommentAboveTheTagToTheValueCases')]
    public function testParseHandsTheCommentAboveTheTagToTheValue(string $valueNodeClass, string $valueYaml): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('parsesUnclaimedTags')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($valueNodeClass);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml("# Above the key\nfoo:\n  # Above the tag\n  !t\n  ".$valueYaml."\n", setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            'Above the tag',
            $keyValuePair->value->lineComment?->text,
            'The value should hold the comment lines above its tag.',
        );
        $this->assertSame(
            'Above the key',
            $keyValuePair->lineComment?->text,
            'The pair should keep the comment lines above the key.',
        );
    }

    /**
     * @return iterable<string, array{valueNodeClass: class-string<YamlNode<mixed>>, valueYaml: string}>
     */
    public static function provideParseHandsTheCommentAboveTheTagToTheValueCases(): iterable
    {
        yield 'a scalar' => [
            'valueNodeClass' => YamlString::class,
            'valueYaml' => 'bar',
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
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($valueNodeClass);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml(<<<'YAML'
                # Above the key
                foo:
                  # Above the first entry
                  a: 1

                YAML, setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            'Above the key',
            $keyValuePair->value->lineComment?->text,
            'A block collection should get the comment lines above the key, because its first entry reads its own.',
        );
        $this->assertNull($keyValuePair->lineComment, 'The pair should give the comment lines above it to its value.');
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
    #[DataProvider('provideParseHandsTheCommentBehindTheKeyToTheValueCases')]
    public function testParseHandsTheCommentBehindTheKeyToTheValue(
        string $yaml,
        string $valueNodeClass,
        string $expectedComment,
        string $expectedValueYaml,
    ): void {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($valueNodeClass);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            $expectedComment,
            $keyValuePair->value->trailingComment?->text,
            'The comment behind the key should be the trailing comment of the value.',
        );
        $this->assertNull(
            $keyValuePair->trailingComment,
            'The pair should give the comment behind the key to its value.',
        );
        $this->assertSame(
            $expectedValueYaml,
            (string) $keyValuePair->value->yaml,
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
    public static function provideParseHandsTheCommentBehindTheKeyToTheValueCases(): iterable
    {
        yield 'block mapping' => [
            'yaml' => <<<'YAML'
                foo: # Behind the key
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedComment' => 'Behind the key',
            'expectedValueYaml' => "  a: 1\n",
        ];

        yield 'block sequence' => [
            'yaml' => <<<'YAML'
                foo: # Behind the key
                  - a

                YAML,
            'valueNodeClass' => YamlSequence::class,
            'expectedComment' => 'Behind the key',
            'expectedValueYaml' => "  - a\n",
        ];

        yield 'empty value' => [
            'yaml' => "foo: # Behind the key\n",
            'valueNodeClass' => YamlNull::class,
            'expectedComment' => 'Behind the key',
            'expectedValueYaml' => '',
        ];

        yield 'comment over more than one line' => [
            'yaml' => <<<'YAML'
                foo: # Behind the key
                     # and below it
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedComment' => "Behind the key\nand below it",
            'expectedValueYaml' => "  a: 1\n",
        ];

        yield 'comment above the first entry' => [
            'yaml' => <<<'YAML'
                foo: # Behind the key
                  # Above the first entry
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedComment' => 'Behind the key',
            'expectedValueYaml' => "  # Above the first entry\n  a: 1\n",
        ];
    }

    public function testParseReadsTheCommentBehindTheKeyOnlyInsideThePair(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlNull::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml(<<<'YAML'
                foo: # Behind the key
                     # Outside the pair

                YAML)->newFromSelf(0, 22),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            'Behind the key',
            $keyValuePair->value->trailingComment?->text,
            'The comment behind the key should end where the YAML string of the pair ends.',
        );
    }

    /**
     * In `- foo: # c` the pair starts behind the indicator, so the '#' sign of its comment sits two columns further
     * right in the file than in the YAML string of the pair. The comment line below is aligned in the file.
     */
    public function testParseCountsTheColumnOfTheCommentBehindTheKeyFromTheColumnOfThePair(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlNull::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml(<<<'YAML'
                foo: # Behind the key
                       # Continued

                YAML, setLength: true),
            $this->createStub(YamlMapping::class),
            [YamlMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => 2],
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            "Behind the key\nContinued",
            $keyValuePair->value->trailingComment?->text,
            'A comment line aligned in the file should continue the comment behind the key.',
        );
    }

    public function testParseDetectsTheValueBehindItsTag(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $stringParser = $this->createStub(YamlStringParser::class);
        $stringParser->method('supports')->willReturn(true);
        $stringParser->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $this->createStub(YamlNumberParser::class)],
            [YamlString::class, $stringParser],
            [YamlMapping::class, $this->createStub(YamlMappingParser::class)],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([]);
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

        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$flowParser, $catchAllParser]),
        );

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml('foo: !Foo [1, 2]', setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            '!Foo',
            $keyValuePair->value->tag?->name,
            'Detection has to see through a tag, or `foo: !Foo [1, 2]` would stay a plain scalar.',
        );

        new \ReflectionClass($keyValuePair->value)->initializeLazyObject($keyValuePair->value);
    }

    public function testParseKeepsTheCommentBehindTheKeyForAScalarOnALaterLine(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml(<<<'YAML'
                foo: # Behind the key
                  bar # Behind the value

                YAML, setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            'Behind the key',
            $keyValuePair->trailingComment?->text,
            'A scalar can have its own trailing comment, so the pair should keep the comment behind the key.',
        );
        $this->assertSame(
            "  bar # Behind the value\n",
            (string) $keyValuePair->value->yaml,
            'The value should start on the line below the comment.',
        );
    }

    public function testParseRulesOutABlockScalarForTheKeyAndRelaysTheParentIndentToTheValue(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [YamlStringParser::OPTION_NO_BLOCK_SCALAR => true],
            )
            ->willReturn($keyNode)
        ;

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createMock(YamlStringParser::class);
        $valueParser->expects($this->once())->method('supports')->willReturn(true);
        $valueParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);
        $valueParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlStringParser::OPTION_FIRST_LINE_COLUMN => 5,
                    YamlStringParser::OPTION_PARENT_INDENT => 4,
                    YamlMappingKeyValuePairParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlMappingKeyValuePairParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlMappingKeyValuePairParser::OPTION_CAN_CONTAIN_TAG => true,
                ],
            )
            ->willReturn(new YamlString('bar'))
        ;
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml('foo: bar', setLength: true),
            $this->createStub(YamlMapping::class),
            [YamlStringParser::OPTION_PARENT_INDENT => 4],
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        new \ReflectionClass($keyValuePair->value)->initializeLazyObject($keyValuePair->value);
    }

    public function testParseRelaysThePossibleAnchorsToTheValue(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createMock(YamlStringParser::class);
        $valueParser->expects($this->once())->method('supports')->willReturn(true);
        $valueParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);
        $valueParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlStringParser::OPTION_FIRST_LINE_COLUMN => 5,
                    YamlMappingKeyValuePairParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlMappingKeyValuePairParser::OPTION_CAN_CONTAIN_TAG => true,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                    YamlMappingKeyValuePairParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base'],
                ],
            )
            ->willReturn(new YamlString('bar'))
        ;
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml('foo: bar', setLength: true),
            $this->createStub(YamlMapping::class),
            [YamlMappingKeyValuePairParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base']],
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        new \ReflectionClass($keyValuePair->value)->initializeLazyObject($keyValuePair->value);
    }

    public function testParseReadsAKeyWhoseLineHoldsNothingButAnAnchorAsHavingNoValueOnIt(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $value = new YamlNull();
        $valueParser = $this->createMock(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($value::class);
        $valueParser->expects($this->once())->method('parse')
            ->with($this->callback(static fn (YamlReference $yaml): bool => (string) $yaml === "- web\n"))
            ->willReturn($value)
        ;
        // The value has to go through detection. Otherwise `foo: &shared` with entries under it would read as the
        // plain scalar "- web", the way a value that really shares its key's line does.
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml("foo: &shared\n- web\n", setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            'shared',
            $keyValuePair->value->anchor?->name,
            'The anchor ends up on the value, which is the sequence written under the key.',
        );

        new \ReflectionClass($keyValuePair->value)->initializeLazyObject($keyValuePair->value);
    }

    public function testParseStillRejectsASequenceEntryBehindAnAnchoredValueOnTheKeysLine(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            <<<'MESSAGE'
                Can not parse mapping value. Invalid mixing of scalar value with block sequence start indicator.
                """
                foo: &base bar
                - c
                """
                MESSAGE,
        );

        // A second block, so that the pair does not start where the YAML does, and a value the anchor does not use up
        $parser->parse(
            $this->createYaml("a: 1\nfoo: &base bar\n- c\n")->newFromSelf(5, 20),
            $this->createStub(YamlMapping::class),
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideParsePassesTheValuesColumnOnCases')]
    public function testParsePassesTheValuesColumnOn(
        string $yaml,
        array $options,
        int $expectedColumn,
        bool $expectedAnchor,
    ): void {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createMock(YamlStringParser::class);
        $valueParser->expects($this->once())->method('supports')->willReturn(true);
        $valueParser->expects($this->exactly(2))->method('willReturn')->willReturn(YamlString::class);
        $valueParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlStringParser::OPTION_FIRST_LINE_COLUMN => $expectedColumn,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                    YamlMappingKeyValuePairParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlMappingKeyValuePairParser::OPTION_CAN_CONTAIN_ANCHOR => $expectedAnchor,
                    YamlMappingKeyValuePairParser::OPTION_CAN_CONTAIN_TAG => true,
                ],
            )
            ->willReturn(new YamlString('bar'))
        ;
        $nodeParsers->expects($this->once())->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlMapping::class),
            $options,
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        new \ReflectionClass($keyValuePair->value)->initializeLazyObject($keyValuePair->value);
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     options: array<string, mixed>,
     *     expectedColumn: int,
     *     expectedAnchor: bool,
     * }>
     */
    public static function provideParsePassesTheValuesColumnOnCases(): iterable
    {
        yield 'value on the key line' => [
            'yaml' => 'foo: bar',
            'options' => [],
            'expectedColumn' => 5,
            'expectedAnchor' => true,
        ];

        yield 'value behind more than one space' => [
            'yaml' => 'foo:    bar',
            'options' => [],
            'expectedColumn' => 8,
            'expectedAnchor' => true,
        ];

        yield 'value on the next line starts at the beginning of its line' => [
            'yaml' => <<<'YAML'
                foo:
                  bar

                YAML,
            'options' => [],
            'expectedColumn' => 0,
            'expectedAnchor' => false,
        ];

        yield 'value of a pair behind a sequence indicator counts from the column of the pair' => [
            'yaml' => 'foo: bar',
            'options' => [YamlMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => 2],
            'expectedColumn' => 7,
            'expectedAnchor' => true,
        ];

        yield 'a pair behind comment lines starts its own line' => [
            'yaml' => <<<'YAML'
                # c
                foo: bar
                YAML,
            'options' => [YamlMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => 2],
            'expectedColumn' => 5,
            'expectedAnchor' => true,
        ];
    }

    public function testParseCutsATagOffTheKeyAndLetsItPickTheKeyParser(): void
    {
        $numberParser = $this->createStub(YamlNumberParser::class);
        $numberParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => ctype_digit(trim((string) $yaml)),
        );
        $numberParser->method('parse')->willReturnCallback(
            static fn (YamlReference $yaml): YamlNumber => new YamlNumber((int) trim((string) $yaml)),
        );
        $stringParser = new YamlStringParser();
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $numberParser],
            [YamlString::class, $stringParser],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([$stringParser]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse($this->createYaml('!!str 1: v', setLength: true), $this->createStub(YamlMapping::class));

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertSame('1', $pair->key, 'A "!!str" on the key makes it the string it asks for, not the number.');
        $this->assertSame('!!str', $pair->keyTag?->name, 'The pair should hold the tag that was cut off its key.');
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    public function testParseRulesOutABlockScalarForAKeyBehindATagAsWell(): void
    {
        $stringParser = new YamlStringParser();
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $this->createStub(YamlNumberParser::class)],
            [YamlString::class, $stringParser],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([$stringParser]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse($this->createYaml('!!str |: v', setLength: true), $this->createStub(YamlMapping::class));

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertSame(
            '|',
            $pair->key,
            'A block scalar can never be a mapping key, whether a tag is written in front of it or not.',
        );
    }

    public function testParseHandsAClaimedKeyTagToItsClaimant(): void
    {
        $numberParser = $this->createStub(YamlNumberParser::class);
        $numberParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => ctype_digit(trim((string) $yaml)),
        );
        $numberParser->method('parse')->willReturnCallback(
            static fn (YamlReference $yaml): YamlNumber => new YamlNumber((int) trim((string) $yaml)),
        );
        $stringParser = new YamlStringParser();
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $numberParser],
            [YamlString::class, $stringParser],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([$numberParser]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse($this->createYaml('!!int 1: v', setLength: true), $this->createStub(YamlMapping::class));

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertSame(1, $pair->key, 'A claimed tag on a key should hand the key to the parser that claims it.');
    }

    public function testParseReadsAKeyBehindAnUnclaimedTagAsAString(): void
    {
        $numberParser = $this->createStub(YamlNumberParser::class);
        $numberParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => ctype_digit(trim((string) $yaml)),
        );
        $numberParser->method('parse')->willReturnCallback(
            static fn (YamlReference $yaml): YamlNumber => new YamlNumber((int) trim((string) $yaml)),
        );
        $stringParser = $this->createStub(YamlStringParser::class);
        $stringParser->method('supports')->willReturn(true);
        $stringParser->method('willReturn')->willReturn(YamlString::class);
        $stringParser->method('parse')->willReturnCallback(
            static fn (YamlReference $yaml): YamlString => new YamlString(trim((string) $yaml)),
        );
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $numberParser],
            [YamlString::class, $stringParser],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse($this->createYaml('!Foo 1: v', setLength: true), $this->createStub(YamlMapping::class));

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertSame('1', $pair->key, 'An unclaimed tag on a key should make the key a string.');
        $this->assertSame('!Foo', $pair->keyTag?->name, 'The pair should still hold the tag that was written.');
    }

    public function testParseThrowsOnAKeyThatIsNothingButATag(): void
    {
        $nodeParsers = $this->createStub(NodeParserCollection::class);

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse mapping key of "!Foo: v". A mapping key can not be empty.
            """
            !Foo: v"""
            MESSAGE);

        $parser->parse($this->createYaml('!Foo: v', setLength: true), $this->createStub(YamlMapping::class));
    }

    #[DataProvider('provideParseReadsAnEmptyKeyBehindATagCases')]
    public function testParseReadsAnEmptyKeyBehindATag(string $yaml, int $expectedSpacesBeforeKey): void
    {
        $stringParser = $this->createStub(YamlStringParser::class);
        $stringParser->method('supports')->willReturn(true);
        $stringParser->method('willReturn')->willReturn(YamlString::class);
        $stringParser->method('parse')->willReturnCallback(
            static fn (YamlReference $yaml): YamlString => new YamlString(trim((string) $yaml)),
        );
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $this->createStub(YamlNumberParser::class)],
            [YamlString::class, $stringParser],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlMapping::class));

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertSame('', $pair->key, 'A tag on nothing in front of the colon should make the key empty.');
        $this->assertSame(
            $expectedSpacesBeforeKey,
            $pair->format->spacesBeforeKey,
            'The spaces between the tag and the colon should be the gap behind the tag.',
        );
        $this->assertSame(
            0,
            $pair->format->spacesBeforeColon,
            'The spaces should not count in front of the colon too.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedSpacesBeforeKey: int}>
     */
    public static function provideParseReadsAnEmptyKeyBehindATagCases(): iterable
    {
        yield 'one space' => [
            'yaml' => '!!str : v',
            'expectedSpacesBeforeKey' => 1,
        ];

        yield 'several spaces' => [
            'yaml' => '!!str   : v',
            'expectedSpacesBeforeKey' => 3,
        ];
    }

    /**
     * The provisional cut this parser makes to look at a value has to see through a tag, or neither indicator would
     * be recognized behind one.
     */
    #[DataProvider('provideParseSelectsStringParserForAnIndicatorBehindATagOnTheKeysLineCases')]
    public function testParseSelectsStringParserForAnIndicatorBehindATagOnTheKeysLine(
        string $yaml,
        string $expectedValueYaml,
    ): void {
        $stringParser = new YamlStringParser();
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $this->createStub(YamlNumberParser::class)],
            [YamlString::class, $stringParser],
            [YamlMapping::class, new YamlMappingParser($this->createStub(BlockParserInterface::class))],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlMapping::class));

        $this->assertNotNull($pair->value->yaml);
        $this->assertSame(
            $expectedValueYaml,
            (string) $pair->value->yaml,
            'Neither indicator starts anything on a key\'s line, a tag written in front of it changing nothing.',
        );
        $this->assertSame('!Foo', $pair->value->tag?->name, 'The value should carry the tag that was cut off it.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedValueYaml: string}>
     */
    public static function provideParseSelectsStringParserForAnIndicatorBehindATagOnTheKeysLineCases(): iterable
    {
        yield 'the sequence entry indicator' => [
            'yaml' => 'foo: !Foo - bar',
            'expectedValueYaml' => '- bar',
        ];

        yield 'the explicit key indicator' => [
            'yaml' => 'foo: !Foo ? bar',
            'expectedValueYaml' => '? bar',
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueNodeClass
     */
    #[DataProvider('provideParseRecordsHowThePairIsSpelledCases')]
    public function testParseRecordsHowThePairIsSpelled(
        string $yaml,
        string $valueNodeClass,
        MappingKeyValuePairFormat $expectedFormat,
    ): void {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $yamlNumberParser = $this->createStub(YamlNumberParser::class);
        $yamlNumberParser->method('supports')->willReturn(false);
        $yamlStringParser = $this->createMock(YamlStringParser::class);
        $yamlStringParser->expects($this->once())->method('supports')->willReturn(true);
        $yamlStringParser->expects($this->once())->method('parse')->willReturn($keyNode);

        $nodeParsers = $this->createNodeParserCollection($yamlNumberParser, $yamlStringParser);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('parsesUnclaimedTags')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($valueNodeClass);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $keyValuePair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $keyValuePair);
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($keyValuePair->format),
            'The quoting of the key and the whitespace around the pair should be recorded.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     valueNodeClass: class-string<YamlNode<mixed>>,
     *     expectedFormat: MappingKeyValuePairFormat,
     * }>
     */
    public static function provideParseRecordsHowThePairIsSpelledCases(): iterable
    {
        yield 'plain key' => [
            'yaml' => "foo: bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'spaces around the colon' => [
            'yaml' => "foo  :   bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withSpacesBeforeColon(2)->withSpacesBeforeValue(3),
        ];

        yield 'indented key' => [
            'yaml' => "  foo: bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'double-quoted key' => [
            'yaml' => "\"foo\": bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withKeyType(StringType::DOUBLE_QUOTED),
        ];

        yield 'single-quoted key' => [
            'yaml' => "'foo' : bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withKeyType(StringType::SINGLE_QUOTED)
                ->withSpacesBeforeColon(1),
        ];

        yield 'key that only starts with a quoted scalar' => [
            'yaml' => "'a' b: c\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'blank lines in front' => [
            'yaml' => "\n  \nfoo: bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withBlankLinesBefore(2),
        ];

        yield 'blank lines in front of the comment lines' => [
            'yaml' => <<<'YAML'

                # c

                foo: bar

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withBlankLinesBefore(1),
        ];

        yield 'scalar below the key' => [
            'yaml' => <<<'YAML'
                foo:
                  bar

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'scalar below the key and a blank line' => [
            'yaml' => "foo:  \n\n    bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(2)->withSpacesBeforeValue(4),
        ];

        yield 'scalar spanning lines below the key' => [
            'yaml' => <<<'YAML'
                foo:
                  bar

                    baz

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'block mapping below the key' => [
            'yaml' => <<<'YAML'
                foo:
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'scalar below a comment behind the key' => [
            'yaml' => <<<'YAML'
                foo: # c
                  bar

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'scalar below a comment behind the key and a blank line' => [
            'yaml' => "foo: # c\n\n     bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(2)->withSpacesBeforeValue(5),
        ];

        yield 'tag below a comment behind the key' => [
            'yaml' => <<<'YAML'
                foo: # c
                  !t
                   bar

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(3),
        ];

        yield 'block mapping below its tag below the key' => [
            'yaml' => <<<'YAML'
                foo:
                  !t
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeProperties(1),
        ];

        yield 'block mapping below its tag below a comment behind the key' => [
            'yaml' => <<<'YAML'
                foo: # c
                  !t
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withIsValueTrailingCommentBehindKey(true),
        ];

        yield 'empty value below its tag below a comment behind the key' => [
            'yaml' => <<<'YAML'
                foo: # c
                  !t

                YAML,
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withIsValueTrailingCommentBehindKey(true),
        ];

        yield 'no value behind a comment behind the key' => [
            'yaml' => "foo: # c\n",
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withIsValueTrailingCommentBehindKey(true),
        ];

        yield 'comment lines of the value below the key' => [
            'yaml' => <<<'YAML'
                foo:

                  # c
                  bar

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'scalar below its tag below comment lines' => [
            'yaml' => <<<'YAML'
                foo:

                  # c

                  !t
                  bar

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'block mapping below its tag below comment lines' => [
            'yaml' => <<<'YAML'
                foo:
                  # c
                  !t
                  a: 1

                YAML,
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'empty value below its tag' => [
            'yaml' => <<<'YAML'
                foo:
                  !t

                YAML,
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1),
        ];

        yield 'comment lines of the value below its tag' => [
            'yaml' => <<<'YAML'
                foo: !t
                  # c
                    bar

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(4)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];

        yield 'scalar below its tag and a blank line' => [
            'yaml' => "foo: !t\n\n  bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(2),
        ];

        yield 'scalar below two blank lines' => [
            'yaml' => "foo:\n\n\n  bar\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(3),
        ];

        yield 'no value' => [
            'yaml' => "foo:\n",
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'tag on the key line' => [
            'yaml' => <<<'YAML'
                foo:  !t
                  bar

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withSpacesBeforeProperties(2)
                ->withLineBreaksBeforeValue(1),
        ];

        yield 'a space in front of the colon and spaces behind it' => [
            'yaml' => "a :   1\n",
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withSpacesBeforeColon(1)->withSpacesBeforeValue(3),
        ];

        yield 'flow sequence indented below the key' => [
            'yaml' => <<<'YAML'
                a:
                    [1, 2]

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1)->withSpacesBeforeValue(4),
        ];

        yield 'scalar indented below its tag and a blank line' => [
            'yaml' => <<<'YAML'
                a: !t

                    b

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(2)->withSpacesBeforeValue(4),
        ];

        yield 'tag below the anchor and scalar below the tag' => [
            'yaml' => <<<'YAML'
                a: &x
                  !t
                  b

                YAML,
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBetweenProperties(1)
                ->withLineBreaksBeforeValue(1),
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueNodeClass
     * @param array<string, mixed>          $options
     */
    #[DataProvider('provideParseRecordsHowThePairIsSpelledAroundATagOfTheValueCases')]
    public function testParseRecordsHowThePairIsSpelledAroundATagOfTheValue(
        string $yaml,
        array $options,
        string $valueNodeClass,
        MappingKeyValuePairFormat $expectedFormat,
    ): void {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('foo');
        $keyParser = $this->createStub(YamlStringParser::class);
        $keyParser->method('supports')->willReturn(true);
        $keyParser->method('parsesUnclaimedTags')->willReturn(true);
        $keyParser->method('parse')->willReturn($keyNode);
        $valueParser = $this->createStub(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('parsesUnclaimedTags')->willReturn(true);
        $valueParser->method('willReturn')->willReturn($valueNodeClass);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $this->createStub(YamlNumberParser::class)],
            [YamlString::class, $keyParser],
            [YamlMapping::class, $this->createStub(YamlMappingParser::class)],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$valueParser]),
        );

        $parser = new YamlMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlMapping::class),
            $options,
        );

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($pair->format),
            'The whitespace around the tag and the place of the comment lines of the value should be recorded.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     options: array<string, mixed>,
     *     valueNodeClass: class-string<YamlNode<mixed>>,
     *     expectedFormat: MappingKeyValuePairFormat,
     * }>
     */
    public static function provideParseRecordsHowThePairIsSpelledAroundATagOfTheValueCases(): iterable
    {
        yield 'block mapping below a comment behind its tag' => [
            'yaml' => <<<'YAML'
                foo: !t # c
                  a: 1

                YAML,
            'options' => [],
            'valueNodeClass' => YamlMapping::class,
            'expectedFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'comment lines of the value behind its tag' => [
            'yaml' => <<<'YAML'
                foo: !t # c
                  bar

                YAML,
            'options' => [],
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];

        yield 'tag in front of the value' => [
            'yaml' => "foo: !t bar\n",
            'options' => [],
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'no value behind a tag and a comment' => [
            'yaml' => "foo: !t # c\n",
            'options' => [],
            'valueNodeClass' => YamlNull::class,
            'expectedFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'tag below a comment behind the colon' => [
            'yaml' => <<<'YAML'
                a: # c
                  !t b

                YAML,
            'options' => [],
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeProperties(1),
        ];

        yield 'anchor and tag in front of the value' => [
            'yaml' => "foo: &x !t bar\n",
            'options' => [],
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'value below its tag, in a pair whose line begins further left' => [
            'yaml' => <<<'YAML'
                  foo: !t
                      bar

                YAML,
            'options' => [YamlMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => 2],
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'value below its comment lines, in a pair whose line begins further left' => [
            'yaml' => <<<'YAML'
                  foo: !t
                      # c
                      bar

                YAML,
            'options' => [YamlMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => 2],
            'valueNodeClass' => YamlString::class,
            'expectedFormat' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];
    }

    private function createNodeParserCollection(
        YamlNumberParser $yamlNumberParser,
        YamlStringParser $yamlStringParser,
        ?YamlNullParser $yamlNullParser = null,
        ?YamlBooleanParser $yamlBooleanParser = null,
        ?YamlAliasParser $yamlAliasParser = null,
    ): MockObject&NodeParserCollection {
        // Only the tests about null and boolean keys care about these two, so they decline by default
        $yamlNullParser ??= $this->createStub(YamlNullParser::class);
        $yamlBooleanParser ??= $this->createStub(YamlBooleanParser::class);

        // An alias as key asks for the alias parser behind the four scalar parsers
        $getParserInvokedCount = $this->exactly($yamlAliasParser === null ? 4 : 5);
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($getParserInvokedCount)->method('getParser')->willReturnCallback(
            function (...$parameters) use (
                $getParserInvokedCount,
                $yamlNullParser,
                $yamlBooleanParser,
                $yamlNumberParser,
                $yamlStringParser,
                $yamlAliasParser,
            ) {
                // The parsers are requested in their detection priority order
                if ($getParserInvokedCount->numberOfInvocations() === 1) {
                    $this->assertCount(1, $parameters);
                    $this->assertSame(YamlNull::class, $parameters[0]);

                    return $yamlNullParser;
                }

                if ($getParserInvokedCount->numberOfInvocations() === 2) {
                    $this->assertCount(1, $parameters);
                    $this->assertSame(YamlBoolean::class, $parameters[0]);

                    return $yamlBooleanParser;
                }

                if ($getParserInvokedCount->numberOfInvocations() === 3) {
                    $this->assertCount(1, $parameters);
                    $this->assertSame(YamlNumber::class, $parameters[0]);

                    return $yamlNumberParser;
                }

                if ($getParserInvokedCount->numberOfInvocations() === 4) {
                    $this->assertCount(1, $parameters);
                    $this->assertSame(YamlString::class, $parameters[0]);

                    return $yamlStringParser;
                }

                if ($getParserInvokedCount->numberOfInvocations() === 5 && $yamlAliasParser !== null) {
                    $this->assertCount(1, $parameters);
                    $this->assertSame(YamlAlias::class, $parameters[0]);

                    return $yamlAliasParser;
                }

                throw new \RuntimeException('Wrong invocation count');
            },
        );

        return $nodeParsers;
    }
}
