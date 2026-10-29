<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;

/**
 * @internal
 */
#[CoversClass(Directive::class)]
final class DirectiveTest extends TestCase
{
    #[DataProvider('provideValidTextCases')]
    public function testValidText(string $text): void
    {
        $this->assertSame($text, new Directive($text)->text, 'The directive should keep the text it was given.');
    }

    /**
     * @return iterable<string, array{text: string}>
     */
    public static function provideValidTextCases(): iterable
    {
        yield 'a version' => ['text' => '%YAML 1.2'];

        yield 'a tag handle' => ['text' => '%TAG !app! tag:example.com,2026:'];

        yield 'a reserved directive with several spaces' => ['text' => '%FOO  bar baz'];

        yield 'a "#" sign without a space in front of it' => ['text' => '%TAG !a! tag:a.com,2026:#'];
    }

    public function testDefaultValues(): void
    {
        $directive = new Directive('%YAML 1.2');

        $this->assertNull($directive->lineComment, 'A new directive should have no comment above it.');
        $this->assertNull($directive->trailingComment, 'A new directive should have no comment behind it.');
        $this->assertSame('', $directive->blankLinesBefore, 'A new directive should have no blank lines above it.');
    }

    public function testWithTextKeepsEverythingElse(): void
    {
        $lineComment = $this->createStub(LineComment::class);
        $trailingComment = $this->createStub(TrailingComment::class);
        $directive = new Directive('%YAML 1.1')
            ->withLineComment($lineComment)
            ->withTrailingComment($trailingComment)
            ->withBlankLinesBefore("\n")
        ;

        $changed = $directive->withText('%YAML 1.2');

        $this->assertSame('%YAML 1.2', $changed->text, 'The new directive should carry the new text.');
        $this->assertSame($lineComment, $changed->lineComment, 'The comment above should survive a new text.');
        $this->assertSame($trailingComment, $changed->trailingComment, 'The comment behind should survive a new text.');
        $this->assertSame("\n", $changed->blankLinesBefore, 'The blank lines should survive a new text.');
        $this->assertSame('%YAML 1.1', $directive->text, 'The directive that changed should be left alone.');
    }

    public function testWithLineComment(): void
    {
        $comment = $this->createStub(LineComment::class);
        $directive = new Directive('%YAML 1.2');

        $changed = $directive->withLineComment($comment);

        $this->assertSame($comment, $changed->lineComment, 'The new directive should carry the comment above it.');
        $this->assertNull($directive->lineComment, 'The directive that changed should be left alone.');
    }

    public function testWithTrailingComment(): void
    {
        $comment = $this->createStub(TrailingComment::class);
        $directive = new Directive('%YAML 1.2');

        $changed = $directive->withTrailingComment($comment);

        $this->assertSame($comment, $changed->trailingComment, 'The new directive should carry the comment behind it.');
        $this->assertNull($directive->trailingComment, 'The directive that changed should be left alone.');
    }

    #[DataProvider('provideWithBlankLinesBeforeCases')]
    public function testWithBlankLinesBefore(string $blankLines): void
    {
        $directive = new Directive('%YAML 1.2');

        $changed = $directive->withBlankLinesBefore($blankLines);

        $this->assertSame($blankLines, $changed->blankLinesBefore, 'The new directive should carry the blank lines.');
        $this->assertSame('', $directive->blankLinesBefore, 'The directive that changed should be left alone.');
    }

    /**
     * @return iterable<string, array{blankLines: string}>
     */
    public static function provideWithBlankLinesBeforeCases(): iterable
    {
        yield 'no blank lines' => ['blankLines' => ''];

        yield 'one blank line' => ['blankLines' => "\n"];

        yield 'blank lines with spaces and carriage returns' => ['blankLines' => "\r\n  \r\n"];
    }

    #[DataProvider('provideInvalidTextCases')]
    public function testInvalidText(string $text, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new Directive($text);
    }

    #[DataProvider('provideInvalidTextCases')]
    public function testWithTextGuardsTheNewText(string $text, string $expectedMessage): void
    {
        $directive = new Directive('%YAML 1.2');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $directive->withText($text);
    }

    /**
     * @return iterable<string, array{text: string, expectedMessage: string}>
     */
    public static function provideInvalidTextCases(): iterable
    {
        yield 'no text at all' => [
            'text' => '',
            'expectedMessage' => 'Directive $text must start with a "%".',
        ];

        yield 'a "%" sign behind a space' => [
            'text' => ' %YAML 1.2',
            'expectedMessage' => 'Directive $text must start with a "%".',
        ];

        yield 'a line break' => [
            'text' => "%YAML 1.2\n",
            'expectedMessage' => 'Directive $text must not contain a line break.',
        ];

        yield 'a carriage return' => [
            'text' => "%YAML\r1.2",
            'expectedMessage' => 'Directive $text must not contain a line break.',
        ];

        yield 'a comment' => [
            'text' => '%YAML 1.2 # c',
            'expectedMessage' => 'Directive $text must not contain a " #".',
        ];
    }

    #[DataProvider('provideWithBlankLinesBeforeGuardsTheBlankLinesCases')]
    public function testWithBlankLinesBeforeGuardsTheBlankLines(string $blankLines, string $expectedMessage): void
    {
        $directive = new Directive('%YAML 1.2');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $directive->withBlankLinesBefore($blankLines);
    }

    /**
     * @return iterable<string, array{blankLines: string, expectedMessage: string}>
     */
    public static function provideWithBlankLinesBeforeGuardsTheBlankLinesCases(): iterable
    {
        yield 'a comment in the blank lines' => [
            'blankLines' => "# c\n",
            'expectedMessage' => 'Directive $blankLinesBefore must be whitespace only.',
        ];

        yield 'spaces behind the last blank line' => [
            'blankLines' => "\n  ",
            'expectedMessage' => 'Directive $blankLinesBefore must end in a line break when it is not empty.',
        ];
    }
}
