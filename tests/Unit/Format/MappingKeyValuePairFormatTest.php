<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\MappingKeyValuePairFormat;

/**
 * @internal
 */
#[CoversClass(MappingKeyValuePairFormat::class)]
final class MappingKeyValuePairFormatTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $format = new MappingKeyValuePairFormat();

        $this->assertSame(0, $format->blankLinesBefore, 'A new pair should follow the line above directly.');
        $this->assertSame(StringType::PLAIN, $format->keyType, 'A new pair should have a plain key.');
        $this->assertSame(1, $format->spacesBeforeKey, 'A new key should stand one space behind its tag.');
        $this->assertSame(0, $format->spacesBeforeColon, 'A new pair should have no space in front of the colon.');
        $this->assertSame(
            0,
            $format->lineBreaksBeforeProperties,
            'The properties of a new value should stand on the line of the key.',
        );
        $this->assertNull($format->spacesBeforeProperties, 'The properties of a new value should have usual spacing.');
        $this->assertSame(
            0,
            $format->lineBreaksBetweenProperties,
            'The anchor and the tag of a new value should stand on one line.',
        );
        $this->assertNull($format->spacesBetweenProperties, 'The anchor and the tag should have usual spacing.');
        $this->assertSame(0, $format->lineBreaksBeforeValue, 'A new value should stand on the line of the key.');
        $this->assertNull($format->spacesBeforeValue, 'A new value should have usual spacing.');
        $this->assertSame(
            LineCommentPlacement::IN_FRONT_OF_ENTRY,
            $format->valueCommentPlacement,
            'The comment lines of a new value should stand in front of the key.',
        );
        $this->assertFalse(
            $format->isValueTrailingCommentBehindKey,
            'The trailing comment of a new value should stand behind its properties.',
        );
    }

    public function testWithKeyType(): void
    {
        $format = new MappingKeyValuePairFormat()->withBlankLinesBefore(1)->withSpacesBeforeValue(3);

        $newFormat = $format->withKeyType(StringType::DOUBLE_QUOTED);

        $this->assertNotSame($format, $newFormat, 'withKeyType() should return a new format.');
        $this->assertSame(
            StringType::DOUBLE_QUOTED,
            $newFormat->keyType,
            'The new format should carry the key type it was given.',
        );
        $this->assertSame(3, $newFormat->spacesBeforeValue, 'withKeyType() should keep the spacing.');
        $this->assertSame(StringType::PLAIN, $format->keyType, 'The original format should not change.');
    }

    #[DataProvider('provideWithKeyTypeGuardsAgainstABlockScalarCases')]
    public function testWithKeyTypeGuardsAgainstABlockScalar(StringType $keyType): void
    {
        $format = new MappingKeyValuePairFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(\sprintf(
            'MappingKeyValuePairFormat $keyType must not be %s. A key is never a block scalar.',
            $keyType->name,
        ));

        $format->withKeyType($keyType);
    }

    /**
     * @return iterable<string, array{keyType: StringType}>
     */
    public static function provideWithKeyTypeGuardsAgainstABlockScalarCases(): iterable
    {
        yield 'literal' => [
            'keyType' => StringType::LITERAL,
        ];

        yield 'folded' => [
            'keyType' => StringType::FOLDED,
        ];
    }

    #[DataProvider('provideEveryKeyTypeGuardsTheCountsCases')]
    public function testEveryKeyTypeGuardsTheCounts(StringType $keyType): void
    {
        $format = new MappingKeyValuePairFormat()->withKeyType($keyType);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('MappingKeyValuePairFormat $blankLinesBefore must not be negative.');

        $format->withBlankLinesBefore(-1);
    }

    /**
     * @return iterable<string, array{keyType: StringType}>
     */
    public static function provideEveryKeyTypeGuardsTheCountsCases(): iterable
    {
        yield 'plain' => [
            'keyType' => StringType::PLAIN,
        ];

        yield 'single-quoted' => [
            'keyType' => StringType::SINGLE_QUOTED,
        ];

        yield 'double-quoted' => [
            'keyType' => StringType::DOUBLE_QUOTED,
        ];
    }

    #[DataProvider('provideEveryCountSetterKeepsItsValueCases')]
    public function testEveryCountSetterKeepsItsValue(string $setter, string $property, int $value): void
    {
        $format = new MappingKeyValuePairFormat();

        $newFormat = $format->{$setter}($value);

        $this->assertNotSame($format, $newFormat, 'The setter should return a new format.');
        $this->assertSame($value, $newFormat->{$property}, 'The new format should carry the count it was given.');
        $this->assertSame(
            new MappingKeyValuePairFormat()->{$property},
            $format->{$property},
            'The original format should not change.',
        );
    }

    /**
     * @return iterable<string, array{setter: string, property: string, value: int}>
     */
    public static function provideEveryCountSetterKeepsItsValueCases(): iterable
    {
        $setters = [
            'above the entry' => [
                'setter' => 'withBlankLinesBefore',
                'property' => 'blankLinesBefore',
            ],
            'in front of the colon' => [
                'setter' => 'withSpacesBeforeColon',
                'property' => 'spacesBeforeColon',
            ],
            'in front of the properties' => [
                'setter' => 'withLineBreaksBeforeProperties',
                'property' => 'lineBreaksBeforeProperties',
            ],
            'between the properties' => [
                'setter' => 'withLineBreaksBetweenProperties',
                'property' => 'lineBreaksBetweenProperties',
            ],
            'in front of the value' => [
                'setter' => 'withLineBreaksBeforeValue',
                'property' => 'lineBreaksBeforeValue',
            ],
        ];
        foreach ($setters as $name => $count) {
            foreach ([0, 1, 2] as $value) {
                yield $name.' '.$value => [
                    'setter' => $count['setter'],
                    'property' => $count['property'],
                    'value' => $value,
                ];
            }
        }
    }

    #[DataProvider('provideEveryCountSetterGuardsAgainstANegativeNumberCases')]
    public function testEveryCountSetterGuardsAgainstANegativeNumber(string $setter, string $property): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(\sprintf('MappingKeyValuePairFormat $%s must not be negative.', $property));

        new MappingKeyValuePairFormat()->{$setter}(-1);
    }

    /**
     * @return iterable<string, array{setter: string, property: string}>
     */
    public static function provideEveryCountSetterGuardsAgainstANegativeNumberCases(): iterable
    {
        yield 'above the entry' => [
            'setter' => 'withBlankLinesBefore',
            'property' => 'blankLinesBefore',
        ];

        yield 'in front of the colon' => [
            'setter' => 'withSpacesBeforeColon',
            'property' => 'spacesBeforeColon',
        ];

        yield 'in front of the properties' => [
            'setter' => 'withLineBreaksBeforeProperties',
            'property' => 'lineBreaksBeforeProperties',
        ];

        yield 'between the properties' => [
            'setter' => 'withLineBreaksBetweenProperties',
            'property' => 'lineBreaksBetweenProperties',
        ];

        yield 'in front of the value' => [
            'setter' => 'withLineBreaksBeforeValue',
            'property' => 'lineBreaksBeforeValue',
        ];
    }

    public function testWithSpacesBeforeKey(): void
    {
        $format = new MappingKeyValuePairFormat();

        $newFormat = $format->withSpacesBeforeKey(3);

        $this->assertNotSame($format, $newFormat, 'withSpacesBeforeKey() should return a new format.');
        $this->assertSame(3, $newFormat->spacesBeforeKey, 'The new format should carry the spaces it was given.');
        $this->assertSame(1, $format->spacesBeforeKey, 'The original format should not change.');
    }

    public function testWithSpacesBeforeKeyGuardsAgainstNoSpace(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'MappingKeyValuePairFormat $spacesBeforeKey must be at least 1, because a tag ends at a space.',
        );

        new MappingKeyValuePairFormat()->withSpacesBeforeKey(0);
    }

    #[DataProvider('provideEverySpacesSetterKeepsItsValueCases')]
    public function testEverySpacesSetterKeepsItsValue(string $setter, string $property, ?int $value): void
    {
        $format = new MappingKeyValuePairFormat()->{$setter}(5);

        $newFormat = $format->{$setter}($value);

        $this->assertNotSame($format, $newFormat, 'The setter should return a new format.');
        $this->assertSame($value, $newFormat->{$property}, 'The new format should carry the spaces it was given.');
        $this->assertSame(5, $format->{$property}, 'The original format should not change.');
    }

    /**
     * @return iterable<string, array{setter: string, property: string, value: null|int}>
     */
    public static function provideEverySpacesSetterKeepsItsValueCases(): iterable
    {
        $setters = [
            'in front of the properties' => [
                'setter' => 'withSpacesBeforeProperties',
                'property' => 'spacesBeforeProperties',
            ],
            'between the properties' => [
                'setter' => 'withSpacesBetweenProperties',
                'property' => 'spacesBetweenProperties',
            ],
            'in front of the value' => [
                'setter' => 'withSpacesBeforeValue',
                'property' => 'spacesBeforeValue',
            ],
        ];
        foreach ($setters as $name => $spaces) {
            foreach (['usual' => null, 'negative' => -1, 'none' => 0, 'three' => 3] as $valueName => $value) {
                yield $name.' '.$valueName => [
                    'setter' => $spaces['setter'],
                    'property' => $spaces['property'],
                    'value' => $value,
                ];
            }
        }
    }

    #[DataProvider('provideWithValueCommentPlacementCases')]
    public function testWithValueCommentPlacement(LineCommentPlacement $placement): void
    {
        $format = new MappingKeyValuePairFormat();

        $newFormat = $format->withValueCommentPlacement($placement);

        $this->assertNotSame($format, $newFormat, 'withValueCommentPlacement() should return a new format.');
        $this->assertSame(
            $placement,
            $newFormat->valueCommentPlacement,
            'The new format should carry the place of the comment lines it was given.',
        );
        $this->assertSame(
            LineCommentPlacement::IN_FRONT_OF_ENTRY,
            $format->valueCommentPlacement,
            'The original format should not change.',
        );
    }

    /**
     * @return iterable<string, array{placement: LineCommentPlacement}>
     */
    public static function provideWithValueCommentPlacementCases(): iterable
    {
        yield 'in front of properties' => [
            'placement' => LineCommentPlacement::IN_FRONT_OF_PROPERTIES,
        ];

        yield 'behind properties' => [
            'placement' => LineCommentPlacement::BEHIND_PROPERTIES,
        ];
    }

    public function testWithIsValueTrailingCommentBehindKey(): void
    {
        $format = new MappingKeyValuePairFormat();

        $newFormat = $format->withIsValueTrailingCommentBehindKey(true);

        $this->assertNotSame($format, $newFormat, 'withIsValueTrailingCommentBehindKey() should return a new format.');
        $this->assertTrue($newFormat->isValueTrailingCommentBehindKey, 'The new format should carry the value.');
        $this->assertFalse($format->isValueTrailingCommentBehindKey, 'The original format should not change.');
    }
}
