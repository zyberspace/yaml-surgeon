<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\AbstractMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\YamlAliasParser;
use YamlSurgeon\NodeParser\YamlBooleanParser;
use YamlSurgeon\NodeParser\YamlFlowMappingParser;
use YamlSurgeon\NodeParser\YamlMappingMergeKeyParser;
use YamlSurgeon\NodeParser\YamlNullParser;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlMappingMergeKeyParser::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(AbstractMappingKeyValuePairParser::class)]
#[UsesClass(YamlMappingMergeKey::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(MappingKeyValuePairFormat::class)]
final class YamlMappingMergeKeyParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::MAPPING_MERGE_KEY_PARSER, new YamlMappingMergeKeyParser()->getPriority());
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlMappingMergeKey::class, new YamlMappingMergeKeyParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlMappingMergeKeyParser()->parsesUnclaimedTags(),
            'The parser is reached through getParser() alone, so it should take no unclaimed tag.',
        );
    }

    public function testParseCreatesAMergeKeyThatHandsItsCommentsToTheValue(): void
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

        $parent = $this->createStub(YamlMapping::class);
        $yaml = $this->createYaml(<<<'YAML'
            # Defaults
            <<: *base

            YAML, setLength: true);

        $mergeKey = new YamlMappingMergeKeyParser()->setNodeParsers($nodeParsers)->parse($yaml, $parent);

        $this->assertInstanceOf(YamlMappingMergeKey::class, $mergeKey);
        $this->assertSame($parent, $mergeKey->parent, 'The mapping should be the parent of the merge key.');
        $this->assertSame($yaml, $mergeKey->yaml, 'The merge key should cover its whole block.');
        $this->assertInstanceOf(YamlAlias::class, $mergeKey->value);
        $this->assertSame("*base\n", (string) $mergeKey->value->yaml, 'The value should start behind the colon.');
        $this->assertSame(
            'Defaults',
            $mergeKey->value->lineComment?->text,
            'The comment line above the merge key should belong to its value, as it does for a pair.',
        );
        $this->assertNull($mergeKey->lineComment, 'The merge key should hand the comment line on to its value.');
    }

    public function testParseKeepsTheAnchorOnTheValue(): void
    {
        $keyNode = $this->createStub(YamlString::class);
        $keyNode->method(PropertyHook::get('data'))->willReturn('<<');
        $stringParser = $this->createStub(YamlStringParser::class);
        $stringParser->method('supports')->willReturn(true);
        $stringParser->method('parse')->willReturn($keyNode);

        $valueParser = $this->createStub(YamlFlowMappingParser::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlFlowMapping::class);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $this->createStub(YamlNumberParser::class)],
            [YamlString::class, $stringParser],
        ]);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$valueParser]));

        $mergeKey = new YamlMappingMergeKeyParser()->setNodeParsers($nodeParsers)->parse(
            $this->createYaml('<<: &defaults {a: 1}', setLength: true),
            $this->createStub(YamlMapping::class),
        );

        $this->assertInstanceOf(YamlMappingMergeKey::class, $mergeKey);
        $this->assertSame(
            'defaults',
            $mergeKey->value->anchor?->name,
            'An anchor on the line of the merge key should belong to the merged value, so an alias can find it.',
        );
        $this->assertSame('{a: 1}', (string) $mergeKey->value->yaml, 'The value should start behind the anchor.');
    }
}
