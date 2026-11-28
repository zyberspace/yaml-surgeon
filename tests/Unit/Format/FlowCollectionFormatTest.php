<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\FlowCollectionFormat;

/**
 * @internal
 */
#[CoversClass(FlowCollectionFormat::class)]
final class FlowCollectionFormatTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $format = new FlowCollectionFormat();

        $this->assertSame(2, $format->indentation, 'A new collection should indent its entries by two columns.');
        $this->assertTrue($format->hasBraces, 'A new collection should have brackets of its own.');
        $this->assertFalse($format->hasTrailingComma, 'A new collection should have no comma behind its last entry.');
        $this->assertSame(
            0,
            $format->lineBreaksBeforeClosingComment,
            'A new closing comment should stand on the line of the last comma.',
        );
        $this->assertSame(0, $format->lineBreaksBeforeCloser, 'The closer of a new collection should follow directly.');
        $this->assertNull($format->spacesBeforeCloser, 'The closer of a new collection should have usual spacing.');
    }

    #[DataProvider('provideEveryCountSetterKeepsItsValueCases')]
    public function testEveryCountSetterKeepsItsValue(string $setter, string $property, int $value): void
    {
        $format = new FlowCollectionFormat();

        $newFormat = $format->{$setter}($value);

        $this->assertNotSame($format, $newFormat, 'The setter should return a new format.');
        $this->assertSame($value, $newFormat->{$property}, 'The new format should carry the count it was given.');
        $this->assertSame(
            new FlowCollectionFormat()->{$property},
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
            'indentation' => [
                'setter' => 'withIndentation',
                'property' => 'indentation',
            ],
            'in front of the closing comment' => [
                'setter' => 'withLineBreaksBeforeClosingComment',
                'property' => 'lineBreaksBeforeClosingComment',
            ],
            'in front of the closer' => [
                'setter' => 'withLineBreaksBeforeCloser',
                'property' => 'lineBreaksBeforeCloser',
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
        $this->expectExceptionMessageIs(\sprintf('FlowCollectionFormat $%s must not be negative.', $property));

        new FlowCollectionFormat()->{$setter}(-1);
    }

    /**
     * @return iterable<string, array{setter: string, property: string}>
     */
    public static function provideEveryCountSetterGuardsAgainstANegativeNumberCases(): iterable
    {
        yield 'indentation' => [
            'setter' => 'withIndentation',
            'property' => 'indentation',
        ];

        yield 'in front of the closing comment' => [
            'setter' => 'withLineBreaksBeforeClosingComment',
            'property' => 'lineBreaksBeforeClosingComment',
        ];

        yield 'in front of the closer' => [
            'setter' => 'withLineBreaksBeforeCloser',
            'property' => 'lineBreaksBeforeCloser',
        ];
    }

    public function testWithSpacesBeforeCloser(): void
    {
        $format = new FlowCollectionFormat();

        foreach ([null, -1, 0, 3] as $spaces) {
            $this->assertSame(
                $spaces,
                $format->withSpacesBeforeCloser($spaces)->spacesBeforeCloser,
                'The new format should carry the spaces it was given.',
            );
        }
        $this->assertNull($format->spacesBeforeCloser, 'The original format should not change.');
    }

    public function testWithHasTrailingComma(): void
    {
        $format = new FlowCollectionFormat();

        $newFormat = $format->withHasTrailingComma(true);

        $this->assertNotSame($format, $newFormat, 'withHasTrailingComma() should return a new format.');
        $this->assertTrue($newFormat->hasTrailingComma, 'The new format should carry the comma.');
        $this->assertFalse($format->hasTrailingComma, 'The original format should not change.');
    }

    public function testAsBracelessDropsWhatOnlyBracesCanHold(): void
    {
        $format = new FlowCollectionFormat()
            ->withIndentation(4)
            ->withHasTrailingComma(true)
            ->withLineBreaksBeforeClosingComment(1)
            ->withLineBreaksBeforeCloser(1)
            ->withSpacesBeforeCloser(2)
        ;

        $newFormat = $format->asBraceless();

        $this->assertNotSame($format, $newFormat, 'asBraceless() should return a new format.');
        $this->assertFalse($newFormat->hasBraces, 'The new format should have no braces.');
        $this->assertFalse($newFormat->hasTrailingComma, 'A collection without braces carries no trailing comma.');
        $this->assertSame(
            0,
            $newFormat->lineBreaksBeforeClosingComment,
            'A collection without braces carries no closing comment.',
        );
        $this->assertSame(0, $newFormat->lineBreaksBeforeCloser, 'A collection without braces carries no closer.');
        $this->assertNull($newFormat->spacesBeforeCloser, 'A collection without braces carries no closer.');
        $this->assertSame(4, $newFormat->indentation, 'asBraceless() should keep the indentation.');
        $this->assertTrue($format->hasBraces, 'asBraceless() should leave the original format untouched.');
    }

    public function testAsBracedKeepsTheOtherProperties(): void
    {
        $format = new FlowCollectionFormat()->withIndentation(4)->asBraceless();

        $newFormat = $format->asBraced();

        $this->assertNotSame($format, $newFormat, 'asBraced() should return a new format.');
        $this->assertTrue($newFormat->hasBraces, 'The new format should have braces.');
        $this->assertSame(4, $newFormat->indentation, 'asBraced() should keep the indentation.');
        $this->assertFalse($format->hasBraces, 'asBraced() should leave the original format untouched.');
    }

    #[DataProvider('provideEveryPartOfTheCloserGuardsACollectionWithoutBracesCases')]
    public function testEveryPartOfTheCloserGuardsACollectionWithoutBraces(
        string $setter,
        bool|int $value,
        string $property,
    ): void {
        $format = new FlowCollectionFormat()->asBraceless();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(\sprintf(
            'FlowCollectionFormat $%s must keep its default when the collection has no braces.',
            $property,
        ));

        $format->{$setter}($value);
    }

    /**
     * @return iterable<string, array{setter: string, value: bool|int, property: string}>
     */
    public static function provideEveryPartOfTheCloserGuardsACollectionWithoutBracesCases(): iterable
    {
        yield 'trailing comma' => [
            'setter' => 'withHasTrailingComma',
            'value' => true,
            'property' => 'hasTrailingComma',
        ];

        yield 'line breaks in front of the closing comment' => [
            'setter' => 'withLineBreaksBeforeClosingComment',
            'value' => 1,
            'property' => 'lineBreaksBeforeClosingComment',
        ];

        yield 'line breaks in front of the closer' => [
            'setter' => 'withLineBreaksBeforeCloser',
            'value' => 1,
            'property' => 'lineBreaksBeforeCloser',
        ];

        yield 'spaces in front of the closer' => [
            'setter' => 'withSpacesBeforeCloser',
            'value' => 0,
            'property' => 'spacesBeforeCloser',
        ];
    }

    public function testACollectionWithoutBracesGuardsItsCounts(): void
    {
        $format = new FlowCollectionFormat()->asBraceless();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('FlowCollectionFormat $indentation must not be negative.');

        $format->withIndentation(-1);
    }
}
