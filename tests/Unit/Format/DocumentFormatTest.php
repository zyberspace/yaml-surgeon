<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Format\DocumentFormat;

/**
 * @internal
 */
#[CoversClass(DocumentFormat::class)]
final class DocumentFormatTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $format = new DocumentFormat();

        $this->assertSame(
            0,
            $format->blankLinesBeforeStartMarker,
            'A new document should have no blank lines above its "---" line.',
        );
        $this->assertSame(
            0,
            $format->lineBreaksBeforeProperties,
            'The properties of a new root node should stand on the line of the "---".',
        );
        $this->assertNull(
            $format->spacesBeforeProperties,
            'The properties of a new root node should have usual spacing.',
        );
        $this->assertSame(
            0,
            $format->lineBreaksBetweenProperties,
            'The anchor and the tag of a new root node should stand on one line.',
        );
        $this->assertNull($format->spacesBetweenProperties, 'The anchor and the tag should have usual spacing.');
        $this->assertSame(
            1,
            $format->lineBreaksBeforeRootNode,
            'A new root node should start on the line below the "---" or its properties.',
        );
        $this->assertNull($format->spacesBeforeRootNode, 'A new root node should have usual spacing.');
        $this->assertSame(
            LineCommentPlacement::BEHIND_PROPERTIES,
            $format->rootNodeCommentPlacement,
            'The comment lines of a new root node should stand behind its properties.',
        );
        $this->assertSame(
            0,
            $format->blankLinesBehindRootNode,
            'A new document should have no blank lines behind its root node.',
        );
        $this->assertSame(
            0,
            $format->blankLinesBehindEndMarker,
            'A new document should have no blank lines behind its "..." line.',
        );
    }

    #[DataProvider('provideEveryCountSetterKeepsItsValueCases')]
    public function testEveryCountSetterKeepsItsValue(string $setter, string $property, int $value): void
    {
        $format = new DocumentFormat();

        $newFormat = $format->{$setter}($value);

        $this->assertNotSame($format, $newFormat, 'The setter should return a new format.');
        $this->assertSame($value, $newFormat->{$property}, 'The new format should carry the count it was given.');
        $this->assertSame(
            new DocumentFormat()->{$property},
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
            'above the start marker' => [
                'setter' => 'withBlankLinesBeforeStartMarker',
                'property' => 'blankLinesBeforeStartMarker',
            ],
            'in front of the properties' => [
                'setter' => 'withLineBreaksBeforeProperties',
                'property' => 'lineBreaksBeforeProperties',
            ],
            'between the properties' => [
                'setter' => 'withLineBreaksBetweenProperties',
                'property' => 'lineBreaksBetweenProperties',
            ],
            'in front of the root node' => [
                'setter' => 'withLineBreaksBeforeRootNode',
                'property' => 'lineBreaksBeforeRootNode',
            ],
            'behind the root node' => [
                'setter' => 'withBlankLinesBehindRootNode',
                'property' => 'blankLinesBehindRootNode',
            ],
            'behind the end marker' => [
                'setter' => 'withBlankLinesBehindEndMarker',
                'property' => 'blankLinesBehindEndMarker',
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
        $this->expectExceptionMessageIs(\sprintf('DocumentFormat $%s must not be negative.', $property));

        new DocumentFormat()->{$setter}(-1);
    }

    /**
     * @return iterable<string, array{setter: string, property: string}>
     */
    public static function provideEveryCountSetterGuardsAgainstANegativeNumberCases(): iterable
    {
        yield 'above the start marker' => [
            'setter' => 'withBlankLinesBeforeStartMarker',
            'property' => 'blankLinesBeforeStartMarker',
        ];

        yield 'in front of the properties' => [
            'setter' => 'withLineBreaksBeforeProperties',
            'property' => 'lineBreaksBeforeProperties',
        ];

        yield 'between the properties' => [
            'setter' => 'withLineBreaksBetweenProperties',
            'property' => 'lineBreaksBetweenProperties',
        ];

        yield 'in front of the root node' => [
            'setter' => 'withLineBreaksBeforeRootNode',
            'property' => 'lineBreaksBeforeRootNode',
        ];

        yield 'behind the root node' => [
            'setter' => 'withBlankLinesBehindRootNode',
            'property' => 'blankLinesBehindRootNode',
        ];

        yield 'behind the end marker' => [
            'setter' => 'withBlankLinesBehindEndMarker',
            'property' => 'blankLinesBehindEndMarker',
        ];
    }

    #[DataProvider('provideEverySpacesSetterKeepsItsValueCases')]
    public function testEverySpacesSetterKeepsItsValue(string $setter, string $property, ?int $value): void
    {
        $format = new DocumentFormat()->{$setter}(5);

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
            'in front of the root node' => [
                'setter' => 'withSpacesBeforeRootNode',
                'property' => 'spacesBeforeRootNode',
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

    #[DataProvider('provideWithRootNodeCommentPlacementCases')]
    public function testWithRootNodeCommentPlacement(LineCommentPlacement $placement): void
    {
        $format = new DocumentFormat();

        $newFormat = $format->withRootNodeCommentPlacement($placement);

        $this->assertNotSame($format, $newFormat, 'withRootNodeCommentPlacement() should return a new format.');
        $this->assertSame(
            $placement,
            $newFormat->rootNodeCommentPlacement,
            'The new format should carry the place of the comment lines it was given.',
        );
        $this->assertSame(
            LineCommentPlacement::BEHIND_PROPERTIES,
            $format->rootNodeCommentPlacement,
            'The original format should not change.',
        );
    }

    /**
     * @return iterable<string, array{placement: LineCommentPlacement}>
     */
    public static function provideWithRootNodeCommentPlacementCases(): iterable
    {
        yield 'in front of properties' => [
            'placement' => LineCommentPlacement::IN_FRONT_OF_PROPERTIES,
        ];

        yield 'behind properties' => [
            'placement' => LineCommentPlacement::BEHIND_PROPERTIES,
        ];
    }

    public function testWithRootNodeCommentPlacementGuardsAgainstInFrontOfEntry(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'DocumentFormat $rootNodeCommentPlacement must not be IN_FRONT_OF_ENTRY. A document has no entry.',
        );

        new DocumentFormat()->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_ENTRY);
    }
}
