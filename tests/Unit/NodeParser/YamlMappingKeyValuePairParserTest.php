<?php

declare(strict_types=1);

namespace Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlMappingKeyValuePairParser;
use YamlSurgeon\Tests\Unit\NodeParser\CreateYamlTrait;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlMappingKeyValuePairParser::class)]
#[UsesClass(YamlMappingKeyValuePair::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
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

    /**
     * @param null|YamlNode<mixed> $parent
     */
    #[DataProvider('provideParseThrowsErrorIfParentIsNotAYamlMappingCases')]
    public function testParseThrowsErrorIfParentIsNotAYamlMapping(?YamlNode $parent): void
    {
        $parser = new YamlMappingKeyValuePairParser();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlMappingKeyValuePairParser can only be parsed with a parent of type YamlMapping.',
        );

        $parser->parse($this->createStub(YamlReference::class), $parent);
    }

    /**
     * @return iterable<array{parent: null|YamlNode<mixed>}>
     */
    public static function provideParseThrowsErrorIfParentIsNotAYamlMappingCases(): iterable
    {
        yield [
            'parent' => null,
        ];

        yield [
            'parent' => self::createStub(YamlDocument::class),
        ];

        yield [
            'parent' => self::createStub(YamlNode::class),
        ];
    }

    public function testParseThrowsErrorIfNodeParsersAreNotSet(): void
    {
        $parser = new YamlMappingKeyValuePairParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('YamlMappingKeyValuePairParser requires the node parser collection to be set.');

        $parser->parse($this->createStub(YamlReference::class), $this->createStub(YamlMapping::class));
    }
}
