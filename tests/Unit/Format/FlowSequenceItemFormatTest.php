<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Format\FlowSequenceItemFormat;

/**
 * @internal
 */
#[CoversClass(FlowSequenceItemFormat::class)]
final class FlowSequenceItemFormatTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $format = new FlowSequenceItemFormat();

        $this->assertSame(0, $format->lineBreaksBefore, 'A new entry should stand on the line of the opener or comma.');
        $this->assertNull($format->spacesBefore, 'A new entry should have usual spacing.');
        $this->assertSame(
            0,
            $format->lineBreaksBetweenProperties,
            'The anchor and the tag of a new value should stand on one line.',
        );
        $this->assertNull($format->spacesBetweenProperties, 'The anchor and the tag should have usual spacing.');
        $this->assertSame(0, $format->lineBreaksBeforeValue, 'A new value should stand on the line of its properties.');
        $this->assertNull($format->spacesBeforeValue, 'A new value should have usual spacing.');
        $this->assertSame(0, $format->lineBreaksBeforeComma, 'The comma of a new entry should follow it directly.');
        $this->assertNull($format->spacesBeforeComma, 'The comma of a new entry should have usual spacing.');
        $this->assertSame(
            LineCommentPlacement::IN_FRONT_OF_ENTRY,
            $format->valueCommentPlacement,
            'The comment lines of a new value should stand in front of the entry.',
        );
    }

    #[DataProvider('provideEveryCountSetterKeepsItsValueCases')]
    public function testEveryCountSetterKeepsItsValue(string $setter, string $property, int $value): void
    {
        $format = new FlowSequenceItemFormat();

        $newFormat = $format->{$setter}($value);

        $this->assertNotSame($format, $newFormat, 'The setter should return a new format.');
        $this->assertSame($value, $newFormat->{$property}, 'The new format should carry the count it was given.');
        $this->assertSame(
            new FlowSequenceItemFormat()->{$property},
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
        $this->expectExceptionMessageIs(\sprintf('FlowSequenceItemFormat $%s must not be negative.', $property));

        new FlowSequenceItemFormat()->{$setter}(-1);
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
        $format = new FlowSequenceItemFormat()->{$setter}(5);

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
        $format = new FlowSequenceItemFormat();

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
        yield 'in front of entry' => [
            'placement' => LineCommentPlacement::IN_FRONT_OF_ENTRY,
        ];

        yield 'behind properties' => [
            'placement' => LineCommentPlacement::BEHIND_PROPERTIES,
        ];
    }

    public function testWithValueCommentPlacementGuardsAgainstInFrontOfProperties(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'FlowSequenceItemFormat $valueCommentPlacement must not be IN_FRONT_OF_PROPERTIES. A flow sequence entry '
            .'starts with its properties.',
        );

        new FlowSequenceItemFormat()->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES);
    }
}
