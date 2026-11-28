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
        $this->assertFalse(
            $format->chompingBeforeIndentation,
            'A new string should not write the chomping indicator in front of the indentation indicator.',
        );
        $this->assertNull($format->bodyIndentation, 'A new string should have no body indentation.');
        $this->assertNull($format->continuationIndent, 'A new string should have no continuation indent.');
        $this->assertNull($format->lineBreakColumn, 'A new string should have no line break column.');
    }

    /**
     * @param 'asDoubleQuoted'|'asFolded'|'asLiteral'|'asPlain'|'asSingleQuoted' $method
     */
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(
        string $method,
        ?ChompingIndicator $chomping,
        ?int $indentationIndicator,
        bool $chompingBeforeIndentation,
        ?int $bodyIndentation,
        ?int $continuationIndent,
        ?int $lineBreakColumn,
    ): void {
        $format = new StringFormat()
            ->{$method}()
            ->withChomping($chomping)
            ->withIndentationIndicator($indentationIndicator)
            ->withChompingBeforeIndentation($chompingBeforeIndentation)
            ->withBodyIndentation($bodyIndentation)
            ->withContinuationIndent($continuationIndent)
            ->withLineBreakColumn($lineBreakColumn)
        ;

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
     *     method: 'asDoubleQuoted'|'asFolded'|'asLiteral'|'asPlain'|'asSingleQuoted',
     *     chomping: null|ChompingIndicator,
     *     indentationIndicator: null|int,
     *     chompingBeforeIndentation: bool,
     *     bodyIndentation: null|int,
     *     continuationIndent: null|int,
     *     lineBreakColumn: null|int
     * }>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'plain' => [
            'method' => 'asPlain',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'single quoted' => [
            'method' => 'asSingleQuoted',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'double quoted' => [
            'method' => 'asDoubleQuoted',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'plain spanning lines' => [
            'method' => 'asPlain',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => 2,
            'lineBreakColumn' => 80,
        ];

        yield 'single quoted spanning lines' => [
            'method' => 'asSingleQuoted',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => 2,
            'lineBreakColumn' => 1,
        ];

        yield 'double quoted spanning lines from the very first column' => [
            'method' => 'asDoubleQuoted',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => 0,
            'lineBreakColumn' => 120,
        ];

        yield 'literal' => [
            'method' => 'asLiteral',
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'literal that strips' => [
            'method' => 'asLiteral',
            'chomping' => ChompingIndicator::STRIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'folded that keeps' => [
            'method' => 'asFolded',
            'chomping' => ChompingIndicator::KEEP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 4,
            'continuationIndent' => null,
            'lineBreakColumn' => 80,
        ];

        yield 'clipping literal with an indentation indicator writes no order' => [
            'method' => 'asLiteral',
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => 2,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'a zero indentation indicator is an indicator as well' => [
            'method' => 'asLiteral',
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => 0,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'indentation indicator first' => [
            'method' => 'asLiteral',
            'chomping' => ChompingIndicator::STRIP,
            'indentationIndicator' => 2,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'an order on a header that writes one indicator, which the dumper does not read' => [
            'method' => 'asLiteral',
            'chomping' => ChompingIndicator::STRIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => true,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'an order on a plain string, which the dumper does not read' => [
            'method' => 'asPlain',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => true,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];

        yield 'chomping indicator first' => [
            'method' => 'asFolded',
            'chomping' => ChompingIndicator::KEEP,
            'indentationIndicator' => 9,
            'chompingBeforeIndentation' => true,
            'bodyIndentation' => 9,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
        ];
    }

    /**
     * @param 'asDoubleQuoted'|'asFolded'|'asLiteral'|'asPlain'|'asSingleQuoted' $method
     */
    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        string $method,
        ?ChompingIndicator $chomping,
        ?int $indentationIndicator,
        bool $chompingBeforeIndentation,
        ?int $bodyIndentation,
        ?int $continuationIndent,
        ?int $lineBreakColumn,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        new StringFormat()
            ->{$method}()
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
     *     method: 'asDoubleQuoted'|'asFolded'|'asLiteral'|'asPlain'|'asSingleQuoted',
     *     chomping: null|ChompingIndicator,
     *     indentationIndicator: null|int,
     *     chompingBeforeIndentation: bool,
     *     bodyIndentation: null|int,
     *     continuationIndent: null|int,
     *     lineBreakColumn: null|int,
     *     expectedMessage: string
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'plain with a chomping indicator' => [
            'method' => 'asPlain',
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chomping must be null when $type is PLAIN.',
        ];

        yield 'single quoted with an indentation indicator' => [
            'method' => 'asSingleQuoted',
            'chomping' => null,
            'indentationIndicator' => 2,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $indentationIndicator must be null when $type is SINGLE_QUOTED.',
        ];

        yield 'literal without a chomping indicator' => [
            'method' => 'asLiteral',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chomping must not be null when $type is LITERAL.',
        ];

        yield 'folded without a chomping indicator' => [
            'method' => 'asFolded',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $chomping must not be null when $type is FOLDED.',
        ];

        yield 'negative indentation indicator' => [
            'method' => 'asLiteral',
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => -1,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $indentationIndicator must not be negative.',
        ];

        yield 'plain with a body indentation' => [
            'method' => 'asPlain',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $bodyIndentation must be null when $type is PLAIN.',
        ];

        yield 'a negative continuation indent' => [
            'method' => 'asSingleQuoted',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => -1,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $continuationIndent must not be negative.',
        ];

        yield 'a block scalar with a continuation indent' => [
            'method' => 'asFolded',
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 2,
            'continuationIndent' => 2,
            'lineBreakColumn' => null,
            'expectedMessage' => 'StringFormat $continuationIndent must be null when $type is FOLDED.',
        ];

        yield 'literal with a line break column' => [
            'method' => 'asLiteral',
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => 80,
            'expectedMessage' => 'StringFormat $lineBreakColumn must be null when $type is LITERAL.',
        ];

        yield 'plain with a line break column of zero' => [
            'method' => 'asPlain',
            'chomping' => null,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => null,
            'continuationIndent' => 2,
            'lineBreakColumn' => 0,
            'expectedMessage' => 'StringFormat $lineBreakColumn must be positive.',
        ];

        yield 'folded with a negative line break column' => [
            'method' => 'asFolded',
            'chomping' => ChompingIndicator::CLIP,
            'indentationIndicator' => null,
            'chompingBeforeIndentation' => false,
            'bodyIndentation' => 2,
            'continuationIndent' => null,
            'lineBreakColumn' => -1,
            'expectedMessage' => 'StringFormat $lineBreakColumn must be positive.',
        ];
    }

    /**
     * @param 'asDoubleQuoted'|'asFolded'|'asLiteral'|'asPlain'|'asSingleQuoted' $method
     */
    #[DataProvider('provideAsCases')]
    public function testAs(
        StringFormat $format,
        string $method,
        StringType $expectedType,
        ?ChompingIndicator $expectedChomping,
        ?int $expectedIndentationIndicator,
        bool $expectedChompingBeforeIndentation,
        ?int $expectedBodyIndentation,
        ?int $expectedContinuationIndent,
        ?int $expectedLineBreakColumn,
    ): void {
        $newFormat = $format->{$method}();

        $this->assertNotSame($format, $newFormat, 'The asX() methods should return a new format.');
        $this->assertSame($expectedType, $newFormat->type, 'The new format should carry the type of the method.');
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
            'The asX() methods should keep the indicator order.',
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
     *     method: 'asDoubleQuoted'|'asFolded'|'asLiteral'|'asPlain'|'asSingleQuoted',
     *     expectedType: StringType,
     *     expectedChomping: null|ChompingIndicator,
     *     expectedIndentationIndicator: null|int,
     *     expectedChompingBeforeIndentation: bool,
     *     expectedBodyIndentation: null|int,
     *     expectedContinuationIndent: null|int,
     *     expectedLineBreakColumn: null|int
     * }>
     */
    public static function provideAsCases(): iterable
    {
        yield 'a block scalar turned plain drops its header' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(2),
            'method' => 'asPlain',
            'expectedType' => StringType::PLAIN,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => true,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a block scalar turned single quoted drops its header' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::KEEP)
                ->withBodyIndentation(3),
            'method' => 'asSingleQuoted',
            'expectedType' => StringType::SINGLE_QUOTED,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a block scalar turned double quoted drops its header' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'method' => 'asDoubleQuoted',
            'expectedType' => StringType::DOUBLE_QUOTED,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a plain string turned literal clips by default' => [
            'format' => new StringFormat(),
            'method' => 'asLiteral',
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a plain string turned folded clips by default' => [
            'format' => new StringFormat(),
            'method' => 'asFolded',
            'expectedType' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a scalar spanning lines turned literal drops its continuation indent and its line break column' => [
            'format' => new StringFormat()
                ->asDoubleQuoted()
                ->withContinuationIndent(2)
                ->withLineBreakColumn(80),
            'method' => 'asLiteral',
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a scalar spanning lines turned folded keeps its line break column' => [
            'format' => new StringFormat()
                ->asSingleQuoted()
                ->withContinuationIndent(2)
                ->withLineBreakColumn(120),
            'method' => 'asFolded',
            'expectedType' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => 120,
        ];

        yield 'a scalar spanning lines turned plain keeps both' => [
            'format' => new StringFormat()
                ->asDoubleQuoted()
                ->withContinuationIndent(2)
                ->withLineBreakColumn(80),
            'method' => 'asPlain',
            'expectedType' => StringType::PLAIN,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => 2,
            'expectedLineBreakColumn' => 80,
        ];

        yield 'a folded scalar turned double quoted keeps its line break column' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2)
                ->withLineBreakColumn(120),
            'method' => 'asDoubleQuoted',
            'expectedType' => StringType::DOUBLE_QUOTED,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => 120,
        ];

        yield 'a folded scalar turned literal drops its line break column' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2)
                ->withLineBreakColumn(80),
            'method' => 'asLiteral',
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::STRIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 2,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a literal turned folded keeps its header' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::KEEP)
                ->withIndentationIndicator(4)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(4),
            'method' => 'asFolded',
            'expectedType' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::KEEP,
            'expectedIndentationIndicator' => 4,
            'expectedChompingBeforeIndentation' => true,
            'expectedBodyIndentation' => 4,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a folded scalar turned literal keeps its indicator order' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(2),
            'method' => 'asLiteral',
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::STRIP,
            'expectedIndentationIndicator' => 2,
            'expectedChompingBeforeIndentation' => true,
            'expectedBodyIndentation' => 2,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];

        yield 'a clipping block scalar keeps its indentation indicator' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(2)
                ->withBodyIndentation(2),
            'method' => 'asFolded',
            'expectedType' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => 2,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 2,
            'expectedContinuationIndent' => null,
            'expectedLineBreakColumn' => null,
        ];
    }

    public function testWithChomping(): void
    {
        $format = new StringFormat()
            ->asLiteral()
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
        $this->assertFalse($newFormat->chompingBeforeIndentation, 'withChomping() should keep the indicator order.');
        $this->assertSame(2, $newFormat->bodyIndentation, 'withChomping() should keep the body indentation.');
        $this->assertSame(ChompingIndicator::CLIP, $format->chomping, 'The original format should not change.');
    }

    public function testWithChompingGuardsAgainstATypeWithoutAHeader(): void
    {
        $format = new StringFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('StringFormat $chomping must be null when $type is PLAIN.');

        $format->withChomping(ChompingIndicator::STRIP);
    }

    public function testWithIndentationIndicator(): void
    {
        $format = new StringFormat()
            ->asFolded()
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
        $this->assertFalse(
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
            ->asLiteral()
            ->withChomping(ChompingIndicator::CLIP)
            ->withBodyIndentation(2)
        ;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('StringFormat $indentationIndicator must not be negative.');

        $format->withIndentationIndicator(-2);
    }

    #[DataProvider('provideWithChompingLeavesTheIndicatorOrderAloneCases')]
    public function testWithChompingLeavesTheIndicatorOrderAlone(
        StringFormat $format,
        ChompingIndicator $chomping,
    ): void {
        $this->assertTrue(
            $format->withChomping($chomping)->chompingBeforeIndentation,
            'withChomping() should keep the indicator order.',
        );
    }

    /**
     * @return iterable<string, array{format: StringFormat, chomping: ChompingIndicator}>
     */
    public static function provideWithChompingLeavesTheIndicatorOrderAloneCases(): iterable
    {
        yield 'a header that starts to write both indicators' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true),
            'chomping' => ChompingIndicator::STRIP,
        ];

        yield 'a header that stops writing both indicators' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true),
            'chomping' => ChompingIndicator::CLIP,
        ];
    }

    #[DataProvider('provideWithIndentationIndicatorLeavesTheIndicatorOrderAloneCases')]
    public function testWithIndentationIndicatorLeavesTheIndicatorOrderAlone(
        StringFormat $format,
        ?int $indentationIndicator,
    ): void {
        $this->assertTrue(
            $format->withIndentationIndicator($indentationIndicator)->chompingBeforeIndentation,
            'withIndentationIndicator() should keep the indicator order.',
        );
    }

    /**
     * @return iterable<string, array{format: StringFormat, indentationIndicator: null|int}>
     */
    public static function provideWithIndentationIndicatorLeavesTheIndicatorOrderAloneCases(): iterable
    {
        yield 'a header that starts to write both indicators' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withChompingBeforeIndentation(true),
            'indentationIndicator' => 2,
        ];

        yield 'a header that stops writing both indicators' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true),
            'indentationIndicator' => null,
        ];
    }

    public function testWithChompingBeforeIndentation(): void
    {
        $format = new StringFormat()
            ->asLiteral()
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
        $this->expectExceptionMessageIs('StringFormat $continuationIndent must not be negative.');

        $format->withContinuationIndent(-1);
    }

    public function testWithContinuationIndentGuardsAgainstATypeWithABody(): void
    {
        $format = new StringFormat()
            ->asLiteral()
            ->withChomping(ChompingIndicator::CLIP)
            ->withBodyIndentation(2)
        ;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('StringFormat $continuationIndent must be null when $type is LITERAL.');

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
            ->asFolded()
            ->withChomping(ChompingIndicator::CLIP)
            ->withLineBreakColumn(80)
        ;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('StringFormat $lineBreakColumn must be positive.');

        $format->withLineBreakColumn(0);
    }

    public function testWithLineBreakColumnGuardsAgainstTheLiteralStyle(): void
    {
        $format = new StringFormat()
            ->asLiteral()
            ->withChomping(ChompingIndicator::CLIP)
            ->withBodyIndentation(2)
        ;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('StringFormat $lineBreakColumn must be null when $type is LITERAL.');

        $format->withLineBreakColumn(80);
    }

    public function testWithBodyIndentation(): void
    {
        $format = new StringFormat()
            ->asLiteral()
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
        $this->assertFalse(
            $newFormat->chompingBeforeIndentation,
            'withBodyIndentation() should keep the indicator order.',
        );
        $this->assertSame(2, $format->bodyIndentation, 'The original format should not change.');
    }

    public function testWithBodyIndentationGuardsAgainstATypeWithoutABody(): void
    {
        $format = new StringFormat()->asDoubleQuoted();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('StringFormat $bodyIndentation must be null when $type is DOUBLE_QUOTED.');

        $format->withBodyIndentation(2);
    }
}
