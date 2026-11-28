<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;

/**
 * @internal
 */
#[CoversClass(FlowMappingKeyValuePairFormat::class)]
final class FlowMappingKeyValuePairFormatTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $this->assertSame(StringType::PLAIN, $format->keyType, 'A new pair should have a plain key.');
        $this->assertSame(0, $format->lineBreaksBefore, 'A new pair should have no line break in front of it.');
        $this->assertSame(
            0,
            $format->lineBreaksBetweenKeyProperties,
            'A new pair should have no line break between the properties of its key.',
        );
        $this->assertSame(0, $format->lineBreaksBeforeKey, 'A new pair should have no line break in front of its key.');
        $this->assertSame(
            0,
            $format->lineBreaksBeforeColon,
            'A new pair should have no line break in front of its colon.',
        );
        $this->assertSame(
            0,
            $format->lineBreaksBeforeProperties,
            'A new pair should have no line break in front of the properties.',
        );
        $this->assertSame(
            0,
            $format->lineBreaksBetweenProperties,
            'A new pair should have no line break between the properties.',
        );
        $this->assertSame(
            0,
            $format->lineBreaksBeforeValue,
            'A new pair should have no line break in front of the value.',
        );
        $this->assertSame(
            0,
            $format->lineBreaksBeforeComma,
            'A new pair should have no line break in front of the comma.',
        );
        $this->assertNull($format->spacesBefore, 'A new pair should have usual spacing in front of it.');
        $this->assertNull(
            $format->spacesBetweenKeyProperties,
            'A new pair should have usual spacing between the properties of its key.',
        );
        $this->assertNull($format->spacesBeforeKey, 'A new pair should have usual spacing in front of its key.');
        $this->assertNull($format->spacesBeforeColon, 'A new pair should have usual spacing in front of its colon.');
        $this->assertNull(
            $format->spacesBeforeProperties,
            'A new pair should have usual spacing in front of the properties.',
        );
        $this->assertNull(
            $format->spacesBetweenProperties,
            'A new pair should have usual spacing between the properties.',
        );
        $this->assertNull($format->spacesBeforeValue, 'A new pair should have usual spacing in front of the value.');
        $this->assertNull($format->spacesBeforeComma, 'A new pair should have usual spacing in front of the comma.');
        $this->assertSame(
            LineCommentPlacement::IN_FRONT_OF_ENTRY,
            $format->valueCommentPlacement,
            'The comment lines of a new value should stand in front of the pair.',
        );
    }

    public function testWithKeyType(): void
    {
        $format = new FlowMappingKeyValuePairFormat()->withSpacesBeforeValue(0);

        $newFormat = $format->withKeyType(StringType::DOUBLE_QUOTED);

        $this->assertNotSame($format, $newFormat, 'withKeyType() should return a new format.');
        $this->assertSame(
            StringType::DOUBLE_QUOTED,
            $newFormat->keyType,
            'The new format should carry the key type it was given.',
        );
        $this->assertSame(0, $newFormat->spacesBeforeValue, 'withKeyType() should keep the spacing.');
        $this->assertSame(StringType::PLAIN, $format->keyType, 'The original format should not change.');
    }

    #[DataProvider('provideWithKeyTypeGuardsAgainstABlockScalarCases')]
    public function testWithKeyTypeGuardsAgainstABlockScalar(StringType $keyType): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(\sprintf(
            'FlowMappingKeyValuePairFormat $keyType must not be %s. A key is never a block scalar.',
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
        $format = new FlowMappingKeyValuePairFormat()->withKeyType($keyType);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('FlowMappingKeyValuePairFormat $lineBreaksBefore must not be negative.');

        $format->withLineBreaksBefore(-1);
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
        $format = new FlowMappingKeyValuePairFormat();

        $newFormat = $format->{$setter}($value);

        $this->assertNotSame($format, $newFormat, 'The setter should return a new format.');
        $this->assertSame($value, $newFormat->{$property}, 'The new format should carry the count it was given.');
        $this->assertSame(
            new FlowMappingKeyValuePairFormat()->{$property},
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
            'in front of the entry' => [
                'setter' => 'withLineBreaksBefore',
                'property' => 'lineBreaksBefore',
            ],
            'between the properties of the key' => [
                'setter' => 'withLineBreaksBetweenKeyProperties',
                'property' => 'lineBreaksBetweenKeyProperties',
            ],
            'in front of the key' => [
                'setter' => 'withLineBreaksBeforeKey',
                'property' => 'lineBreaksBeforeKey',
            ],
            'in front of the colon' => [
                'setter' => 'withLineBreaksBeforeColon',
                'property' => 'lineBreaksBeforeColon',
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
            'in front of the comma' => [
                'setter' => 'withLineBreaksBeforeComma',
                'property' => 'lineBreaksBeforeComma',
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
        $this->expectExceptionMessageIs(\sprintf('FlowMappingKeyValuePairFormat $%s must not be negative.', $property));

        new FlowMappingKeyValuePairFormat()->{$setter}(-1);
    }

    /**
     * @return iterable<string, array{setter: string, property: string}>
     */
    public static function provideEveryCountSetterGuardsAgainstANegativeNumberCases(): iterable
    {
        yield 'in front of the entry' => [
            'setter' => 'withLineBreaksBefore',
            'property' => 'lineBreaksBefore',
        ];

        yield 'between the properties of the key' => [
            'setter' => 'withLineBreaksBetweenKeyProperties',
            'property' => 'lineBreaksBetweenKeyProperties',
        ];

        yield 'in front of the key' => [
            'setter' => 'withLineBreaksBeforeKey',
            'property' => 'lineBreaksBeforeKey',
        ];

        yield 'in front of the colon' => [
            'setter' => 'withLineBreaksBeforeColon',
            'property' => 'lineBreaksBeforeColon',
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

        yield 'in front of the comma' => [
            'setter' => 'withLineBreaksBeforeComma',
            'property' => 'lineBreaksBeforeComma',
        ];
    }

    #[DataProvider('provideEverySpacesSetterKeepsItsValueCases')]
    public function testEverySpacesSetterKeepsItsValue(string $setter, string $property, ?int $value): void
    {
        $format = new FlowMappingKeyValuePairFormat()->{$setter}(5);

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
            'in front of the entry' => [
                'setter' => 'withSpacesBefore',
                'property' => 'spacesBefore',
            ],
            'between the properties of the key' => [
                'setter' => 'withSpacesBetweenKeyProperties',
                'property' => 'spacesBetweenKeyProperties',
            ],
            'in front of the key' => [
                'setter' => 'withSpacesBeforeKey',
                'property' => 'spacesBeforeKey',
            ],
            'in front of the colon' => [
                'setter' => 'withSpacesBeforeColon',
                'property' => 'spacesBeforeColon',
            ],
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
            'in front of the comma' => [
                'setter' => 'withSpacesBeforeComma',
                'property' => 'spacesBeforeComma',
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
        $format = new FlowMappingKeyValuePairFormat();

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
}
