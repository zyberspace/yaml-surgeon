<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;

/**
 * @internal
 */
#[CoversClass(YamlBoolean::class)]
#[UsesClass(BooleanFormat::class)]
#[UsesClass(StringFormat::class)]
final class YamlBooleanTest extends TestCase
{
    public function testDataCanBeTrue(): void
    {
        $yamlBoolean = new YamlBoolean(true, format: $this->createStub(BooleanFormat::class));

        $this->assertTrue($yamlBoolean->data, 'A YamlBoolean holds true.');
    }

    public function testDataCanBeFalse(): void
    {
        $yamlBoolean = new YamlBoolean(false, format: $this->createStub(BooleanFormat::class));

        $this->assertFalse($yamlBoolean->data, 'A YamlBoolean holds false.');
    }

    #[DataProvider('provideNonBooleanDataThrowsErrorCases')]
    public function testNonBooleanDataThrowsError(mixed $nonBooleanValue): void
    {
        $yamlBoolean = new YamlBoolean(true, format: $this->createStub(BooleanFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlBoolean data must be a boolean.');

        $yamlBoolean->data = $nonBooleanValue;
    }

    /**
     * @return iterable<string, array{nonBooleanValue: mixed}>
     */
    public static function provideNonBooleanDataThrowsErrorCases(): iterable
    {
        yield 'the string spelling of true' => [
            'nonBooleanValue' => 'true',
        ];

        yield 'one' => [
            'nonBooleanValue' => 1,
        ];

        yield 'zero' => [
            'nonBooleanValue' => 0,
        ];

        yield 'null' => [
            'nonBooleanValue' => null,
        ];

        yield 'object' => [
            'nonBooleanValue' => new \stdClass(),
        ];
    }

    public function testChangingTheFormatMarksTheBooleanAsChanged(): void
    {
        $format = $this->createStub(BooleanFormat::class);
        $newFormat = $this->createStub(BooleanFormat::class);
        $parent = $this->createStub(YamlNode::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $booleanNode = new YamlBoolean(true, format: $format, parent: $parent);

        $this->assertSame($format, $booleanNode->format, 'The boolean should keep the format it was parsed with.');
        $this->assertFalse($booleanNode->wasChanged, 'A freshly parsed boolean is not changed.');

        $booleanNode->format = $newFormat;

        $this->assertSame($newFormat, $booleanNode->format, 'Writing the format should store the new format.');
        $this->assertTrue($booleanNode->wasChanged, 'Writing the format should mark the boolean as changed.');
        $this->assertTrue($parent->wasChanged, 'Writing the format should mark the parent as changed.');
    }

    public function testDataOnlyIsTheBoolean(): void
    {
        $yamlBooleanTrue = new YamlBoolean(true, format: $this->createStub(BooleanFormat::class));
        $yamlBooleanFalse = new YamlBoolean(false, format: $this->createStub(BooleanFormat::class));

        $this->assertTrue($yamlBooleanTrue->dataOnly, 'A true YamlBoolean is true as plain PHP data.');
        $this->assertFalse($yamlBooleanFalse->dataOnly, 'A false YamlBoolean is false as plain PHP data.');
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlBoolean(true, format: $this->createStub(BooleanFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlBoolean format must be a BooleanFormat.');

        $node->format = new \stdClass();
    }

    #[DataProvider('provideATagChangeDropsTheBlockScalarWithoutTheTagOfTheTypeCases')]
    public function testATagChangeDropsTheBlockScalarWithoutTheTagOfTheType(
        ?string $tagName,
        bool $keepsBlockScalar,
    ): void {
        $blockScalar = new StringFormat()->asLiteral();
        $boolean = new YamlBoolean(true, format: new BooleanFormat()->withBlockScalar($blockScalar));

        $tag = null;
        if ($tagName !== null) {
            $tag = $this->createStub(Tag::class);
            $tag->method('resolvedName')->willReturn($tagName);
        }
        $boolean->tag = $tag;

        $this->assertSame(
            $keepsBlockScalar ? $blockScalar : null,
            $boolean->format->blockScalar,
            'A block scalar reads as a boolean only below the tag of its type.',
        );
    }

    /**
     * @return iterable<string, array{tagName: ?string, keepsBlockScalar: bool}>
     */
    public static function provideATagChangeDropsTheBlockScalarWithoutTheTagOfTheTypeCases(): iterable
    {
        yield 'its tag !!bool' => [
            'tagName' => '!!bool',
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
        $boolean = new YamlBoolean(true, format: new BooleanFormat()->withBlockScalar($blockScalar));

        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($boolean, $parent);
        new \ReflectionMethod($boolean, 'onParentChanged')->invoke($boolean);

        $this->assertSame(
            $keepsBlockScalar ? $blockScalar : null,
            $boolean->format->blockScalar,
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
        $boolean = new YamlBoolean(true, format: new BooleanFormat());
        $format = $boolean->format;

        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($boolean, $parent);
        new \ReflectionMethod($boolean, 'onParentChanged')->invoke($boolean);

        $this->assertSame($format, $boolean->format, 'A boolean on one line should keep its format.');
    }
}
