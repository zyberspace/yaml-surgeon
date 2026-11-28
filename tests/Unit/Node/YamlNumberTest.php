<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlNumber::class)]
#[UsesClass(NumberFormat::class)]
#[UsesClass(StringFormat::class)]
final class YamlNumberTest extends TestCase
{
    public function testDataCanBeAnInteger(): void
    {
        $yamlNumber = new YamlNumber(23);

        $this->assertSame(23, $yamlNumber->data);
    }

    public function testDataCanBeAFloat(): void
    {
        $yamlNumber = new YamlNumber(24.0);

        $this->assertSame(24.0, $yamlNumber->data);
    }

    #[DataProvider('provideNonNumberDataThrowsErrorCases')]
    public function testNonNumberDataThrowsError(mixed $nonNumberValue): void
    {
        $yamlNumber = new YamlNumber(23);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlNumber data must be an integer or a float');

        $yamlNumber->data = $nonNumberValue;
    }

    /**
     * @return iterable<string, array{nonNumberValue: mixed}>
     */
    public static function provideNonNumberDataThrowsErrorCases(): iterable
    {
        yield 'string' => [
            'nonNumberValue' => 'This is a string',
        ];

        yield 'object' => [
            'nonNumberValue' => new \stdClass(),
        ];
    }

    public function testChangingTheFormatMarksTheNumberAsChanged(): void
    {
        $format = $this->createStub(NumberFormat::class);
        $newFormat = $this->createStub(NumberFormat::class);
        $parent = $this->createStub(YamlNode::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $yamlNumber = new YamlNumber(
            23,
            format: $format,
            parent: $parent,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame($format, $yamlNumber->format, 'The number should keep the format it was parsed with.');
        $this->assertFalse($yamlNumber->wasChanged, 'A freshly parsed number is not changed.');

        $yamlNumber->format = $newFormat;

        $this->assertSame($newFormat, $yamlNumber->format, 'Writing the format should store the new format.');
        $this->assertTrue($yamlNumber->wasChanged, 'Writing the format should mark the number as changed.');
        $this->assertTrue($parent->wasChanged, 'Writing the format should mark the parent as changed.');
    }

    public function testAFormatChangeThatThrowsLeavesTheNumberUnchanged(): void
    {
        $format = $this->createStub(NumberFormat::class);
        $format->method('withSign')->willThrowException(new \InvalidArgumentException());

        $yamlNumber = new YamlNumber(23, format: $format, yaml: $this->createStub(YamlReference::class));

        try {
            $yamlNumber->format = $yamlNumber->format->withSign(NumberSign::NEGATIVE);
        } catch (\InvalidArgumentException) {
            // The format throws before the assignment, which is the point of the test
        }

        $this->assertSame($format, $yamlNumber->format, 'A failed format change should keep the old format.');
        $this->assertFalse($yamlNumber->wasChanged, 'A failed format change should not mark the number as changed.');
    }

    #[DataProvider('provideANumberBuiltInCodeGetsAFormatThatFitsItCases')]
    public function testANumberBuiltInCodeGetsAFormatThatFitsIt(
        float|int $data,
        NumberType $expectedType,
        NumberSign $expectedSign,
    ): void {
        $yamlNumber = new YamlNumber($data);

        $this->assertSame($expectedType, $yamlNumber->format->type, 'The format should get a type that fits.');
        $this->assertSame($expectedSign, $yamlNumber->format->sign, 'The format should get a sign that fits.');
    }

    /**
     * @return iterable<string, array{data: float|int, expectedType: NumberType, expectedSign: NumberSign}>
     */
    public static function provideANumberBuiltInCodeGetsAFormatThatFitsItCases(): iterable
    {
        yield 'positive integer' => [
            'data' => 5,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'negative integer' => [
            'data' => -5,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NEGATIVE,
        ];

        yield 'float' => [
            'data' => 1.5,
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NONE,
        ];
    }

    public function testANumberBuiltInCodeLeavesItsParentUnchanged(): void
    {
        $parent = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);

        $yamlNumber = new YamlNumber(-5, parent: $parent);

        $this->assertSame(NumberSign::NEGATIVE, $yamlNumber->format->sign, 'The format should get a sign that fits.');
        $this->assertFalse($parent->wasChanged, 'Fitting the format should not mark the parent as changed.');
    }

    #[DataProvider('provideChangingTheDataBringsTheFormatInLineCases')]
    public function testChangingTheDataBringsTheFormatInLine(
        NumberFormat $format,
        NumberSign $sign,
        float|int $data,
        NumberType $expectedType,
        NumberSign $expectedSign,
    ): void {
        $yamlNumber = new YamlNumber(
            1,
            format: $format->withSign($sign),
            yaml: $this->createStub(YamlReference::class),
        );

        $yamlNumber->data = $data;

        $this->assertSame($expectedType, $yamlNumber->format->type, 'The format should switch to a type that fits.');
        $this->assertSame($expectedSign, $yamlNumber->format->sign, 'The format should switch to a sign that fits.');
    }

    /**
     * @return iterable<string, array{
     *     format: NumberFormat,
     *     sign: NumberSign,
     *     data: float|int,
     *     expectedType: NumberType,
     *     expectedSign: NumberSign,
     * }>
     */
    public static function provideChangingTheDataBringsTheFormatInLineCases(): iterable
    {
        yield 'an integer stays an integer' => [
            'format' => new NumberFormat()->asInteger(),
            'sign' => NumberSign::POSITIVE,
            'data' => 5,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::POSITIVE,
        ];

        yield 'a negative integer gets a minus sign' => [
            'format' => new NumberFormat()->asInteger(),
            'sign' => NumberSign::POSITIVE,
            'data' => -5,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NEGATIVE,
        ];

        yield 'a positive integer loses its minus sign' => [
            'format' => new NumberFormat()->asInteger(),
            'sign' => NumberSign::NEGATIVE,
            'data' => 5,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'zero keeps its minus sign' => [
            'format' => new NumberFormat()->asInteger(),
            'sign' => NumberSign::NEGATIVE,
            'data' => 0,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NEGATIVE,
        ];

        yield 'zero keeps having no sign' => [
            'format' => new NumberFormat()->asInteger(),
            'sign' => NumberSign::NONE,
            'data' => 0,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'an integer that becomes a float' => [
            'format' => new NumberFormat()->asInteger(),
            'sign' => NumberSign::NONE,
            'data' => 3.5,
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'a hexadecimal stays a hexadecimal' => [
            'format' => new NumberFormat()->asHexadecimal(),
            'sign' => NumberSign::NONE,
            'data' => 26,
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'a hexadecimal can be zero' => [
            'format' => new NumberFormat()->asHexadecimal(),
            'sign' => NumberSign::NONE,
            'data' => 0,
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'a negative hexadecimal becomes an integer' => [
            'format' => new NumberFormat()->asHexadecimal(),
            'sign' => NumberSign::NONE,
            'data' => -26,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NEGATIVE,
        ];

        yield 'a negative octal becomes an integer' => [
            'format' => new NumberFormat()->asOctal(),
            'sign' => NumberSign::NONE,
            'data' => -12,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NEGATIVE,
        ];

        yield 'a hexadecimal that becomes a float' => [
            'format' => new NumberFormat()->asHexadecimal(),
            'sign' => NumberSign::NONE,
            'data' => 2.5,
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'a float stays a float' => [
            'format' => new NumberFormat()->asFloat(),
            'sign' => NumberSign::NEGATIVE,
            'data' => -1.5,
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NEGATIVE,
        ];

        yield 'an exponential stays an exponential' => [
            'format' => new NumberFormat()->asExponential(),
            'sign' => NumberSign::NONE,
            'data' => 1.5,
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'a float that becomes an integer' => [
            'format' => new NumberFormat()->asFloat(),
            'sign' => NumberSign::NONE,
            'data' => 2,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'an exponential that becomes infinity' => [
            'format' => new NumberFormat()->asExponential(),
            'sign' => NumberSign::NONE,
            'data' => -INF,
            'expectedType' => NumberType::INFINITY,
            'expectedSign' => NumberSign::NEGATIVE,
        ];

        yield 'a float that becomes not a number' => [
            'format' => new NumberFormat()->asFloat(),
            'sign' => NumberSign::NEGATIVE,
            'data' => NAN,
            'expectedType' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'infinity stays infinity' => [
            'format' => new NumberFormat()->asInfinity(),
            'sign' => NumberSign::NEGATIVE,
            'data' => INF,
            'expectedType' => NumberType::INFINITY,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'infinity that becomes a float' => [
            'format' => new NumberFormat()->asInfinity(),
            'sign' => NumberSign::NONE,
            'data' => 1.5,
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'not a number stays not a number' => [
            'format' => new NumberFormat()->asNotANumber(),
            'sign' => NumberSign::NONE,
            'data' => NAN,
            'expectedType' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
        ];

        yield 'not a number that becomes an integer' => [
            'format' => new NumberFormat()->asNotANumber(),
            'sign' => NumberSign::NONE,
            'data' => -3,
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NEGATIVE,
        ];
    }

    public function testDataOnlyIsTheNumber(): void
    {
        $yamlInteger = new YamlNumber(23);
        $yamlFloat = new YamlNumber(24.0);

        $this->assertSame(23, $yamlInteger->dataOnly, 'An integer YamlNumber is its integer as plain PHP data.');
        $this->assertSame(24.0, $yamlFloat->dataOnly, 'A float YamlNumber is its float as plain PHP data.');
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlNumber(
            1,
            format: $this->createStub(NumberFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlNumber format must be a NumberFormat.');

        $node->format = new \stdClass();
    }

    public function testRemovingTheTagOfAFloatWrittenAsAnIntegerSwitchesToAFloatFormat(): void
    {
        $number = new YamlNumber(80.0, format: new NumberFormat(), yaml: $this->createStub(YamlReference::class));
        $tag = $this->createStub(Tag::class);
        $tag->method('resolvedName')->willReturn('!!float');
        new \ReflectionObject($number)->getProperty('tag')->setRawValue($number, $tag);

        $number->tag = null;

        $this->assertSame(
            NumberType::FLOAT,
            $number->format->type,
            'Without its float tag, `80` would read as an integer, so the float should get a float format.',
        );
    }

    public function testReplacingTheFloatTagWithAnotherTagSwitchesToAFloatFormat(): void
    {
        $number = new YamlNumber(80.0, format: new NumberFormat(), yaml: $this->createStub(YamlReference::class));
        $tag = $this->createStub(Tag::class);
        $tag->method('resolvedName')->willReturn('!Foo');

        $number->tag = $tag;

        $this->assertSame(
            NumberType::FLOAT,
            $number->format->type,
            'Another tag leaves detection alone, so the float should get a float format.',
        );
    }

    public function testSettingTheFloatTagKeepsTheSpellingOfTheSource(): void
    {
        $format = new NumberFormat();
        $number = new YamlNumber(80.0, format: $format, yaml: $this->createStub(YamlReference::class));
        $tag = $this->createStub(Tag::class);
        $tag->method('resolvedName')->willReturn('!!float');

        $number->tag = $tag;

        $this->assertSame($format, $number->format, 'A float tag keeps `80` a float, so the format should stay.');
    }

    #[DataProvider('provideATagChangeDropsTheBlockScalarWithoutTheTagOfTheTypeCases')]
    public function testATagChangeDropsTheBlockScalarWithoutTheTagOfTheType(
        ?string $tagName,
        bool $keepsBlockScalar,
    ): void {
        $blockScalar = new StringFormat()->asLiteral();
        $number = new YamlNumber(1.5, format: new NumberFormat()->asFloat()->withBlockScalar($blockScalar));

        $tag = null;
        if ($tagName !== null) {
            $tag = $this->createStub(Tag::class);
            $tag->method('resolvedName')->willReturn($tagName);
        }
        $number->tag = $tag;

        $this->assertSame(
            $keepsBlockScalar ? $blockScalar : null,
            $number->format->blockScalar,
            'A block scalar reads as a number only below the tag of its type.',
        );
    }

    /**
     * @return iterable<string, array{tagName: ?string, keepsBlockScalar: bool}>
     */
    public static function provideATagChangeDropsTheBlockScalarWithoutTheTagOfTheTypeCases(): iterable
    {
        yield 'its tag !!int' => [
            'tagName' => '!!int',
            'keepsBlockScalar' => true,
        ];

        yield 'its tag !!float' => [
            'tagName' => '!!float',
            'keepsBlockScalar' => true,
        ];

        yield 'another tag' => [
            'tagName' => '!Foo',
            'keepsBlockScalar' => false,
        ];

        yield 'no tag' => [
            'tagName' => null,
            'keepsBlockScalar' => false,
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $parentClass
     */
    #[DataProvider('provideAMoveIntoAFlowCollectionDropsTheBlockScalarCases')]
    public function testAMoveIntoAFlowCollectionDropsTheBlockScalar(string $parentClass, bool $keepsBlockScalar): void
    {
        $parent = $this->createStub($parentClass);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);
        $blockScalar = new StringFormat()->asLiteral();
        $number = new YamlNumber(1.5, format: new NumberFormat()->asFloat()->withBlockScalar($blockScalar));

        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($number, $parent);
        new \ReflectionMethod($number, 'onParentChanged')->invoke($number);

        $this->assertSame(
            $keepsBlockScalar ? $blockScalar : null,
            $number->format->blockScalar,
            'A flow collection can not hold a block scalar.',
        );
    }

    /**
     * @return iterable<string, array{parentClass: class-string<YamlNode<mixed>>, keepsBlockScalar: bool}>
     */
    public static function provideAMoveIntoAFlowCollectionDropsTheBlockScalarCases(): iterable
    {
        yield 'flow sequence' => [
            'parentClass' => YamlFlowSequenceItem::class,
            'keepsBlockScalar' => false,
        ];

        yield 'flow mapping' => [
            'parentClass' => YamlFlowMappingKeyValuePair::class,
            'keepsBlockScalar' => false,
        ];

        yield 'block mapping' => [
            'parentClass' => YamlMappingKeyValuePair::class,
            'keepsBlockScalar' => true,
        ];
    }

    public function testAMoveIntoAFlowCollectionLeavesAFormatWithoutABlockScalarAlone(): void
    {
        $parent = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);
        $number = new YamlNumber(1.5, format: new NumberFormat()->asFloat());
        $format = $number->format;

        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($number, $parent);
        new \ReflectionMethod($number, 'onParentChanged')->invoke($number);

        $this->assertSame($format, $number->format, 'A number on one line should keep its format.');
    }
}
