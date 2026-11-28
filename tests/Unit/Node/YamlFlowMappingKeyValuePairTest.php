<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowMappingKeyValuePair::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(Tag::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlString::class)]
final class YamlFlowMappingKeyValuePairTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlFlowMappingKeyValuePair1 = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlString,
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlString], $yamlFlowMappingKeyValuePair1->data);

        $yamlFlowMappingKeyValuePair2 = new YamlFlowMappingKeyValuePair(
            39,
            $yamlString,
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame([39, $yamlString], $yamlFlowMappingKeyValuePair2->data);
    }

    public function testSettingDataWithValidData(): void
    {
        $yamlNode1 = $this->createStub(YamlNode::class);
        $yamlNode2 = $this->createStub(YamlNode::class);

        $yamlFlowMappingKeyValuePair = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlNode1,
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlNode1], $yamlFlowMappingKeyValuePair->data);

        $yamlFlowMappingKeyValuePair->data = ['bar', $yamlNode2];
        $this->assertSame(['bar', $yamlNode2], $yamlFlowMappingKeyValuePair->data);
    }

    #[DataProvider('provideSettingDataWithInvalidDataThrowsErrorCases')]
    public function testSettingDataWithInvalidDataThrowsError(mixed $data, string $errorMessage): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlFlowMappingKeyValuePair = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlString,
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlString], $yamlFlowMappingKeyValuePair->data);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($errorMessage);

        $yamlFlowMappingKeyValuePair->data = $data;
    }

    /**
     * @return iterable<string, array{data: mixed, errorMessage: string}>
     */
    public static function provideSettingDataWithInvalidDataThrowsErrorCases(): iterable
    {
        $wrongShape = 'YamlFlowMappingKeyValuePair data must be an array with the key at index 0 and the value at '
            .'index 1.';
        $wrongKey = 'YamlFlowMappingKeyValuePair key must be an integer, a string or a YamlAlias.';
        $wrongValue = 'YamlFlowMappingKeyValuePair value must be a YamlNode.';

        yield 'no array' => [
            'data' => 'A string',
            'errorMessage' => $wrongShape,
        ];

        yield 'no list' => [
            'data' => ['foo' => 'bar'],
            'errorMessage' => $wrongShape,
        ];

        yield 'the value missing' => [
            'data' => ['foo'],
            'errorMessage' => $wrongShape,
        ];

        yield 'one element too many' => [
            'data' => ['foo', 'bar', 'too-many-values'],
            'errorMessage' => $wrongShape,
        ];

        yield 'a float as the key' => [
            'data' => [0.4, 'bar'],
            'errorMessage' => $wrongKey,
        ];

        yield 'an object as the key' => [
            'data' => [new \stdClass(), 'bar'],
            'errorMessage' => $wrongKey,
        ];

        yield 'a string as the value' => [
            'data' => ['foo', 'bar'],
            'errorMessage' => $wrongValue,
        ];

        yield 'an integer as the value' => [
            'data' => ['foo', 57],
            'errorMessage' => $wrongValue,
        ];

        yield 'a float as the value' => [
            'data' => ['foo', 57.2],
            'errorMessage' => $wrongValue,
        ];
    }

    /**
     * The class overrides the data set hook, so this test checks that updating the data still marks the node as
     * changed.
     */
    public function testChangingDataMarksNodeAsChanged(): void
    {
        $yamlNode1 = $this->createStub(YamlNode::class);
        $yamlNode2 = $this->createStub(YamlNode::class);

        $yamlFlowMappingKeyValuePair = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlNode1,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlNode1], $yamlFlowMappingKeyValuePair->data);
        $this->assertFalse($yamlFlowMappingKeyValuePair->wasChanged);

        $yamlFlowMappingKeyValuePair->data = ['bar', $yamlNode2];
        $this->assertSame(['bar', $yamlNode2], $yamlFlowMappingKeyValuePair->data);
        $this->assertTrue($yamlFlowMappingKeyValuePair->wasChanged);
    }

    public function testChangingTheKeyMarksParentKeyToIndexMapAsOutdated(): void
    {
        $yamlString = $this->createStub(YamlString::class);
        $yamlFlowMappingReflection = new \ReflectionClass(YamlFlowMapping::class);
        $yamlFlowMapping1 = $this->createMock(YamlFlowMapping::class);
        $yamlFlowMapping1->expects($this->once())->method('markKeyToIndexMapAsOutdated');
        $yamlFlowMappingReflection->getProperty('parent')->setValue($yamlFlowMapping1, null);
        $yamlFlowMapping2 = $this->createMock(YamlFlowMapping::class);
        $yamlFlowMapping2->expects($this->once())->method('markKeyToIndexMapAsOutdated');
        $yamlFlowMappingReflection->getProperty('parent')->setValue($yamlFlowMapping2, null);

        // By directly setting the data property
        $yamlFlowMappingKeyValuePair1 = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlString,
            parent: $yamlFlowMapping1,
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlString], $yamlFlowMappingKeyValuePair1->data);
        $yamlFlowMappingKeyValuePair1->data = ['bar', $yamlString];
        $this->assertSame(['bar', $yamlString], $yamlFlowMappingKeyValuePair1->data);

        // And by using the key variable
        $yamlFlowMappingKeyValuePair2 = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlString,
            parent: $yamlFlowMapping2,
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame('foo', $yamlFlowMappingKeyValuePair2->key);
        $yamlFlowMappingKeyValuePair2->key = 'bar';
        $this->assertSame('bar', $yamlFlowMappingKeyValuePair2->key);
    }

    public function testChangingDataButKeepingTheSameKeysDoesNotMarkParentKeyToIndexMapAsOutdated(): void
    {
        $yamlNode1 = $this->createStub(YamlNode::class);
        $yamlNode2 = $this->createStub(YamlNode::class);
        $yamlFlowMappingReflection = new \ReflectionClass(YamlFlowMapping::class);
        $yamlFlowMapping = $this->createMock(YamlFlowMapping::class);
        $yamlFlowMapping->expects($this->never())->method('markKeyToIndexMapAsOutdated');
        $yamlFlowMappingReflection->getProperty('parent')->setValue($yamlFlowMapping, null);

        $yamlFlowMappingKeyValuePair1 = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlNode1,
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            parent: $yamlFlowMapping,
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlNode1], $yamlFlowMappingKeyValuePair1->data);
        $yamlFlowMappingKeyValuePair1->data = ['foo', $yamlNode2];
        $this->assertSame(['foo', $yamlNode2], $yamlFlowMappingKeyValuePair1->data);
    }

    public function testKeyVariableReturnsKey(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlFlowMappingKeyValuePair1 = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlString,
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlString], $yamlFlowMappingKeyValuePair1->data);
        $this->assertSame('foo', $yamlFlowMappingKeyValuePair1->key);

        $yamlFlowMappingKeyValuePair2 = new YamlFlowMappingKeyValuePair(
            33,
            $yamlString,
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame([33, $yamlString], $yamlFlowMappingKeyValuePair2->data);
        $this->assertSame(33, $yamlFlowMappingKeyValuePair2->key);
    }

    public function testKeyVariableUpdatesKey(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlFlowMappingKeyValuePair = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlString,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlString], $yamlFlowMappingKeyValuePair->data);
        $this->assertSame('foo', $yamlFlowMappingKeyValuePair->key);

        $yamlFlowMappingKeyValuePair->key = 'bar';

        $this->assertSame(['bar', $yamlString], $yamlFlowMappingKeyValuePair->data);
        $this->assertSame('bar', $yamlFlowMappingKeyValuePair->key);
    }

    public function testValueVariableReturnsValue(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlFlowMappingKeyValuePair = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlString,
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlString], $yamlFlowMappingKeyValuePair->data);
        $this->assertSame($yamlString, $yamlFlowMappingKeyValuePair->value);
    }

    public function testValueVariableUpdatesValue(): void
    {
        $yamlNode1 = $this->createStub(YamlNode::class);
        $yamlNode2 = $this->createStub(YamlNode::class);

        $yamlFlowMappingKeyValuePair = new YamlFlowMappingKeyValuePair(
            'foo',
            $yamlNode1,
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlNode1], $yamlFlowMappingKeyValuePair->data);
        $this->assertSame($yamlNode1, $yamlFlowMappingKeyValuePair->value);

        $yamlFlowMappingKeyValuePair->value = $yamlNode2;

        $this->assertSame(['foo', $yamlNode2], $yamlFlowMappingKeyValuePair->data);
        $this->assertSame($yamlNode2, $yamlFlowMappingKeyValuePair->value);
    }

    public function testChangingTheFormatMarksTheNodeAsChanged(): void
    {
        $format = $this->createStub(FlowMappingKeyValuePairFormat::class);
        $newFormat = $this->createStub(FlowMappingKeyValuePairFormat::class);
        $parent = $this->createStub(YamlFlowMapping::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $node = new YamlFlowMappingKeyValuePair(
            'k',
            $this->createStub(YamlNode::class),
            format: $format,
            parent: $parent,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame($format, $node->format, 'The node should keep the format it was parsed with.');
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');

        $node->format = $newFormat;

        $this->assertSame($newFormat, $node->format, 'The node should carry the format it was given.');
        $this->assertTrue($node->wasChanged, 'Changing the format marks the node as changed.');
        $this->assertTrue($parent->wasChanged, 'Changing the format marks the parent as changed too.');
    }

    public function testDataOnlyIsTheKeyWithThePlainDataOfItsValue(): void
    {
        $stringKeyValue = $this->createMock(YamlString::class);
        $stringKeyValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('bar');
        $integerKeyValue = $this->createMock(YamlString::class);
        $integerKeyValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('baz');

        $format = $this->createStub(FlowMappingKeyValuePairFormat::class);
        $stringKeyPair = new YamlFlowMappingKeyValuePair(
            'foo',
            $stringKeyValue,
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );
        $integerKeyPair = new YamlFlowMappingKeyValuePair(
            39,
            $integerKeyValue,
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo' => 'bar'], $stringKeyPair->dataOnly, 'A pair should keep its key.');
        $this->assertSame([39 => 'baz'], $integerKeyPair->dataOnly, 'An integer key should stay an integer key.');
    }

    public function testTheKeyTagDefaultsToNull(): void
    {
        $value = $this->createStub(YamlString::class);
        $format = $this->createStub(FlowMappingKeyValuePairFormat::class);

        $pair = new YamlFlowMappingKeyValuePair(
            'foo',
            $value,
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertNull($pair->keyTag, 'A pair carries no key tag until the parser that cut one hands it over.');
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    public function testTheKeyTagIsTakenFromTheConstructorWithoutMarkingThePairAsChanged(): void
    {
        $value = $this->createStub(YamlString::class);
        $format = $this->createStub(FlowMappingKeyValuePairFormat::class);
        $keyTag = new Tag('!!str');

        $pair = new YamlFlowMappingKeyValuePair(
            'foo',
            $value,
            format: $format,
            keyTag: $keyTag,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame($keyTag, $pair->keyTag, 'The pair should hold the key tag it was given.');
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    public function testSettingTheKeyTagMarksThePairAsChanged(): void
    {
        $value = $this->createStub(YamlString::class);
        $format = $this->createStub(FlowMappingKeyValuePairFormat::class);
        $keyTag = new Tag('!Foo');

        $pair = new YamlFlowMappingKeyValuePair(
            'foo',
            $value,
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );
        $pair->keyTag = $keyTag;

        $this->assertSame($keyTag, $pair->keyTag, 'The pair should hold the key tag it was given.');
        $this->assertTrue($pair->wasChanged, 'Setting a key tag marks the pair as changed.');
    }

    public function testRemovingTheKeyTagMarksThePairAsChanged(): void
    {
        $value = $this->createStub(YamlString::class);
        $format = $this->createStub(FlowMappingKeyValuePairFormat::class);

        $pair = new YamlFlowMappingKeyValuePair(
            'foo',
            $value,
            format: $format,
            keyTag: new Tag('!!str'),
            yaml: $this->createStub(YamlReference::class),
        );
        $pair->keyTag = null;

        $this->assertNull($pair->keyTag, 'The pair should hold no key tag.');
        $this->assertTrue($pair->wasChanged, 'Dropping a key tag marks the pair as changed.');
    }

    public function testRemovingTheKeyTagQuotesAKeyThatWouldReadAsAnInteger(): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            '404',
            $this->createStub(YamlString::class),
            format: new FlowMappingKeyValuePairFormat(),
            keyTag: new Tag('!!str'),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyTag = null;

        $this->assertSame(
            StringType::SINGLE_QUOTED,
            $pair->format->keyType,
            'Without its tag, the key `404` would read as an integer, so it should be quoted.',
        );
    }

    public function testRemovingTheKeyTagLeavesAnIntegerKeyPlain(): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            404,
            $this->createStub(YamlString::class),
            format: new FlowMappingKeyValuePairFormat(),
            keyTag: new Tag('!Foo'),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyTag = null;

        $this->assertSame(StringType::PLAIN, $pair->format->keyType, 'An integer key needs no quotes.');
    }

    public function testSettingTheValueMakesTheNodeItsParent(): void
    {
        $format = $this->createStub(FlowMappingKeyValuePairFormat::class);
        $node = new YamlFlowMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );
        $value = $this->createStub(YamlNode::class);

        $node->value = $value;

        $this->assertSame($node, $value->parent, 'The node should become the parent of its new value.');
    }

    public function testANewKeyLeavesTheParentOfTheValueAlone(): void
    {
        $value = $this->createStub(YamlNode::class);
        $otherParent = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($value, $otherParent);
        $format = new FlowMappingKeyValuePairFormat();
        $node = new YamlFlowMappingKeyValuePair(
            'a',
            $value,
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );

        $node->key = 'b';

        $this->assertSame($otherParent, $value->parent, 'Only a new value should get the node as its parent.');
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideABlockCollectionWithSourceThrowsErrorCases')]
    public function testABlockCollectionWithSourceThrowsError(
        string $class,
        ?int $length,
        string $expectedMessage,
    ): void {
        $yaml = $this->createStub(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'length')->setValue($yaml, $length);
        $collection = $this->createStub($class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($collection, $yaml);
        $node = new YamlFlowMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $node->value = $collection;
    }

    /**
     * @return iterable<string, array{
     *     class: class-string<YamlMapping|YamlSequence>,
     *     length: ?int,
     *     expectedMessage: string,
     * }>
     */
    public static function provideABlockCollectionWithSourceThrowsErrorCases(): iterable
    {
        yield 'block mapping' => [
            'class' => YamlMapping::class,
            'length' => 1,
            'expectedMessage' => 'YamlFlowMappingKeyValuePair can not hold a YamlMapping. '
                .'Convert it with NodeConverter::blockMappingToFlowMapping() first.',
        ];

        yield 'block sequence reaching the end of the file' => [
            'class' => YamlSequence::class,
            'length' => null,
            'expectedMessage' => 'YamlFlowMappingKeyValuePair can not hold a YamlSequence. '
                .'Convert it with NodeConverter::blockSequenceToFlowSequence() first.',
        ];
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideANewBlockCollectionThrowsErrorCases')]
    public function testANewBlockCollectionThrowsError(string $class, string $expectedMessage): void
    {
        $collection = $this->createStub($class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($collection, null);
        $node = new YamlFlowMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $node->value = $collection;
    }

    /**
     * @return iterable<string, array{class: class-string<YamlMapping|YamlSequence>, expectedMessage: string}>
     */
    public static function provideANewBlockCollectionThrowsErrorCases(): iterable
    {
        yield 'block mapping' => [
            'class' => YamlMapping::class,
            'expectedMessage' => 'YamlFlowMappingKeyValuePair can not hold a YamlMapping. '
                .'Convert it with NodeConverter::blockMappingToFlowMapping() first.',
        ];

        yield 'block sequence' => [
            'class' => YamlSequence::class,
            'expectedMessage' => 'YamlFlowMappingKeyValuePair can not hold a YamlSequence. '
                .'Convert it with NodeConverter::blockSequenceToFlowSequence() first.',
        ];
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideABlockCollectionWithAnEmptySourceIsAcceptedCases')]
    public function testABlockCollectionWithAnEmptySourceIsAccepted(string $class): void
    {
        $yaml = $this->createStub(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'length')->setValue($yaml, 0);
        $collection = $this->createStub($class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($collection, $yaml);
        $node = new YamlFlowMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $node->value = $collection;

        $this->assertSame(
            $collection,
            $node->value,
            'A tag without content, as in `[!!seq ]`, is parsed as a block collection with an empty source.',
        );
    }

    /**
     * @return iterable<string, array{class: class-string<YamlMapping|YamlSequence>}>
     */
    public static function provideABlockCollectionWithAnEmptySourceIsAcceptedCases(): iterable
    {
        yield 'block mapping' => [
            'class' => YamlMapping::class,
        ];

        yield 'block sequence' => [
            'class' => YamlSequence::class,
        ];
    }

    #[DataProvider('provideANewPairGetsTheKeyTypeItsKeyNeedsCases')]
    public function testANewPairGetsTheKeyTypeItsKeyNeeds(
        int|string $key,
        StringType $keyType,
        StringType $expected,
    ): void {
        $pair = new YamlFlowMappingKeyValuePair(
            $key,
            $this->createStub(YamlNode::class),
            format: new FlowMappingKeyValuePairFormat()->withKeyType($keyType),
        );

        $this->assertSame($expected, $pair->format->keyType, 'A pair without a source should quote its key as needed.');
    }

    /**
     * @return iterable<string, array{key: int|string, keyType: StringType, expected: StringType}>
     */
    public static function provideANewPairGetsTheKeyTypeItsKeyNeedsCases(): iterable
    {
        yield 'plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'expected' => StringType::PLAIN,
        ];

        yield 'key that reads as a boolean' => [
            'key' => 'true',
            'keyType' => StringType::PLAIN,
            'expected' => StringType::SINGLE_QUOTED,
        ];

        yield 'key with a line break' => [
            'key' => "a\nb",
            'keyType' => StringType::PLAIN,
            'expected' => StringType::DOUBLE_QUOTED,
        ];

        yield 'single quotes that are not needed' => [
            'key' => 'a',
            'keyType' => StringType::SINGLE_QUOTED,
            'expected' => StringType::SINGLE_QUOTED,
        ];

        yield 'quoting that is not needed' => [
            'key' => 'a',
            'keyType' => StringType::DOUBLE_QUOTED,
            'expected' => StringType::DOUBLE_QUOTED,
        ];

        yield 'plain merge key spelling' => [
            'key' => '<<',
            'keyType' => StringType::PLAIN,
            'expected' => StringType::SINGLE_QUOTED,
        ];

        yield 'quoted merge key spelling' => [
            'key' => '<<',
            'keyType' => StringType::DOUBLE_QUOTED,
            'expected' => StringType::DOUBLE_QUOTED,
        ];

        yield 'integer key' => [
            'key' => 12,
            'keyType' => StringType::SINGLE_QUOTED,
            'expected' => StringType::PLAIN,
        ];

        yield 'key with a comma' => [
            'key' => 'a, b',
            'keyType' => StringType::PLAIN,
            'expected' => StringType::SINGLE_QUOTED,
        ];
    }

    public function testAPairBuiltInCodeLeavesItsParentUnchanged(): void
    {
        $parent = $this->createStub(YamlFlowMapping::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);

        $pair = new YamlFlowMappingKeyValuePair('true', $this->createStub(YamlNode::class), parent: $parent);

        $this->assertSame(StringType::SINGLE_QUOTED, $pair->format->keyType, 'The key should get quotes.');
        $this->assertFalse($parent->wasChanged, 'Fitting the format should not mark the parent as changed.');
    }

    public function testAParsedPairKeepsItsKeyType(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $pair = new YamlFlowMappingKeyValuePair(
            '12',
            $this->createStub(YamlNode::class),
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame($format, $pair->format, 'A parsed pair should keep the key type it was written with.');
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    #[DataProvider('provideARenamedKeyGetsTheKeyTypeItNeedsCases')]
    public function testARenamedKeyGetsTheKeyTypeItNeeds(int|string $key, StringType $expected): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->key = $key;

        $this->assertSame($expected, $pair->format->keyType, 'A new key should be quoted as needed.');
    }

    /**
     * @return iterable<string, array{key: int|string, expected: StringType}>
     */
    public static function provideARenamedKeyGetsTheKeyTypeItNeedsCases(): iterable
    {
        yield 'plain key' => [
            'key' => 'b',
            'expected' => StringType::PLAIN,
        ];

        yield 'key that reads as a number' => [
            'key' => '12',
            'expected' => StringType::SINGLE_QUOTED,
        ];

        yield 'merge key spelling' => [
            'key' => '<<',
            'expected' => StringType::SINGLE_QUOTED,
        ];

        yield 'integer key' => [
            'key' => 12,
            'expected' => StringType::PLAIN,
        ];
    }

    public function testANewValueKeepsTheKeyType(): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            '12',
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->value = $this->createStub(YamlNode::class);

        $this->assertSame(StringType::PLAIN, $pair->format->keyType, 'Only a new key should change the key type.');
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlFlowMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            format: $this->createStub(FlowMappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowMappingKeyValuePair format must be a FlowMappingKeyValuePairFormat.');

        $node->format = new \stdClass();
    }

    #[DataProvider('provideTheKeyOfAnAliasIsTheKeyItReferencesCases')]
    public function testTheKeyOfAnAliasIsTheKeyItReferences(int|string $referencedKey): void
    {
        $keyAlias = $this->createMock(YamlAlias::class);
        $keyAlias->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn($referencedKey);

        $pair = new YamlFlowMappingKeyValuePair(
            $keyAlias,
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame($referencedKey, $pair->key, 'The key of an alias should be the key it references.');
        $this->assertSame($keyAlias, $pair->keyAlias, 'The pair should hold the alias.');
    }

    /**
     * @return iterable<string, array{referencedKey: int|string}>
     */
    public static function provideTheKeyOfAnAliasIsTheKeyItReferencesCases(): iterable
    {
        yield 'a string' => [
            'referencedKey' => 'base',
        ];

        yield 'an integer' => [
            'referencedKey' => 80,
        ];
    }

    #[DataProvider('provideAnAliasOfNeitherAStringNorAnIntegerThrowsWhenTheKeyIsReadCases')]
    public function testAnAliasOfNeitherAStringNorAnIntegerThrowsWhenTheKeyIsRead(mixed $referencedData): void
    {
        $keyAlias = $this->createStub(YamlAlias::class);
        $keyAlias->method(PropertyHook::get('dataOnly'))->willReturn($referencedData);
        $reflection = new \ReflectionObject($keyAlias);
        $reflection->getProperty('name')->setRawValue($keyAlias, 'base');
        $reflection->getProperty('yaml')->setValue($keyAlias, null);
        $pair = new YamlFlowMappingKeyValuePair(
            $keyAlias,
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(
            'Can not use alias "*base" as a mapping key. A key has to be a string or an integer.',
        );

        $pair->key; // @phpstan-ignore expr.resultUnused
    }

    /**
     * @return iterable<string, array{referencedData: mixed}>
     */
    public static function provideAnAliasOfNeitherAStringNorAnIntegerThrowsWhenTheKeyIsReadCases(): iterable
    {
        yield 'null' => [
            'referencedData' => null,
        ];

        yield 'a boolean' => [
            'referencedData' => true,
        ];

        yield 'a float' => [
            'referencedData' => 1.5,
        ];

        yield 'a collection' => [
            'referencedData' => ['a' => 1],
        ];
    }

    public function testTheKeyAliasIsNullForAKeyThatIsNoAlias(): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            'base',
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertNull($pair->keyAlias, 'A key written as text has no alias.');
    }

    public function testSettingTheKeyAliasReplacesTheKeyAndMakesThePairItsParent(): void
    {
        $mapping = $this->createMock(YamlFlowMapping::class);
        $mapping->expects($this->once())->method('markKeyToIndexMapAsOutdated');
        new \ReflectionClass(YamlFlowMapping::class)->getProperty('parent')->setValue($mapping, null);
        $keyAlias = $this->createStub(YamlAlias::class);
        $pair = new YamlFlowMappingKeyValuePair(
            'base',
            $this->createStub(YamlNode::class),
            parent: $mapping,
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyAlias = $keyAlias;

        $this->assertSame($keyAlias, $pair->data[0], 'The alias should take the place of the key.');
        $this->assertSame($pair, $keyAlias->parent, 'The pair should become the parent of its alias.');
        $this->assertTrue($pair->wasChanged, 'A new alias as key marks the pair as changed.');
    }

    public function testRemovingTheKeyAliasKeepsTheKeyItReferences(): void
    {
        $keyAlias = $this->createStub(YamlAlias::class);
        $keyAlias->method(PropertyHook::get('dataOnly'))->willReturn('true');
        $pair = new YamlFlowMappingKeyValuePair(
            $keyAlias,
            $this->createStub(YamlNode::class),
            format: new FlowMappingKeyValuePairFormat(),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyAlias = null;

        $this->assertSame('true', $pair->data[0], 'The key the alias references should take its place.');
        $this->assertSame(
            StringType::SINGLE_QUOTED,
            $pair->format->keyType,
            'The key `true` should be quoted, so it does not read as a boolean.',
        );
    }

    public function testANewValueKeepsTheKeyAlias(): void
    {
        $keyAlias = $this->createMock(YamlAlias::class);
        $keyAlias->expects($this->never())->method(PropertyHook::get('dataOnly'));
        $pair = new YamlFlowMappingKeyValuePair(
            $keyAlias,
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->value = $this->createStub(YamlNode::class);

        $this->assertSame($keyAlias, $pair->keyAlias, 'A new value should leave the alias in place of the key.');
    }

    public function testAPairBuiltInCodeWithAnAliasKeepsTheKeyTypeOfItsFormat(): void
    {
        $keyAlias = $this->createMock(YamlAlias::class);
        $keyAlias->expects($this->never())->method(PropertyHook::get('dataOnly'));

        $pair = new YamlFlowMappingKeyValuePair(
            $keyAlias,
            $this->createStub(YamlNode::class),
            format: new FlowMappingKeyValuePairFormat()->withKeyType(StringType::DOUBLE_QUOTED),
        );

        $this->assertSame(
            StringType::DOUBLE_QUOTED,
            $pair->format->keyType,
            'An alias is written as its name, so the key type does not depend on the key it references.',
        );
    }

    public function testAnAliasKeyWithAKeyTagThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowMappingKeyValuePair key can not carry a tag when it is an alias.');

        new YamlFlowMappingKeyValuePair(
            $this->createStub(YamlAlias::class),
            $this->createStub(YamlNode::class),
            keyTag: new Tag('!!str'),
        );
    }

    public function testSettingAKeyTagOnAnAliasKeyThrows(): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            $this->createStub(YamlAlias::class),
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowMappingKeyValuePair key can not carry a tag when it is an alias.');

        $pair->keyTag = new Tag('!!str');
    }

    public function testRemovingTheKeyTagOfAnAliasKeyLeavesTheAliasAlone(): void
    {
        $keyAlias = $this->createMock(YamlAlias::class);
        $keyAlias->expects($this->never())->method(PropertyHook::get('dataOnly'));
        $pair = new YamlFlowMappingKeyValuePair(
            $keyAlias,
            $this->createStub(YamlNode::class),
            format: new FlowMappingKeyValuePairFormat(),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyTag = null;

        $this->assertSame($keyAlias, $pair->keyAlias, 'The alias should stay in place of the key.');
        $this->assertTrue($pair->wasChanged, 'Setting the key tag marks the pair as changed.');
    }

    public function testTheKeyAnchorDefaultsToNull(): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            'base',
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertNull($pair->keyAnchor, 'A pair should hold no key anchor unless it is given one.');
    }

    public function testTheKeyAnchorIsTakenFromTheConstructorWithoutMarkingThePairAsChanged(): void
    {
        $keyAnchor = new Anchor('a');

        $pair = new YamlFlowMappingKeyValuePair(
            'base',
            $this->createStub(YamlNode::class),
            keyAnchor: $keyAnchor,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame($keyAnchor, $pair->keyAnchor, 'The pair should hold the key anchor it was given.');
        $this->assertFalse($pair->wasChanged, 'The key anchor of a freshly built pair is no change.');
    }

    public function testSettingTheKeyAnchorMarksThePairAsChanged(): void
    {
        $keyAnchor = new Anchor('a');
        $pair = new YamlFlowMappingKeyValuePair(
            'base',
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyAnchor = $keyAnchor;

        $this->assertSame($keyAnchor, $pair->keyAnchor, 'The pair should hold the key anchor it was given.');
        $this->assertTrue($pair->wasChanged, 'Setting a key anchor marks the pair as changed.');
    }

    public function testAnAliasKeyWithAKeyAnchorThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowMappingKeyValuePair key can not carry an anchor when it is an alias.');

        new YamlFlowMappingKeyValuePair(
            $this->createStub(YamlAlias::class),
            $this->createStub(YamlNode::class),
            keyAnchor: new Anchor('a'),
        );
    }

    public function testSettingAKeyAnchorOnAnAliasKeyThrows(): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            $this->createStub(YamlAlias::class),
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowMappingKeyValuePair key can not carry an anchor when it is an alias.');

        $pair->keyAnchor = new Anchor('a');
    }

    public function testRemovingTheKeyAnchorOfAnAliasKeyMarksThePairAsChanged(): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            $this->createStub(YamlAlias::class),
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyAnchor = null;

        $this->assertNull($pair->keyAnchor, 'The pair should hold no key anchor.');
        $this->assertTrue($pair->wasChanged, 'Setting the key anchor marks the pair as changed.');
    }

    #[DataProvider('provideANewAliasAsKeyGetsASpaceInFrontOfTheColonCases')]
    public function testANewAliasAsKeyGetsASpaceInFrontOfTheColon(
        FlowMappingKeyValuePairFormat $format,
        ?int $expectedSpacesBeforeColon,
    ): void {
        $pair = new YamlFlowMappingKeyValuePair(
            'base',
            $this->createStub(YamlNode::class),
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyAlias = $this->createStub(YamlAlias::class);

        $this->assertSame(
            $expectedSpacesBeforeColon,
            $pair->format->spacesBeforeColon,
            'YAML 1.2.2 reads a colon right behind an alias as part of its name.',
        );
    }

    /**
     * @return iterable<string, array{format: FlowMappingKeyValuePairFormat, expectedSpacesBeforeColon: ?int}>
     */
    public static function provideANewAliasAsKeyGetsASpaceInFrontOfTheColonCases(): iterable
    {
        yield 'usual spacing, which glues the colon to the key' => [
            'format' => new FlowMappingKeyValuePairFormat(),
            'expectedSpacesBeforeColon' => 1,
        ];

        yield 'colon glued to the key' => [
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeColon(0),
            'expectedSpacesBeforeColon' => 1,
        ];

        yield 'two spaces on record' => [
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeColon(2),
            'expectedSpacesBeforeColon' => 2,
        ];

        yield 'colon on the line below the key' => [
            'format' => new FlowMappingKeyValuePairFormat()->withLineBreaksBeforeColon(1),
            'expectedSpacesBeforeColon' => null,
        ];
    }

    public function testANewValueKeepsTheColonGluedToAnAliasAsKey(): void
    {
        $pair = new YamlFlowMappingKeyValuePair(
            $this->createStub(YamlAlias::class),
            $this->createStub(YamlNode::class),
            format: new FlowMappingKeyValuePairFormat(),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->value = $this->createStub(YamlNode::class);

        $this->assertNull($pair->format->spacesBeforeColon, 'The pair should keep the colon as it was written.');
    }
}
