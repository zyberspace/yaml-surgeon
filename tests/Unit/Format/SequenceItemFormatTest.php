<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Format\SequenceItemFormat;

/**
 * @internal
 */
#[CoversClass(SequenceItemFormat::class)]
final class SequenceItemFormatTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $format = new SequenceItemFormat();

        $this->assertSame(0, $format->blankLinesBefore, 'A new entry should follow the line above directly.');
        $this->assertSame(
            0,
            $format->lineBreaksBeforeProperties,
            'The properties of a new value should stand on the line of the "-".',
        );
        $this->assertNull($format->spacesBeforeProperties, 'The properties of a new value should have usual spacing.');
        $this->assertSame(
            0,
            $format->lineBreaksBetweenProperties,
            'The anchor and the tag of a new value should stand on one line.',
        );
        $this->assertNull($format->spacesBetweenProperties, 'The anchor and the tag should have usual spacing.');
        $this->assertSame(0, $format->lineBreaksBeforeValue, 'A new value should stand on the line of the "-".');
        $this->assertNull($format->spacesBeforeValue, 'A new value should have usual spacing.');
        $this->assertSame(
            LineCommentPlacement::IN_FRONT_OF_ENTRY,
            $format->valueCommentPlacement,
            'The comment lines of a new value should stand in front of the "-".',
        );
        $this->assertFalse(
            $format->isValueTrailingCommentBehindIndicator,
            'The trailing comment of a new value should stand behind its properties.',
        );
    }

    #[DataProvider('provideEveryCountSetterKeepsItsValueCases')]
    public function testEveryCountSetterKeepsItsValue(string $setter, string $property, int $value): void
    {
        $format = new SequenceItemFormat();

        $newFormat = $format->{$setter}($value);

        $this->assertNotSame($format, $newFormat, 'The setter should return a new format.');
        $this->assertSame($value, $newFormat->{$property}, 'The new format should carry the count it was given.');
        $this->assertSame(
            new SequenceItemFormat()->{$property},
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
        $this->expectExceptionMessageIs(\sprintf('SequenceItemFormat $%s must not be negative.', $property));

        new SequenceItemFormat()->{$setter}(-1);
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

    #[DataProvider('provideEverySpacesSetterKeepsItsValueCases')]
    public function testEverySpacesSetterKeepsItsValue(string $setter, string $property, ?int $value): void
    {
        $format = new SequenceItemFormat()->{$setter}(5);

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
        $format = new SequenceItemFormat();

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

    public function testWithIsValueTrailingCommentBehindIndicator(): void
    {
        $format = new SequenceItemFormat();

        $newFormat = $format->withIsValueTrailingCommentBehindIndicator(true);

        $this->assertNotSame(
            $format,
            $newFormat,
            'withIsValueTrailingCommentBehindIndicator() should return a new format.',
        );
        $this->assertTrue($newFormat->isValueTrailingCommentBehindIndicator, 'The new format should carry the value.');
        $this->assertFalse($format->isValueTrailingCommentBehindIndicator, 'The original format should not change.');
    }
}
