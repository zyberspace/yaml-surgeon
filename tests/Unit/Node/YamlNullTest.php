<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequenceItem;

/**
 * @internal
 */
#[CoversClass(YamlNull::class)]
final class YamlNullTest extends TestCase
{
    public function testDataCanBeNull(): void
    {
        $yamlNull = new YamlNull(format: $this->createStub(NullFormat::class));

        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNull($yamlNull->data, 'A YamlNull holds null.');
    }

    #[DataProvider('provideNonNullDataThrowsErrorCases')]
    public function testNonNullDataThrowsError(mixed $nonNullValue): void
    {
        $yamlNull = new YamlNull(format: $this->createStub(NullFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlNull data must be null.');

        $yamlNull->data = $nonNullValue;
    }

    /**
     * @return iterable<string, array{nonNullValue: mixed}>
     */
    public static function provideNonNullDataThrowsErrorCases(): iterable
    {
        yield 'the string spelling of null' => [
            'nonNullValue' => 'null',
        ];

        yield 'empty string' => [
            'nonNullValue' => '',
        ];

        yield 'zero' => [
            'nonNullValue' => 0,
        ];

        yield 'false' => [
            'nonNullValue' => false,
        ];

        yield 'empty array' => [
            'nonNullValue' => [],
        ];

        yield 'object' => [
            'nonNullValue' => new \stdClass(),
        ];
    }

    public function testChangingTheFormatMarksTheNullAsChanged(): void
    {
        $format = $this->createStub(NullFormat::class);
        $newFormat = $this->createStub(NullFormat::class);
        $parent = $this->createStub(YamlNode::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $nullNode = new YamlNull(format: $format, parent: $parent);

        $this->assertSame($format, $nullNode->format, 'The null should keep the format it was parsed with.');
        $this->assertFalse($nullNode->wasChanged, 'A freshly parsed null is not changed.');

        $nullNode->format = $newFormat;

        $this->assertSame($newFormat, $nullNode->format, 'Writing the format should store the new format.');
        $this->assertTrue($nullNode->wasChanged, 'Writing the format should mark the null as changed.');
        $this->assertTrue($parent->wasChanged, 'Writing the format should mark the parent as changed.');
    }

    public function testDataOnlyIsNull(): void
    {
        $yamlNull = new YamlNull(format: $this->createStub(NullFormat::class));

        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNull($yamlNull->dataOnly, 'A YamlNull is null as plain PHP data.');
    }

    public function testAnEmptyNullMovedIntoAFlowSequenceIsWrittenAsAWord(): void
    {
        $item = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($item, null);
        $wordFormat = $this->createStub(NullFormat::class);
        $format = $this->createMock(NullFormat::class);
        new \ReflectionProperty(NullFormat::class, 'type')->setValue($format, NullType::EMPTY);
        $format->expects($this->once())->method('withType')->with(NullType::WORD)->willReturn($wordFormat);

        $yamlNull = new YamlNull(format: $format);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($yamlNull, $item);
        new \ReflectionMethod($yamlNull, 'onParentChanged')->invoke($yamlNull);

        $this->assertSame($wordFormat, $yamlNull->format, 'An empty entry of a flow sequence would be dropped.');
        $this->assertTrue($yamlNull->wasChanged, 'A null with a new spelling is changed.');
    }

    /**
     * @param class-string<YamlNode<mixed>> $parentClass
     */
    #[DataProvider('provideANullMovedIntoAnotherParentKeepsItsFormatCases')]
    public function testANullMovedIntoAnotherParentKeepsItsFormat(string $parentClass, NullType $type): void
    {
        $parent = $this->createStub($parentClass);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);
        $format = $this->createMock(NullFormat::class);
        new \ReflectionProperty(NullFormat::class, 'type')->setValue($format, $type);
        $format->expects($this->never())->method('withType');

        $yamlNull = new YamlNull(format: $format);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($yamlNull, $parent);
        new \ReflectionMethod($yamlNull, 'onParentChanged')->invoke($yamlNull);

        $this->assertSame($format, $yamlNull->format, 'A null that fits its new parent should keep its format.');
        $this->assertFalse($yamlNull->wasChanged, 'A null that keeps its format is not changed.');
    }

    /**
     * @return iterable<string, array{parentClass: class-string<YamlNode<mixed>>, type: NullType}>
     */
    public static function provideANullMovedIntoAnotherParentKeepsItsFormatCases(): iterable
    {
        yield 'tilde in a flow sequence' => [
            'parentClass' => YamlFlowSequenceItem::class,
            'type' => NullType::TILDE,
        ];

        yield 'empty in a flow mapping' => [
            'parentClass' => YamlFlowMappingKeyValuePair::class,
            'type' => NullType::EMPTY,
        ];

        yield 'empty in a block sequence' => [
            'parentClass' => YamlSequenceItem::class,
            'type' => NullType::EMPTY,
        ];
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlNull(format: $this->createStub(NullFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlNull format must be a NullFormat.');

        $node->format = new \stdClass();
    }
}
