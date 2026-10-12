<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\StringFormat;

/**
 * @internal
 */
#[CoversClass(StringFormat::class)]
final class StringFormatTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $format = new StringFormat();

        $this->assertSame(StringType::PLAIN, $format->type, 'A new string should be plain.');
        $this->assertNull($format->chomping, 'A new string should have no chomping indicator.');
        $this->assertNull($format->indentationIndicator, 'A new string should have no indentation indicator.');
        $this->assertNull(
            $format->chompingBeforeIndentation,
            'A new string should not record whether the chomping indicator comes before the indentation indicator.',
        );
        $this->assertNull($format->bodyIndentation, 'A new string should have no body indentation.');
        $this->assertNull($format->continuationIndent, 'A new string should have no continuation indent.');
        $this->assertNull($format->lineBreakColumn, 'A new string should have no line break column.');
    }

    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(
        StringType $type,
        ?ChompingIndicator $chomping,
        ?int $indentationIndicator,
        ?bool $chompingBeforeIndentation,
        ?int $bodyIndentation,
        ?int $continuationIndent,
        ?int $lineBreakColumn,
    ): void {
        $format = new StringFormat()
            ->withType($type)
            ->withChomping($chomping)
            ->withIndentationIndicator($indentationIndicator)
            ->withChompingBeforeIndentation($chompingBeforeIndentation)
            ->withBodyIndentation($bodyIndentation)
            ->withContinuationIndent($continuationIndent)
            ->withLineBreakColumn($lineBreakColumn)
        ;

        $this->assertSame($type, $format->type, 'The format should keep the type it was given.');
        $this->assertSame(
            $chomping,
            $format->chomping,
            'The format should keep the chomping indicator it was given.',
        );
        $this->assertSame(
            $indentationIndicator,
            $format->indentationIndicator,
            'The format should keep the indentation indicator it was given.',
        );
        $this->assertSame(
            $chompingBeforeIndentation,
            $format->chompingBeforeIndentation,
            'The format should keep the indicator order it was given.',
        );
        $this->assertSame(
            $bodyIndentation,
            $format->bodyIndentation,
            'The format should keep the body indentation it was given.',
        );
        $this->assertSame(
            $continuationIndent,
            $format->continuationIndent,
            'The format should keep the continuation indent it was given.',
        );
        $this->assertSame(
            $lineBreakColumn,
            $format->lineBreakColumn,
            'The format should keep the line break column it was given.',
        );
    }

    /**
     * @return iterable<string, array{
     *     type: StringType,
     *     chomping: null|ChompingIndicator,
     *     indentationIndicator: null|int,
     *     chompingBeforeIndentation: null|bool,
     *     bodyIndentation: null|int,
     *     continuationIndent: null|int,
     *     lineBreakColumn: null|int
     * }>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'plain' => [
            'type' => StringType::PLAIN,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'single quoted' => [
            'type' => StringType::SINGLE_QUOTED,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'double quoted' => [
            'type' => StringType::DOUBLE_QUOTED,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'plain spanning lines' => [
            'type' => StringType::PLAIN,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => 2,
            'lineBreakColumn' => 80,
        ];

        yield 'single quoted spanning lines' => [
            'type' => StringType::SINGLE_QUOTED,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => 2,
            'lineBreakColumn' => 1,
        ];

        yield 'double quoted spanning lines from the very first column' => [
            'type' => StringType::DOUBLE_QUOTED,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => 0,
            'lineBreakColumn' => 120,
        ];

        yield 'literal' => [
            'type' => StringType::LITERAL,
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'literal that strips' => [
            'type' => StringType::LITERAL,
            'chomping' => ChompingIndicator::STRIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'folded that keeps' => [
            'type' => StringType::FOLDED,
            'chomping' => ChompingIndicator::KEEP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => 4,
            'continuationIndent' => null,
            'lineBreakColumn' => 80,
        ];

        yield 'clipping literal with an indentation indicator writes no order' => [
            'type' => StringType::LITERAL,
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => 2,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'a zero indentation indicator is an indicator as well' => [
            'type' => StringType::LITERAL,
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => 0,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'indentation indicator first' => [
            'type' => StringType::LITERAL,
            'chomping' => ChompingIndicator::STRIP,
            'indentationIndicator' => 2,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'chomping indicator first' => [
            'type' => StringType::FOLDED,
            'chomping' => ChompingIndicator::KEEP,
            'indentationIndicator' => 9,
            'chompingBeforeIndentation' => true,
            'bodyIndentation' => 9,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        StringType $type,
        ?ChompingIndicator $chomping,
        ?int $indentationIndicator,
        ?bool $chompingBeforeIndentation,
        ?int $bodyIndentation,
        ?int $continuationIndent,
        ?int $lineBreakColumn,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new StringFormat()
            ->withType($type)
            ->withChomping($chomping)
            ->withIndentationIndicator($indentationIndicator)
            ->withChompingBeforeIndentation($chompingBeforeIndentation)
            ->withBodyIndentation($bodyIndentation)
            ->withContinuationIndent($continuationIndent)
            ->withLineBreakColumn($lineBreakColumn)
        ;
    }

    /**
     * @return iterable<string, array{
     *     type: StringType,
     *     chomping: null|ChompingIndicator,
     *     indentationIndicator: null|int,
     *     chompingBeforeIndentation: null|bool,
     *     bodyIndentation: null|int,
     *     continuationIndent: null|int,
     *     lineBreakColumn: null|int,
     *     expectedMessage: string
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'plain with a chomping indicator' => [
            'type' => StringType::PLAIN,
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chomping must be null when $type is PLAIN.',
        ];

        yield 'single quoted with an indentation indicator' => [
            'type' => StringType::SINGLE_QUOTED,
            'chomping' => null,
            'indentationIndicator' => 2,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $indentationIndicator must be null when $type is SINGLE_QUOTED.',
        ];

        yield 'double quoted with an indicator order' => [
            'type' => StringType::DOUBLE_QUOTED,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chompingBeforeIndentation must be null unless the header writes both indicators.',
        ];

        yield 'literal without a chomping indicator' => [
            'type' => StringType::LITERAL,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chomping must not be null when $type is LITERAL.',
        ];

        yield 'folded without a chomping indicator' => [
            'type' => StringType::FOLDED,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chomping must not be null when $type is FOLDED.',
        ];

        yield 'negative indentation indicator' => [
            'type' => StringType::LITERAL,
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => -1,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $indentationIndicator must not be negative.',
        ];

        yield 'both indicators written but no order' => [
            'type' => StringType::LITERAL,
            'chomping' => ChompingIndicator::STRIP,
            'indentationIndicator' => 2,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chompingBeforeIndentation must not be null when the header writes both indicators.',
        ];

        yield 'an order without an indentation indicator' => [
            'type' => StringType::LITERAL,
            'chomping' => ChompingIndicator::KEEP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => true,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chompingBeforeIndentation must be null unless the header writes both indicators.',
        ];

        yield 'plain with a body indentation' => [
            'type' => StringType::PLAIN,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $bodyIndentation must be null when $type is PLAIN.',
        ];

        yield 'a negative continuation indent' => [
            'type' => StringType::SINGLE_QUOTED,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => -1,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $continuationIndent must not be negative.',
        ];

        yield 'a block scalar with a continuation indent' => [
            'type' => StringType::FOLDED,
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => 2,
            'continuationIndent' => 2,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $continuationIndent must be null when $type is FOLDED.',
        ];

        yield 'literal with a line break column' => [
            'type' => StringType::LITERAL,
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => 80,
            'expectedMessage' => 'StringFormat $lineBreakColumn must be null when $type is LITERAL.',
        ];

        yield 'plain with a line break column of zero' => [
            'type' => StringType::PLAIN,
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => null,
            'continuationIndent' => 2,
            'lineBreakColumn' => 0,
            'expectedMessage' => 'StringFormat $lineBreakColumn must be positive.',
        ];

        yield 'folded with a negative line break column' => [
            'type' => StringType::FOLDED,
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => null,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => -1,
            'expectedMessage' => 'StringFormat $lineBreakColumn must be positive.',
        ];

        yield 'an order behind a clipping block scalar, which writes no chomping indicator' => [
            'type' => StringType::FOLDED,
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => 2,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chompingBeforeIndentation must be null unless the header writes both indicators.',
        ];
    }

    #[DataProvider('provideWithTypeCases')]
    public function testWithType(
        StringFormat $format,
        StringType $type,
        ?ChompingIndicator $expectedChomping,
        ?int $expectedIndentationIndicator,
        ?bool $expectedChompingBeforeIndentation,
        ?int $expectedBodyIndentation,
        ?int $expectedContinuationIndent,
        ?int $expectedLineBreakColumn,
    ): void {
        $newFormat = $format->withType($type);

        $this->assertNotSame($format, $newFormat, 'withType() should return a new format.');
        $this->assertSame($type, $newFormat->type, 'The new format should carry the type it was given.');
        $this->assertSame(
            $expectedChomping,
            $newFormat->chomping,
            'The chomping indicator should be normalized for the new type.',
        );
        $this->assertSame(
            $expectedIndentationIndicator,
            $newFormat->indentationIndicator,
            'The indentation indicator should be normalized for the new type.',
        );
        $this->assertSame(
            $expectedChompingBeforeIndentation,
            $newFormat->chompingBeforeIndentation,
            'The indicator order should be normalized for the new type.',
        );
        $this->assertSame(
            $expectedBodyIndentation,
            $newFormat->bodyIndentation,
            'The body indentation should be normalized for the new type.',
        );
        $this->assertSame(
            $expectedContinuationIndent,
            $newFormat->continuationIndent,
            'The continuation indent should be normalized for the new type.',
        );
        $this->assertSame(
            $expectedLineBreakColumn,
            $newFormat->lineBreakColumn,
            'The line break column should be normalized for the new type.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: StringFormat,
     *     type: StringType,
     *     expectedChomping: null|ChompingIndicator,
     *     expectedIndentationIndicator: null|int,
     *     expectedChompingBeforeIndentation: null|bool,
     *     expectedBodyIndentation: null|int,
     *     expectedContinuationIndent: null|int,
     *     expectedLineBreakColumn: null|int
     * }>
     */
    public static function provideWithTypeCases(): iterable
    {
        yield 'a block scalar turned plain drops its whole header' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(false)
                ->withBodyIndentation(2),
            'type' => StringType::PLAIN,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a block scalar turned single quoted drops its whole header' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::KEEP)
                ->withBodyIndentation(3),
            'type' => StringType::SINGLE_QUOTED,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a block scalar turned double quoted drops its whole header' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'type' => StringType::DOUBLE_QUOTED,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a plain string turned literal clips by default' => [
            'format' => new StringFormat(),
            'type' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a plain string turned folded clips by default' => [
            'format' => new StringFormat(),
            'type' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a scalar spanning lines turned literal drops its continuation indent and its line break column' => [
            'format' => new StringFormat()
                ->withType(StringType::DOUBLE_QUOTED)
                ->withContinuationIndent(2)
                ->withLineBreakColumn(80),
            'type' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a scalar spanning lines turned folded keeps its line break column' => [
            'format' => new StringFormat()
                ->withType(StringType::SINGLE_QUOTED)
                ->withContinuationIndent(2)
                ->withLineBreakColumn(120),
            'type' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => 120,
        ];

        yield 'a scalar spanning lines turned plain keeps both' => [
            'format' => new StringFormat()
                ->withType(StringType::DOUBLE_QUOTED)
                ->withContinuationIndent(2)
                ->withLineBreakColumn(80),
            'type' => StringType::PLAIN,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => 2,
            'expectedLineBreakColumn' => 80,
        ];

        yield 'a folded scalar turned double quoted keeps its line break column' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2)
                ->withLineBreakColumn(120),
            'type' => StringType::DOUBLE_QUOTED,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => 120,
        ];

        yield 'a folded scalar turned literal drops its line break column' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2)
                ->withLineBreakColumn(80),
            'type' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::STRIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => 2,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a literal turned folded keeps its header' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::KEEP)
                ->withIndentationIndicator(4)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(4),
            'type' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::KEEP,
            'expectedIndentationIndicator' => 4,
            'expectedChompingBeforeIndentation' => true,
            'expectedBodyIndentation' => 4,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a folded scalar turned literal keeps its indicator order' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(2),
            'type' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::STRIP,
            'expectedIndentationIndicator' => 2,
            'expectedChompingBeforeIndentation' => true,
            'expectedBodyIndentation' => 2,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a clipping block scalar with an indentation indicator needs no order' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(2)
                ->withBodyIndentation(2),
            'type' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => 2,
            'expectedChompingBeforeIndentation' => null,
            'expectedBodyIndentation' => 2,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];
    }

    public function testWithChomping(): void
    {
        $format = new StringFormat()
            ->withType(StringType::LITERAL)
            ->withChomping(ChompingIndicator::CLIP)
            ->withBodyIndentation(2)
        ;

        $newFormat = $format->withChomping(ChompingIndicator::KEEP);

        $this->assertNotSame($format, $newFormat, 'withChomping() should return a new format.');
        $this->assertSame(
            ChompingIndicator::KEEP,
            $newFormat->chomping,
            'The new format should carry the chomping indicator it was given.',
        );
        $this->assertSame(StringType::LITERAL, $newFormat->type, 'withChomping() should keep the type.');
        $this->assertNull(
            $newFormat->indentationIndicator,
            'withChomping() should keep the indentation indicator.',
        );
        $this->assertNull($newFormat->chompingBeforeIndentation, 'withChomping() should keep the indicator order.');
        $this->assertSame(2, $newFormat->bodyIndentation, 'withChomping() should keep the body indentation.');
        $this->assertSame(ChompingIndicator::CLIP, $format->chomping, 'The original format should not change.');
    }

    public function testWithChompingGuardsAgainstATypeWithoutAHeader(): void
    {
        $format = new StringFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('StringFormat $chomping must be null when $type is PLAIN.');

        $format->withChomping(ChompingIndicator::STRIP);
    }

    public function testWithIndentationIndicator(): void
    {
        $format = new StringFormat()
            ->withType(StringType::FOLDED)
            ->withChomping(ChompingIndicator::CLIP)
            ->withBodyIndentation(2)
        ;

        $newFormat = $format->withIndentationIndicator(2);

        $this->assertNotSame($format, $newFormat, 'withIndentationIndicator() should return a new format.');
        $this->assertSame(
            2,
            $newFormat->indentationIndicator,
            'The new format should carry the indentation indicator it was given.',
        );
        $this->assertSame(StringType::FOLDED, $newFormat->type, 'withIndentationIndicator() should keep the type.');
        $this->assertSame(
            ChompingIndicator::CLIP,
            $newFormat->chomping,
            'withIndentationIndicator() should keep the chomping indicator.',
        );
        $this->assertNull(
            $newFormat->chompingBeforeIndentation,
            'withIndentationIndicator() should keep the indicator order.',
        );
        $this->assertSame(
            2,
            $newFormat->bodyIndentation,
            'withIndentationIndicator() should keep the body indentation.',
        );
        $this->assertNull($format->indentationIndicator, 'The original format should not change.');
    }

    public function testWithIndentationIndicatorGuardsAgainstANegativeIndicator(): void
    {
        $format = new StringFormat()
            ->withType(StringType::LITERAL)
            ->withChomping(ChompingIndicator::CLIP)
            ->withBodyIndentation(2)
        ;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('StringFormat $indentationIndicator must not be negative.');

        $format->withIndentationIndicator(-2);
    }

    #[DataProvider('provideWithChompingBringsTheIndicatorOrderInLineCases')]
    public function testWithChompingBringsTheIndicatorOrderInLine(
        StringFormat $format,
        ChompingIndicator $chomping,
        ?bool $expectedChompingBeforeIndentation,
    ): void {
        $this->assertSame(
            $expectedChompingBeforeIndentation,
            $format->withChomping($chomping)->chompingBeforeIndentation,
            'withChomping() should bring the indicator order in line with the header.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: StringFormat,
     *     chomping: ChompingIndicator,
     *     expectedChompingBeforeIndentation: null|bool,
     * }>
     */
    public static function provideWithChompingBringsTheIndicatorOrderInLineCases(): iterable
    {
        yield 'a header that starts to write both indicators' => [
            'format' => new StringFormat()->withType(StringType::LITERAL)->withIndentationIndicator(2),
            'chomping' => ChompingIndicator::STRIP,
            'expectedChompingBeforeIndentation' => false,
        ];

        yield 'a header that keeps writing both indicators' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true),
            'chomping' => ChompingIndicator::KEEP,
            'expectedChompingBeforeIndentation' => true,
        ];

        yield 'a header that stops writing both indicators' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true),
            'chomping' => ChompingIndicator::CLIP,
            'expectedChompingBeforeIndentation' => null,
        ];
    }

    #[DataProvider('provideWithIndentationIndicatorBringsTheIndicatorOrderInLineCases')]
    public function testWithIndentationIndicatorBringsTheIndicatorOrderInLine(
        StringFormat $format,
        ?int $indentationIndicator,
        ?bool $expectedChompingBeforeIndentation,
    ): void {
        $this->assertSame(
            $expectedChompingBeforeIndentation,
            $format->withIndentationIndicator($indentationIndicator)->chompingBeforeIndentation,
            'withIndentationIndicator() should bring the indicator order in line with the header.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: StringFormat,
     *     indentationIndicator: null|int,
     *     expectedChompingBeforeIndentation: null|bool,
     * }>
     */
    public static function provideWithIndentationIndicatorBringsTheIndicatorOrderInLineCases(): iterable
    {
        yield 'a header that starts to write both indicators' => [
            'format' => new StringFormat()->withType(StringType::LITERAL)->withChomping(ChompingIndicator::STRIP),
            'indentationIndicator' => 2,
            'expectedChompingBeforeIndentation' => false,
        ];

        yield 'a header that keeps writing both indicators' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true),
            'indentationIndicator' => 3,
            'expectedChompingBeforeIndentation' => true,
        ];

        yield 'a header that stops writing both indicators' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true),
            'indentationIndicator' => null,
            'expectedChompingBeforeIndentation' => null,
        ];
    }

    public function testWithChompingBeforeIndentation(): void
    {
        $format = new StringFormat()
            ->withType(StringType::LITERAL)
            ->withChomping(ChompingIndicator::STRIP)
            ->withIndentationIndicator(2)
            ->withChompingBeforeIndentation(false)
            ->withBodyIndentation(2)
        ;

        $newFormat = $format->withChompingBeforeIndentation(true);

        $this->assertNotSame($format, $newFormat, 'withChompingBeforeIndentation() should return a new format.');
        $this->assertTrue(
            $newFormat->chompingBeforeIndentation,
            'The new format should carry the indicator order it was given.',
        );
        $this->assertSame(
            StringType::LITERAL,
            $newFormat->type,
            'withChompingBeforeIndentation() should keep the type.',
        );
        $this->assertSame(
            ChompingIndicator::STRIP,
            $newFormat->chomping,
            'withChompingBeforeIndentation() should keep the chomping indicator.',
        );
        $this->assertSame(
            2,
            $newFormat->indentationIndicator,
            'withChompingBeforeIndentation() should keep the indentation indicator.',
        );
        $this->assertSame(
            2,
            $newFormat->bodyIndentation,
            'withChompingBeforeIndentation() should keep the body indentation.',
        );
        $this->assertFalse($format->chompingBeforeIndentation, 'The original format should not change.');
    }

    public function testWithChompingBeforeIndentationGuardsAgainstAHeaderWithoutBothIndicators(): void
    {
        $format = new StringFormat()->withType(StringType::LITERAL)->withChomping(ChompingIndicator::STRIP);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'StringFormat $chompingBeforeIndentation must be null unless the header writes both indicators.',
        );

        $format->withChompingBeforeIndentation(false);
    }

    public function testWithContinuationIndent(): void
    {
        $format = new StringFormat()->withContinuationIndent(2);

        $newFormat = $format->withContinuationIndent(4);

        $this->assertNotSame($format, $newFormat, 'withContinuationIndent() should return a new format.');
        $this->assertSame(
            4,
            $newFormat->continuationIndent,
            'The new format should carry the continuation indent it was given.',
        );
        $this->assertSame(StringType::PLAIN, $newFormat->type, 'withContinuationIndent() should keep the type.');
        $this->assertSame(2, $format->continuationIndent, 'The original format should not change.');
    }

    public function testWithContinuationIndentGuardsAgainstANegativeIndent(): void
    {
        $format = new StringFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('StringFormat $continuationIndent must not be negative.');

        $format->withContinuationIndent(-1);
    }

    public function testWithContinuationIndentGuardsAgainstATypeWithABody(): void
    {
        $format = new StringFormat()
            ->withType(StringType::LITERAL)
            ->withChomping(ChompingIndicator::CLIP)
            ->withBodyIndentation(2)
        ;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('StringFormat $continuationIndent must be null when $type is LITERAL.');

        $format->withContinuationIndent(2);
    }

    public function testWithLineBreakColumn(): void
    {
        $format = new StringFormat()->withContinuationIndent(2)->withLineBreakColumn(80);

        $newFormat = $format->withLineBreakColumn(120);

        $this->assertNotSame($format, $newFormat, 'withLineBreakColumn() should return a new format.');
        $this->assertSame(
            120,
            $newFormat->lineBreakColumn,
            'The new format should carry the line break column it was given.',
        );
        $this->assertSame(StringType::PLAIN, $newFormat->type, 'withLineBreakColumn() should keep the type.');
        $this->assertSame(
            2,
            $newFormat->continuationIndent,
            'withLineBreakColumn() should keep the continuation indent.',
        );
        $this->assertSame(80, $format->lineBreakColumn, 'The original format should not change.');
    }

    public function testWithLineBreakColumnGuardsAgainstAColumnThatIsNotPositive(): void
    {
        $format = new StringFormat()
            ->withType(StringType::FOLDED)
            ->withChomping(ChompingIndicator::CLIP)
            ->withLineBreakColumn(80)
        ;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('StringFormat $lineBreakColumn must be positive.');

        $format->withLineBreakColumn(0);
    }

    public function testWithLineBreakColumnGuardsAgainstTheLiteralStyle(): void
    {
        $format = new StringFormat()
            ->withType(StringType::LITERAL)
            ->withChomping(ChompingIndicator::CLIP)
            ->withBodyIndentation(2)
        ;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('StringFormat $lineBreakColumn must be null when $type is LITERAL.');

        $format->withLineBreakColumn(80);
    }

    public function testWithBodyIndentation(): void
    {
        $format = new StringFormat()
            ->withType(StringType::LITERAL)
            ->withChomping(ChompingIndicator::CLIP)
            ->withBodyIndentation(2)
        ;

        $newFormat = $format->withBodyIndentation(4);

        $this->assertNotSame($format, $newFormat, 'withBodyIndentation() should return a new format.');
        $this->assertSame(
            4,
            $newFormat->bodyIndentation,
            'The new format should carry the body indentation it was given.',
        );
        $this->assertSame(StringType::LITERAL, $newFormat->type, 'withBodyIndentation() should keep the type.');
        $this->assertSame(
            ChompingIndicator::CLIP,
            $newFormat->chomping,
            'withBodyIndentation() should keep the chomping indicator.',
        );
        $this->assertNull(
            $newFormat->indentationIndicator,
            'withBodyIndentation() should keep the indentation indicator.',
        );
        $this->assertNull(
            $newFormat->chompingBeforeIndentation,
            'withBodyIndentation() should keep the indicator order.',
        );
        $this->assertSame(2, $format->bodyIndentation, 'The original format should not change.');
    }

    public function testWithBodyIndentationGuardsAgainstATypeWithoutABody(): void
    {
        $format = new StringFormat()->withType(StringType::DOUBLE_QUOTED);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('StringFormat $bodyIndentation must be null when $type is DOUBLE_QUOTED.');

        $format->withBodyIndentation(2);
    }
}
