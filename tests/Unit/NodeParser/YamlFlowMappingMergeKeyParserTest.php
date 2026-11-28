<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\AbstractFlowMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\YamlAliasParser;
use YamlSurgeon\NodeParser\YamlBooleanParser;
use YamlSurgeon\NodeParser\YamlFlowMappingMergeKeyParser;
use YamlSurgeon\NodeParser\YamlNullParser;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowMappingMergeKeyParser::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(AbstractFlowMappingKeyValuePairParser::class)]
#[UsesClass(YamlFlowMappingMergeKey::class)]
#[UsesClass(YamlReference::class)]
final class YamlFlowMappingMergeKeyParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testGetPriority(): void
    {
        $this->assertSame(
            DefaultPriority::FLOW_MAPPING_MERGE_KEY_PARSER,
            new YamlFlowMappingMergeKeyParser()->getPriority(),
        );
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlFlowMappingMergeKey::class, new YamlFlowMappingMergeKeyParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlFlowMappingMergeKeyParser()->parsesUnclaimedTags(),
            'The parser is reached through getParser() alone, so it should take no unclaimed tag.',
        );
    }

    public function testReadKeyThrowsErrorWithoutTheNodeParserCollection(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            'YamlFlowMappingKeyValuePairParser requires the node parser collection to be set.',
        );

        new \ReflectionMethod(AbstractFlowMappingKeyValuePairParser::class, 'readKey')->invoke(
            new YamlFlowMappingMergeKeyParser(),
            $this->createStub(YamlReference::class),
            $this->createStub(YamlReference::class),
            null,
        );
    }

    public function testParseCreatesAMergeKeyWithTheSpacingOfTheEntry(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('<<');
        $stringParser = $this->createStub(YamlStringParser::class);
        $stringParser->method('supports')->willReturn(true);
        $stringParser->method('parse')->willReturn($keyNode);

        $valueParser = $this->createStub(YamlAliasParser::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlAlias::class);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $this->createStub(YamlNumberParser::class)],
            [YamlString::class, $stringParser],
        ]);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $parent = $this->createStub(YamlFlowMapping::class);
        $yaml = $this->createYaml(' << :  *base ', setLength: true);

        $mergeKey = new YamlFlowMappingMergeKeyParser()->setNodeParsers($nodeParsers)->parse($yaml, $parent);

        $this->assertInstanceOf(YamlFlowMappingMergeKey::class, $mergeKey);
        $this->assertSame($parent, $mergeKey->parent, 'The flow mapping should be the parent of the merge key.');
        $this->assertSame($yaml, $mergeKey->yaml, 'The merge key should cover its whole entry.');
        $this->assertInstanceOf(YamlAlias::class, $mergeKey->value);
        $this->assertSame('*base', (string) $mergeKey->value->yaml, 'The value should be cut out of its spacing.');
        $this->assertSame(
            get_object_vars(new FlowMappingKeyValuePairFormat()
                ->withSpacesBefore(1)
                ->withSpacesBeforeColon(1)
                ->withSpacesBeforeValue(2)),
            get_object_vars($mergeKey->format),
            'The spacing around the key and the value should be recorded.',
        );
    }
}
