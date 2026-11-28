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
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlMappingKeyValuePair::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(Tag::class)]
#[UsesClass(MappingKeyValuePairFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlString::class)]
final class YamlMappingKeyValuePairTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair1 = new YamlMappingKeyValuePair(
            'foo',
            $yamlString,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair1->data);

        $yamlMappingKeyValuePair2 = new YamlMappingKeyValuePair(
            39,
            $yamlString,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame([39, $yamlString], $yamlMappingKeyValuePair2->data);
    }

    public function testSettingDataWithValidData(): void
    {
        $yamlNode1 = $this->createStub(YamlNode::class);
        $yamlNode2 = $this->createStub(YamlNode::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair(
            'foo',
            $yamlNode1,
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlNode1], $yamlMappingKeyValuePair->data);

        $yamlMappingKeyValuePair->data = ['bar', $yamlNode2];
        $this->assertSame(['bar', $yamlNode2], $yamlMappingKeyValuePair->data);
    }

    #[DataProvider('provideSettingDataWithInvalidDataThrowsErrorCases')]
    public function testSettingDataWithInvalidDataThrowsError(mixed $data, string $errorMessage): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair(
            'foo',
            $yamlString,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair->data);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($errorMessage);

        $yamlMappingKeyValuePair->data = $data;
    }

    /**
     * @return iterable<string, array{data: mixed, errorMessage: string}>
     */
    public static function provideSettingDataWithInvalidDataThrowsErrorCases(): iterable
    {
        yield 'string' => [
            'data' => 'A string',
            'errorMessage' => 'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
        ];

        yield 'associative array' => [
            'data' => [
                'foo' => 'bar',
            ],
            'errorMessage' => 'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
        ];

        yield 'key without a value' => [
            'data' => ['foo'],
            'errorMessage' => 'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
        ];

        yield 'three values' => [
            'data' => ['foo', 'bar', 'too-many-values'],
            'errorMessage' => 'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
        ];

        yield 'float key' => [
            'data' => [0.4, 'bar'],
            'errorMessage' => 'YamlMappingKeyValuePair key must be an integer, a string or a YamlAlias.',
        ];

        yield 'object key' => [
            'data' => [new \stdClass(), 'bar'],
            'errorMessage' => 'YamlMappingKeyValuePair key must be an integer, a string or a YamlAlias.',
        ];

        yield 'string value' => [
            'data' => ['foo', 'bar'],
            'errorMessage' => 'YamlMappingKeyValuePair value must be a YamlNode.',
        ];

        yield 'integer value' => [
            'data' => ['foo', 57],
            'errorMessage' => 'YamlMappingKeyValuePair value must be a YamlNode.',
        ];

        yield 'float value' => [
            'data' => ['foo', 57.2],
            'errorMessage' => 'YamlMappingKeyValuePair value must be a YamlNode.',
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

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair(
            'foo',
            $yamlNode1,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlNode1], $yamlMappingKeyValuePair->data);
        $this->assertFalse($yamlMappingKeyValuePair->wasChanged);

        $yamlMappingKeyValuePair->data = ['bar', $yamlNode2];
        $this->assertSame(['bar', $yamlNode2], $yamlMappingKeyValuePair->data);
        $this->assertTrue($yamlMappingKeyValuePair->wasChanged);
    }

    public function testChangingTheKeyMarksParentKeyToIndexMapAsOutdated(): void
    {
        $yamlString = $this->createStub(YamlString::class);
        $yamlMappingReflection = new \ReflectionClass(YamlMapping::class);
        $yamlMapping1 = $this->createMock(YamlMapping::class);
        $yamlMapping1->expects($this->once())->method('markKeyToIndexMapAsOutdated');
        $yamlMappingReflection->getProperty('parent')->setValue($yamlMapping1, null);
        $yamlMapping2 = $this->createMock(YamlMapping::class);
        $yamlMapping2->expects($this->once())->method('markKeyToIndexMapAsOutdated');
        $yamlMappingReflection->getProperty('parent')->setValue($yamlMapping2, null);

        // By directly setting the data property
        $yamlMappingKeyValuePair1 = new YamlMappingKeyValuePair(
            'foo',
            $yamlString,
            parent: $yamlMapping1,
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair1->data);
        $yamlMappingKeyValuePair1->data = ['bar', $yamlString];
        $this->assertSame(['bar', $yamlString], $yamlMappingKeyValuePair1->data);

        // And by using the key variable
        $yamlMappingKeyValuePair2 = new YamlMappingKeyValuePair(
            'foo',
            $yamlString,
            parent: $yamlMapping2,
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame('foo', $yamlMappingKeyValuePair2->key);
        $yamlMappingKeyValuePair2->key = 'bar';
        $this->assertSame('bar', $yamlMappingKeyValuePair2->key);
    }

    public function testChangingDataButKeepingTheSameKeysDoesNotMarkParentKeyToIndexMapAsOutdated(): void
    {
        $yamlNode1 = $this->createStub(YamlNode::class);
        $yamlNode2 = $this->createStub(YamlNode::class);
        $yamlMappingReflection = new \ReflectionClass(YamlMapping::class);
        $yamlMapping = $this->createMock(YamlMapping::class);
        $yamlMapping->expects($this->never())->method('markKeyToIndexMapAsOutdated');
        $yamlMappingReflection->getProperty('parent')->setValue($yamlMapping, null);

        $yamlMappingKeyValuePair1 = new YamlMappingKeyValuePair(
            'foo',
            $yamlNode1,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            parent: $yamlMapping,
            yaml: $this->createStub(YamlReference::class),
        );
        $this->assertSame(['foo', $yamlNode1], $yamlMappingKeyValuePair1->data);
        $yamlMappingKeyValuePair1->data = ['foo', $yamlNode2];
        $this->assertSame(['foo', $yamlNode2], $yamlMappingKeyValuePair1->data);
    }

    public function testKeyVariableReturnsKey(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair1 = new YamlMappingKeyValuePair(
            'foo',
            $yamlString,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair1->data);
        $this->assertSame('foo', $yamlMappingKeyValuePair1->key);

        $yamlMappingKeyValuePair2 = new YamlMappingKeyValuePair(
            33,
            $yamlString,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame([33, $yamlString], $yamlMappingKeyValuePair2->data);
        $this->assertSame(33, $yamlMappingKeyValuePair2->key);
    }

    public function testKeyVariableUpdatesKey(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair(
            'foo',
            $yamlString,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair->data);
        $this->assertSame('foo', $yamlMappingKeyValuePair->key);

        $yamlMappingKeyValuePair->key = 'bar';

        $this->assertSame(['bar', $yamlString], $yamlMappingKeyValuePair->data);
        $this->assertSame('bar', $yamlMappingKeyValuePair->key);
    }

    public function testValueVariableReturnsValue(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair(
            'foo',
            $yamlString,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair->data);
        $this->assertSame($yamlString, $yamlMappingKeyValuePair->value);
    }

    public function testValueVariableUpdatesValue(): void
    {
        $yamlNode1 = $this->createStub(YamlNode::class);
        $yamlNode2 = $this->createStub(YamlNode::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair(
            'foo',
            $yamlNode1,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo', $yamlNode1], $yamlMappingKeyValuePair->data);
        $this->assertSame($yamlNode1, $yamlMappingKeyValuePair->value);

        $yamlMappingKeyValuePair->value = $yamlNode2;

        $this->assertSame(['foo', $yamlNode2], $yamlMappingKeyValuePair->data);
        $this->assertSame($yamlNode2, $yamlMappingKeyValuePair->value);
    }

    public function testDataOnlyIsTheKeyWithThePlainDataOfItsValue(): void
    {
        $stringKeyValue = $this->createMock(YamlString::class);
        $stringKeyValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('bar');
        $integerKeyValue = $this->createMock(YamlString::class);
        $integerKeyValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('baz');

        $stringKeyPair = new YamlMappingKeyValuePair(
            'foo',
            $stringKeyValue,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );
        $integerKeyPair = new YamlMappingKeyValuePair(
            39,
            $integerKeyValue,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(['foo' => 'bar'], $stringKeyPair->dataOnly, 'A pair should keep its key.');
        $this->assertSame([39 => 'baz'], $integerKeyPair->dataOnly, 'An integer key should stay an integer key.');
    }

    public function testTheKeyTagDefaultsToNull(): void
    {
        $value = $this->createStub(YamlString::class);

        $pair = new YamlMappingKeyValuePair(
            'foo',
            $value,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertNull($pair->keyTag, 'A pair carries no key tag until the parser that cut one hands it over.');
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    public function testTheKeyTagIsTakenFromTheConstructorWithoutMarkingThePairAsChanged(): void
    {
        $value = $this->createStub(YamlString::class);

        $keyTag = new Tag('!!str');

        $pair = new YamlMappingKeyValuePair(
            'foo',
            $value,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            keyTag: $keyTag,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame($keyTag, $pair->keyTag, 'The pair should hold the key tag it was given.');
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    public function testSettingTheKeyTagMarksThePairAsChanged(): void
    {
        $value = $this->createStub(YamlString::class);

        $keyTag = new Tag('!Foo');

        $pair = new YamlMappingKeyValuePair(
            'foo',
            $value,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );
        $pair->keyTag = $keyTag;

        $this->assertSame($keyTag, $pair->keyTag, 'The pair should hold the key tag it was given.');
        $this->assertTrue($pair->wasChanged, 'Setting a key tag marks the pair as changed.');
    }

    public function testRemovingTheKeyTagMarksThePairAsChanged(): void
    {
        $value = $this->createStub(YamlString::class);

        $pair = new YamlMappingKeyValuePair(
            'foo',
            $value,
            format: $this->createStub(MappingKeyValuePairFormat::class),
            keyTag: new Tag('!!str'),
            yaml: $this->createStub(YamlReference::class),
        );
        $pair->keyTag = null;

        $this->assertNull($pair->keyTag, 'The pair should hold no key tag.');
        $this->assertTrue($pair->wasChanged, 'Dropping a key tag marks the pair as changed.');
    }

    public function testRemovingTheKeyTagQuotesAKeyThatWouldReadAsAnInteger(): void
    {
        $pair = new YamlMappingKeyValuePair(
            '404',
            $this->createStub(YamlString::class),
            format: new MappingKeyValuePairFormat(),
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
        $pair = new YamlMappingKeyValuePair(
            404,
            $this->createStub(YamlString::class),
            format: new MappingKeyValuePairFormat(),
            keyTag: new Tag('!Foo'),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyTag = null;

        $this->assertSame(StringType::PLAIN, $pair->format->keyType, 'An integer key needs no quotes.');
    }

    public function testSettingTheValueMakesTheNodeItsParent(): void
    {
        $node = new YamlMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            format: $this->createStub(MappingKeyValuePairFormat::class),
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
        $node = new YamlMappingKeyValuePair('a', $value, yaml: $this->createStub(YamlReference::class));

        $node->key = 'b';

        $this->assertSame($otherParent, $value->parent, 'Only a new value should get the node as its parent.');
    }

    public function testTheFormatIsTakenFromTheConstructorWithoutMarkingThePairAsChanged(): void
    {
        $format = $this->createStub(MappingKeyValuePairFormat::class);

        $pair = new YamlMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame($format, $pair->format, 'The pair should keep the format it was parsed with.');
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    public function testChangingTheFormatMarksThePairAsChanged(): void
    {
        $newFormat = $this->createStub(MappingKeyValuePairFormat::class);
        $pair = new YamlMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->format = $newFormat;

        $this->assertSame($newFormat, $pair->format, 'The pair should carry the format it was given.');
        $this->assertTrue($pair->wasChanged, 'Changing the format marks the pair as changed.');
    }

    #[DataProvider('provideANewPairGetsTheKeyTypeItsKeyNeedsCases')]
    public function testANewPairGetsTheKeyTypeItsKeyNeeds(
        int|string $key,
        StringType $keyType,
        StringType $expected,
    ): void {
        $pair = new YamlMappingKeyValuePair(
            $key,
            $this->createStub(YamlNode::class),
            format: new MappingKeyValuePairFormat()->withKeyType($keyType),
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
            'expected' => StringType::PLAIN,
        ];
    }

    public function testAPairBuiltInCodeLeavesItsParentUnchanged(): void
    {
        $parent = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);

        $pair = new YamlMappingKeyValuePair('true', $this->createStub(YamlNode::class), parent: $parent);

        $this->assertSame(StringType::SINGLE_QUOTED, $pair->format->keyType, 'The key should get quotes.');
        $this->assertFalse($parent->wasChanged, 'Fitting the format should not mark the parent as changed.');
    }

    public function testAParsedPairKeepsItsKeyType(): void
    {
        $format = new MappingKeyValuePairFormat();

        $pair = new YamlMappingKeyValuePair(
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
        $pair = new YamlMappingKeyValuePair(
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
        $pair = new YamlMappingKeyValuePair(
            '12',
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->value = $this->createStub(YamlNode::class);

        $this->assertSame(StringType::PLAIN, $pair->format->keyType, 'Only a new key should change the key type.');
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlMappingKeyValuePair(
            'a',
            $this->createStub(YamlNode::class),
            format: $this->createStub(MappingKeyValuePairFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMappingKeyValuePair format must be a MappingKeyValuePairFormat.');

        $node->format = new \stdClass();
    }

    #[DataProvider('provideTheKeyOfAnAliasIsTheKeyItReferencesCases')]
    public function testTheKeyOfAnAliasIsTheKeyItReferences(int|string $referencedKey): void
    {
        $keyAlias = $this->createMock(YamlAlias::class);
        $keyAlias->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn($referencedKey);

        $pair = new YamlMappingKeyValuePair(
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
        $pair = new YamlMappingKeyValuePair(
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
        $pair = new YamlMappingKeyValuePair(
            'base',
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertNull($pair->keyAlias, 'A key written as text has no alias.');
    }

    public function testSettingTheKeyAliasReplacesTheKeyAndMakesThePairItsParent(): void
    {
        $mapping = $this->createMock(YamlMapping::class);
        $mapping->expects($this->once())->method('markKeyToIndexMapAsOutdated');
        new \ReflectionClass(YamlMapping::class)->getProperty('parent')->setValue($mapping, null);
        $keyAlias = $this->createStub(YamlAlias::class);
        $pair = new YamlMappingKeyValuePair(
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
        $pair = new YamlMappingKeyValuePair(
            $keyAlias,
            $this->createStub(YamlNode::class),
            format: new MappingKeyValuePairFormat(),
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
        $pair = new YamlMappingKeyValuePair(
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

        $pair = new YamlMappingKeyValuePair(
            $keyAlias,
            $this->createStub(YamlNode::class),
            format: new MappingKeyValuePairFormat()->withKeyType(StringType::DOUBLE_QUOTED),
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
        $this->expectExceptionMessage('YamlMappingKeyValuePair key can not carry a tag when it is an alias.');

        new YamlMappingKeyValuePair(
            $this->createStub(YamlAlias::class),
            $this->createStub(YamlNode::class),
            keyTag: new Tag('!!str'),
        );
    }

    public function testSettingAKeyTagOnAnAliasKeyThrows(): void
    {
        $pair = new YamlMappingKeyValuePair(
            $this->createStub(YamlAlias::class),
            $this->createStub(YamlNode::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMappingKeyValuePair key can not carry a tag when it is an alias.');

        $pair->keyTag = new Tag('!!str');
    }

    public function testRemovingTheKeyTagOfAnAliasKeyLeavesTheAliasAlone(): void
    {
        $keyAlias = $this->createMock(YamlAlias::class);
        $keyAlias->expects($this->never())->method(PropertyHook::get('dataOnly'));
        $pair = new YamlMappingKeyValuePair(
            $keyAlias,
            $this->createStub(YamlNode::class),
            format: new MappingKeyValuePairFormat(),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->keyTag = null;

        $this->assertSame($keyAlias, $pair->keyAlias, 'The alias should stay in place of the key.');
        $this->assertTrue($pair->wasChanged, 'Setting the key tag marks the pair as changed.');
    }

    #[DataProvider('provideANewAliasAsKeyGetsASpaceInFrontOfTheColonCases')]
    public function testANewAliasAsKeyGetsASpaceInFrontOfTheColon(
        int $spacesBeforeColon,
        int $expectedSpacesBeforeColon,
    ): void {
        $pair = new YamlMappingKeyValuePair(
            'base',
            $this->createStub(YamlNode::class),
            format: new MappingKeyValuePairFormat()->withSpacesBeforeColon($spacesBeforeColon),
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
     * @return iterable<string, array{spacesBeforeColon: int, expectedSpacesBeforeColon: int}>
     */
    public static function provideANewAliasAsKeyGetsASpaceInFrontOfTheColonCases(): iterable
    {
        yield 'colon glued to the key' => [
            'spacesBeforeColon' => 0,
            'expectedSpacesBeforeColon' => 1,
        ];

        yield 'two spaces on record' => [
            'spacesBeforeColon' => 2,
            'expectedSpacesBeforeColon' => 2,
        ];
    }

    public function testANewValueKeepsTheColonGluedToAnAliasAsKey(): void
    {
        $pair = new YamlMappingKeyValuePair(
            $this->createStub(YamlAlias::class),
            $this->createStub(YamlNode::class),
            format: new MappingKeyValuePairFormat(),
            yaml: $this->createStub(YamlReference::class),
        );

        $pair->value = $this->createStub(YamlNode::class);

        $this->assertSame(0, $pair->format->spacesBeforeColon, 'The pair should keep the colon as it was written.');
    }
}
