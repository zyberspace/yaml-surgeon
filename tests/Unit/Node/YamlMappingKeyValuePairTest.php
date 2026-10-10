<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;

/**
 * @internal
 */
#[CoversClass(YamlMappingKeyValuePair::class)]
#[UsesClass(Tag::class)]
final class YamlMappingKeyValuePairTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair1 = new YamlMappingKeyValuePair('foo', $yamlString, null);
        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair1->data);

        $yamlMappingKeyValuePair2 = new YamlMappingKeyValuePair(39, $yamlString, null);
        $this->assertSame([39, $yamlString], $yamlMappingKeyValuePair2->data);
    }

    public function testSettingDataWithValidData(): void
    {
        $yamlNode1 = $this->createStub(YamlNode::class);
        $yamlNode2 = $this->createStub(YamlNode::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair('foo', $yamlNode1, null);
        $this->assertSame(['foo', $yamlNode1], $yamlMappingKeyValuePair->data);

        $yamlMappingKeyValuePair->data = ['bar', $yamlNode2];
        $this->assertSame(['bar', $yamlNode2], $yamlMappingKeyValuePair->data);
    }

    #[DataProvider('provideSettingDataWithInvalidDataThrowsErrorCases')]
    public function testSettingDataWithInvalidDataThrowsError(mixed $data, string $errorMessage): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair('foo', $yamlString, null);
        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair->data);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($errorMessage);

        $yamlMappingKeyValuePair->data = $data;
    }

    /**
     * @return iterable<array{data: mixed, errorMessage: string}>
     */
    public static function provideSettingDataWithInvalidDataThrowsErrorCases(): iterable
    {
        yield [
            'data' => 'A string',
            'errorMessage' => 'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
        ];

        yield [
            'data' => [
                'foo' => 'bar',
            ],
            'errorMessage' => 'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
        ];

        yield [
            'data' => ['foo'], // No data
            'errorMessage' => 'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
        ];

        yield [
            'data' => ['foo', 'bar', 'too-many-values'],
            'errorMessage' => 'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
        ];

        yield [
            'data' => [0.4, 'bar'],
            'errorMessage' => 'YamlMappingKeyValuePair key must be either an integer or a string.',
        ];

        yield [
            'data' => [new \stdClass(), 'bar'],
            'errorMessage' => 'YamlMappingKeyValuePair key must be either an integer or a string.',
        ];

        yield [
            'data' => ['foo', 'bar'],
            'errorMessage' => 'YamlMappingKeyValuePair value must be a YamlNode.',
        ];

        yield [
            'data' => ['foo', 57],
            'errorMessage' => 'YamlMappingKeyValuePair value must be a YamlNode.',
        ];

        yield [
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

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair('foo', $yamlNode1, null);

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
        $yamlMappingKeyValuePair1 = new YamlMappingKeyValuePair('foo', $yamlString, $yamlMapping1);
        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair1->data);
        $yamlMappingKeyValuePair1->data = ['bar', $yamlString];
        $this->assertSame(['bar', $yamlString], $yamlMappingKeyValuePair1->data);

        // And by using the key variable
        $yamlMappingKeyValuePair2 = new YamlMappingKeyValuePair('foo', $yamlString, $yamlMapping2);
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

        $yamlMappingKeyValuePair1 = new YamlMappingKeyValuePair('foo', $yamlNode1, $yamlMapping);
        $this->assertSame(['foo', $yamlNode1], $yamlMappingKeyValuePair1->data);
        $yamlMappingKeyValuePair1->data = ['foo', $yamlNode2];
        $this->assertSame(['foo', $yamlNode2], $yamlMappingKeyValuePair1->data);
    }

    public function testKeyVariableReturnsKey(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair1 = new YamlMappingKeyValuePair('foo', $yamlString, null);

        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair1->data);
        $this->assertSame('foo', $yamlMappingKeyValuePair1->key);

        $yamlMappingKeyValuePair2 = new YamlMappingKeyValuePair(33, $yamlString, null);

        $this->assertSame([33, $yamlString], $yamlMappingKeyValuePair2->data);
        $this->assertSame(33, $yamlMappingKeyValuePair2->key);
    }

    public function testKeyVariableUpdatesKey(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair('foo', $yamlString, null);

        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair->data);
        $this->assertSame('foo', $yamlMappingKeyValuePair->key);

        $yamlMappingKeyValuePair->key = 'bar';

        $this->assertSame(['bar', $yamlString], $yamlMappingKeyValuePair->data);
        $this->assertSame('bar', $yamlMappingKeyValuePair->key);
    }

    public function testValueVariableReturnsValue(): void
    {
        $yamlString = $this->createStub(YamlString::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair('foo', $yamlString, null);

        $this->assertSame(['foo', $yamlString], $yamlMappingKeyValuePair->data);
        $this->assertSame($yamlString, $yamlMappingKeyValuePair->value);
    }

    public function testValueVariableUpdatesValue(): void
    {
        $yamlNode1 = $this->createStub(YamlNode::class);
        $yamlNode2 = $this->createStub(YamlNode::class);

        $yamlMappingKeyValuePair = new YamlMappingKeyValuePair('foo', $yamlNode1, null);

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

        $stringKeyPair = new YamlMappingKeyValuePair('foo', $stringKeyValue, null);
        $integerKeyPair = new YamlMappingKeyValuePair(39, $integerKeyValue, null);

        $this->assertSame(['foo' => 'bar'], $stringKeyPair->dataOnly, 'A pair should keep its key.');
        $this->assertSame([39 => 'baz'], $integerKeyPair->dataOnly, 'An integer key should stay an integer key.');
    }

    public function testTheKeyTagDefaultsToNull(): void
    {
        $value = $this->createStub(YamlString::class);

        $pair = new YamlMappingKeyValuePair('foo', $value, null);

        $this->assertNull($pair->keyTag, 'A pair carries no key tag until the parser that cut one hands it over.');
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    public function testTheKeyTagIsTakenFromTheConstructorWithoutMarkingThePairAsChanged(): void
    {
        $value = $this->createStub(YamlString::class);

        $keyTag = new Tag('!!str', ' ', 10);

        $pair = new YamlMappingKeyValuePair('foo', $value, null, keyTag: $keyTag);

        $this->assertSame($keyTag, $pair->keyTag, 'The pair should hold the key tag it was constructed with.');
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    public function testSettingTheKeyTagMarksThePairAsChanged(): void
    {
        $value = $this->createStub(YamlString::class);

        $keyTag = new Tag('!Foo', ' ', 10);

        $pair = new YamlMappingKeyValuePair('foo', $value, null);
        $pair->keyTag = $keyTag;

        $this->assertSame($keyTag, $pair->keyTag, 'The pair should hold the key tag it was given.');
        $this->assertTrue($pair->wasChanged, 'Setting a key tag marks the pair as changed.');
    }

    public function testRemovingTheKeyTagMarksThePairAsChanged(): void
    {
        $value = $this->createStub(YamlString::class);

        $pair = new YamlMappingKeyValuePair('foo', $value, null, keyTag: new Tag('!!str', ' ', 10));
        $pair->keyTag = null;

        $this->assertNull($pair->keyTag, 'The pair should hold no key tag.');
        $this->assertTrue($pair->wasChanged, 'Dropping a key tag marks the pair as changed.');
    }

    public function testSettingTheValueMakesTheNodeItsParent(): void
    {
        $node = new YamlMappingKeyValuePair('a', $this->createStub(YamlNode::class), null);
        $value = $this->createStub(YamlNode::class);

        $node->value = $value;

        $this->assertSame($node, $value->parent, 'The node should become the parent of its new value.');
    }

    public function testANewKeyLeavesTheParentOfTheValueAlone(): void
    {
        $value = $this->createStub(YamlNode::class);
        $otherParent = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($value, $otherParent);
        $node = new YamlMappingKeyValuePair('a', $value, null);

        $node->key = 'b';

        $this->assertSame($otherParent, $value->parent, 'Only a new value should get the node as its parent.');
    }
}
