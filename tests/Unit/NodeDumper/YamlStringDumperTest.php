<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\YamlStringDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlStringDumper::class)]
#[UsesClass(StringFormat::class)]
final class YamlStringDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlString::class, new YamlStringDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedStringFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["'foo' # c\n"]);

        $node = $this->createStub(YamlString::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  'foo' # c\n"],
            iterator_to_array(new YamlStringDumper()->dump($node, false, LineBreak::LF, 2), false),
            'An unchanged string should be copied from its source, moved to its indentation.',
        );
    }

    public function testDumpCopiesFromTheStartOfALineByDefault(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["  'foo' # c\n"]);

        $node = $this->createStub(YamlString::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  'foo' # c\n"],
            iterator_to_array(new YamlStringDumper()->dump($node, false), false),
            'Without a position, an unchanged string should be copied as it sits at the start of a line.',
        );
    }

    #[DataProvider('provideDumpRegeneratesTheStringCases')]
    public function testDumpRegeneratesTheString(StringType $type, string $data, string $expectedYaml): void
    {
        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, $data);
        $reflection->getProperty('format')->setRawValue($node, new StringFormat()->withType($type));

        $this->assertSame(
            [$expectedYaml],
            iterator_to_array(new YamlStringDumper()->dump($node, false), false),
            'A string without a source should be written in the quoting of its format.',
        );
    }

    /**
     * @return iterable<string, array{type: StringType, data: string, expectedYaml: string}>
     */
    public static function provideDumpRegeneratesTheStringCases(): iterable
    {
        yield 'plain' => [
            'type' => StringType::PLAIN,
            'data' => 'foo bar',
            'expectedYaml' => 'foo bar',
        ];

        yield 'single-quoted' => [
            'type' => StringType::SINGLE_QUOTED,
            'data' => 'foo',
            'expectedYaml' => '\'foo\'',
        ];

        yield 'single-quoted with a single quote' => [
            'type' => StringType::SINGLE_QUOTED,
            'data' => 'it\'s',
            'expectedYaml' => '\'it\'\'s\'',
        ];

        yield 'single-quoted with a backslash' => [
            'type' => StringType::SINGLE_QUOTED,
            'data' => 'C:\x',
            'expectedYaml' => '\'C:\x\'',
        ];

        yield 'double-quoted' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => 'foo',
            'expectedYaml' => '"foo"',
        ];

        yield 'double-quoted with a double quote' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => 'a"b',
            'expectedYaml' => '"a\"b"',
        ];

        yield 'double-quoted with a backslash' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => 'a\b',
            'expectedYaml' => '"a\\\b"',
        ];

        yield 'double-quoted with a character that is not ASCII' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => 'aäb',
            'expectedYaml' => '"aäb"',
        ];

        yield 'double-quoted with a nul byte' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\0b",
            'expectedYaml' => '"a\0b"',
        ];

        yield 'double-quoted with the first character escaped as hex' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\x01b",
            'expectedYaml' => '"a\x01b"',
        ];

        yield 'double-quoted with the last character before the bell' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\x06b",
            'expectedYaml' => '"a\x06b"',
        ];

        yield 'double-quoted with a bell' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\x07b",
            'expectedYaml' => '"a\ab"',
        ];

        yield 'double-quoted with a backspace' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\x08b",
            'expectedYaml' => '"a\bb"',
        ];

        yield 'double-quoted with a line break' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\nb",
            'expectedYaml' => '"a\nb"',
        ];

        yield 'double-quoted with a vertical tab' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\vb",
            'expectedYaml' => '"a\vb"',
        ];

        yield 'double-quoted with a form feed' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\fb",
            'expectedYaml' => '"a\fb"',
        ];

        yield 'double-quoted with a carriage return' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\rb",
            'expectedYaml' => '"a\rb"',
        ];

        yield 'double-quoted with the first character behind the carriage return' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\x0Eb",
            'expectedYaml' => '"a\x0Eb"',
        ];

        yield 'double-quoted with the last character before the escape' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\x1Ab",
            'expectedYaml' => '"a\x1Ab"',
        ];

        yield 'double-quoted with an escape' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\eb",
            'expectedYaml' => '"a\eb"',
        ];

        yield 'double-quoted with the first character behind the escape' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\x1Cb",
            'expectedYaml' => '"a\x1Cb"',
        ];

        yield 'double-quoted with the last control character' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\x1Fb",
            'expectedYaml' => '"a\x1Fb"',
        ];

        yield 'double-quoted with a space and a tilde' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => 'a ~b',
            'expectedYaml' => '"a ~b"',
        ];

        yield 'double-quoted with a delete character' => [
            'type' => StringType::DOUBLE_QUOTED,
            'data' => "a\x7Fb",
            'expectedYaml' => '"a\x7Fb"',
        ];
    }

    public function testDumpRegeneratesAChangedString(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('wasChanged')->setValue($node, true);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, 'foo');
        $reflection->getProperty('format')->setRawValue(
            $node,
            new StringFormat(),
        );

        $this->assertSame(
            ['foo'],
            iterator_to_array(new YamlStringDumper()->dump($node, false), false),
            'A changed string should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedStringWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, 'foo');
        $reflection->getProperty('format')->setRawValue(
            $node,
            new StringFormat(),
        );

        $this->assertSame(
            ['foo'],
            iterator_to_array(new YamlStringDumper()->dump($node, true), false),
            'A forced dump should regenerate an unchanged string.',
        );
    }

    public function testDumpLeavesTheCommentsToTheNodeAroundIt(): void
    {
        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, $this->createStub(Comment::class));
        $reflection->getProperty('trailingComment')->setRawValue($node, $this->createStub(Comment::class));
        $reflection->getProperty('data')->setRawValue($node, 'foo');
        $reflection->getProperty('format')->setRawValue(
            $node,
            new StringFormat(),
        );

        $this->assertSame(
            ['foo'],
            iterator_to_array(new YamlStringDumper()->dump($node, false), false),
            'A string should be written without its comments, because the pair, the item or the document around it '
                .'writes them.',
        );
    }

    public function testDumpWritesTheCommentBehindTheHeaderOfABlockScalar(): void
    {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, $comment);
        $reflection->getProperty('data')->setRawValue($node, "x\n");
        $reflection->getProperty('format')->setRawValue(
            $node,
            new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
        );

        $this->assertSame(
            ['|  # c', "\n  x", "\n"],
            iterator_to_array(new YamlStringDumper()->dump($node, false), false),
            'The comment behind the header sits between the header and the body, so the block scalar should write it.',
        );
    }

    #[DataProvider('provideDumpWritesALineBreakAsABlankLineCases')]
    public function testDumpWritesALineBreakAsABlankLine(
        StringFormat $format,
        string $data,
        LineBreak $lineBreak,
        string $expectedYaml,
    ): void {
        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, $data);
        $reflection->getProperty('format')->setRawValue($node, $format);

        $this->assertSame(
            [$expectedYaml],
            iterator_to_array(new YamlStringDumper()->dump($node, false, $lineBreak, 2, 5), false),
            'A line break should be written as a blank line, with the continuation line at its indentation.',
        );
    }

    /**
     * @return iterable<string, array{format: StringFormat, data: string, lineBreak: LineBreak, expectedYaml: string}>
     */
    public static function provideDumpWritesALineBreakAsABlankLineCases(): iterable
    {
        yield 'plain scalar with one line break' => [
            'format' => new StringFormat()->withContinuationIndent(4),
            'data' => "foo\nbar",
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "foo\n\n      bar",
        ];

        yield 'plain scalar with two line breaks in a row' => [
            'format' => new StringFormat()->withContinuationIndent(4),
            'data' => "foo\n\nbar",
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "foo\n\n\n      bar",
        ];

        yield 'plain scalar without a recorded indentation' => [
            'format' => new StringFormat(),
            'data' => "foo\nbar",
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "foo\n\n    bar",
        ];

        yield 'plain scalar spanning lines without a line break' => [
            'format' => new StringFormat()->withContinuationIndent(4),
            'data' => 'foo bar',
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => 'foo bar',
        ];

        yield 'single-quoted scalar starting and ending with a line break' => [
            'format' => new StringFormat()->withType(StringType::SINGLE_QUOTED)->withContinuationIndent(2),
            'data' => "\nfoo\n",
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "'\n\n    foo\n\n    '",
        ];

        yield 'plain scalar in a CRLF file' => [
            'format' => new StringFormat()->withContinuationIndent(2),
            'data' => "foo\nbar",
            'lineBreak' => LineBreak::CRLF,
            'expectedYaml' => "foo\r\n\r\n    bar",
        ];

        yield 'double-quoted scalar' => [
            'format' => new StringFormat()->withType(StringType::DOUBLE_QUOTED)->withContinuationIndent(2),
            'data' => "foo\nbar",
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => '"foo\nbar"',
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpRegeneratesABlockScalarCases')]
    public function testDumpRegeneratesABlockScalar(
        StringFormat $format,
        string $data,
        int $indent,
        LineBreak $lineBreak,
        array $expectedChunks,
    ): void {
        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, $data);
        $reflection->getProperty('format')->setRawValue($node, $format);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(new YamlStringDumper()->dump($node, false, $lineBreak, $indent, $indent + 3), false),
            'A block scalar should be written as its header and then its body, line by line.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: StringFormat,
     *     data: string,
     *     indent: int,
     *     lineBreak: LineBreak,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpRegeneratesABlockScalarCases(): iterable
    {
        yield 'literal' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "foo\nbar\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|', "\n  foo", "\n  bar", "\n"],
        ];

        yield 'literal below an indented key' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "foo\n",
            'indent' => 4,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|', "\n      foo", "\n"],
        ];

        yield 'literal in a CRLF file' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "foo\nbar\n",
            'indent' => 0,
            'lineBreak' => LineBreak::CRLF,
            'expectedChunks' => ['|', "\r\n  foo", "\r\n  bar", "\r\n"],
        ];

        yield 'literal without a recorded body indentation' => [
            'format' => new StringFormat()->withType(StringType::LITERAL)->withChomping(ChompingIndicator::CLIP),
            'data' => "foo\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|', "\n  foo", "\n"],
        ];

        yield 'literal with a blank line and a line of spaces' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "foo\n\n  \nbar\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|', "\n  foo", "\n", "\n    ", "\n  bar", "\n"],
        ];

        yield 'literal without a body' => [
            'format' => new StringFormat()->withType(StringType::LITERAL)->withChomping(ChompingIndicator::CLIP),
            'data' => '',
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|', "\n"],
        ];

        yield 'literal that strips' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2),
            'data' => 'foo',
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|-', "\n  foo"],
        ];

        yield 'literal that keeps' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::KEEP)
                ->withBodyIndentation(2),
            'data' => "foo\n\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|+', "\n  foo", "\n", "\n"],
        ];

        yield 'indentation indicator' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(2)
                ->withBodyIndentation(2),
            'data' => " foo\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|2', "\n   foo", "\n"],
        ];

        yield 'indentation indicator in front of the chomping indicator' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(false)
                ->withBodyIndentation(2),
            'data' => ' foo',
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|2-', "\n   foo"],
        ];

        yield 'chomping indicator in front of the indentation indicator' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::KEEP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(2),
            'data' => " foo\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|+2', "\n   foo", "\n"],
        ];

        yield 'indentation indicator that differs from the body indentation' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(4)
                ->withBodyIndentation(2),
            'data' => "foo\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|4', "\n    foo", "\n"],
        ];

        yield 'indentation indicator of zero' => [
            'format' => new StringFormat()
                ->withType(StringType::LITERAL)
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(0)
                ->withBodyIndentation(3),
            'data' => "foo\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['|0', "\n   foo", "\n"],
        ];

        yield 'folded' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "foo bar\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>', "\n  foo bar", "\n"],
        ];

        yield 'folded with a line break' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2),
            'data' => "foo\nbar",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>-', "\n  foo", "\n", "\n  bar"],
        ];

        yield 'folded with two line breaks in a row' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2),
            'data' => "foo\n\nbar",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>-', "\n  foo", "\n", "\n", "\n  bar"],
        ];

        yield 'folded starting with a line break' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2),
            'data' => "\nfoo",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>-', "\n", "\n  foo"],
        ];

        yield 'folded with a line indented deeper' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2),
            'data' => "foo\n bar\nbaz",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>-', "\n  foo", "\n   bar", "\n  baz"],
        ];

        yield 'folded with a line indented deeper behind a blank line' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2),
            'data' => "foo\n\n  bar",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>-', "\n  foo", "\n", "\n    bar"],
        ];

        yield 'folded starting with a line indented deeper' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(false)
                ->withBodyIndentation(2),
            'data' => "\n  foo\n\nbar",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>2-', "\n", "\n    foo", "\n", "\n  bar"],
        ];

        yield 'folded starting with a line indented deeper on its first line' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(false)
                ->withBodyIndentation(2),
            'data' => " foo\nbar",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>2-', "\n   foo", "\n  bar"],
        ];

        yield 'folded with a line indented deeper in front of a blank line' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2),
            'data' => "foo\n bar\n\nbaz",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>-', "\n  foo", "\n   bar", "\n", "\n  baz"],
        ];

        yield 'folded that keeps' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::KEEP)
                ->withBodyIndentation(2),
            'data' => "foo\nbar\n\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>+', "\n  foo", "\n", "\n  bar", "\n", "\n"],
        ];

        yield 'folded without a body' => [
            'format' => new StringFormat()->withType(StringType::FOLDED)->withChomping(ChompingIndicator::KEEP),
            'data' => "\n",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>+', "\n", "\n"],
        ];

        yield 'folded with a line that ends at its line break column' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2)
                ->withLineBreakColumn(20),
            'data' => "aaaa bbbbbbbbb cc\n",
            'indent' => 4,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>', "\n      aaaa bbbbbbbbb", "\n      cc", "\n"],
        ];

        yield 'folded with a line one character past its line break column' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2)
                ->withLineBreakColumn(20),
            'data' => "aaaa bbbbbbbbbb cc\n",
            'indent' => 4,
            'lineBreak' => LineBreak::CRLF,
            'expectedChunks' => ['>', "\r\n      aaaa", "\r\n      bbbbbbbbbb cc", "\r\n"],
        ];

        yield 'folded keeps a line indented deeper whole' => [
            'format' => new StringFormat()
                ->withType(StringType::FOLDED)
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2)
                ->withLineBreakColumn(11),
            'data' => "aaaa bbbb cccc\n dddd eeee ffff",
            'indent' => 0,
            'lineBreak' => LineBreak::LF,
            'expectedChunks' => ['>-', "\n  aaaa bbbb", "\n  cccc", "\n   dddd eeee ffff"],
        ];
    }

    #[DataProvider('provideDumpBreaksAScalarAtItsLineBreakColumnCases')]
    public function testDumpBreaksAScalarAtItsLineBreakColumn(
        StringFormat $format,
        string $data,
        int $column,
        LineBreak $lineBreak,
        string $expectedYaml,
    ): void {
        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, $data);
        $reflection->getProperty('format')->setRawValue($node, $format);

        $this->assertSame(
            [$expectedYaml],
            iterator_to_array(new YamlStringDumper()->dump($node, false, $lineBreak, 2, $column), false),
            'The scalar should break its lines where they reach its line break column.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: StringFormat,
     *     data: string,
     *     column: int,
     *     lineBreak: LineBreak,
     *     expectedYaml: string,
     * }>
     */
    public static function provideDumpBreaksAScalarAtItsLineBreakColumnCases(): iterable
    {
        yield 'a line that fits stays whole' => [
            'format' => new StringFormat()->withContinuationIndent(2)->withLineBreakColumn(20),
            'data' => 'aaaa bbbbb',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => 'aaaa bbbbb',
        ];

        yield 'a first line that ends at the line break column' => [
            'format' => new StringFormat()->withContinuationIndent(2)->withLineBreakColumn(20),
            'data' => 'aaaa bbbbb cc',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "aaaa bbbbb\n    cc",
        ];

        yield 'a first line one character past the line break column' => [
            'format' => new StringFormat()->withContinuationIndent(2)->withLineBreakColumn(20),
            'data' => 'aaaa bbbbbb cc',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "aaaa\n    bbbbbb cc",
        ];

        yield 'a continuation line gets the room behind its indentation' => [
            'format' => new StringFormat()->withContinuationIndent(2)->withLineBreakColumn(20),
            'data' => 'a bbbbbbb cccccccc d',
            'column' => 18,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "a\n    bbbbbbb cccccccc\n    d",
        ];

        yield 'a word longer than the room gets a line of its own' => [
            'format' => new StringFormat()->withContinuationIndent(2)->withLineBreakColumn(20),
            'data' => 'aaaaaaaaaaaaaaa b cccccccccccccccccccc d',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "aaaaaaaaaaaaaaa\n    b\n    cccccccccccccccccccc\n    d",
        ];

        yield 'two spaces in a row are no place to break' => [
            'format' => new StringFormat()
                ->withType(StringType::SINGLE_QUOTED)
                ->withContinuationIndent(2)
                ->withLineBreakColumn(20),
            'data' => 'aaaaaaa  bbbbbbbb  c',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "'aaaaaaa  bbbbbbbb  c'",
        ];

        yield 'a character counts once, whatever its bytes' => [
            'format' => new StringFormat()->withContinuationIndent(2)->withLineBreakColumn(20),
            'data' => 'ääää ääääa cc',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "ääää ääääa\n    cc",
        ];

        yield 'a double-quoted line counts its quote and its escapes' => [
            'format' => new StringFormat()
                ->withType(StringType::DOUBLE_QUOTED)
                ->withContinuationIndent(2)
                ->withLineBreakColumn(20),
            'data' => 'aaaaaa"b c',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "\"aaaaaa\\\"b\n    c\"",
        ];

        yield 'a comment sign does not start a line' => [
            'format' => new StringFormat()
                ->withType(StringType::SINGLE_QUOTED)
                ->withContinuationIndent(2)
                ->withLineBreakColumn(20),
            'data' => 'aaaaaaa #bbb c',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "'aaaaaaa #bbb\n    c'",
        ];

        yield 'a comment sign inside a word does not keep it on the line' => [
            'format' => new StringFormat()
                ->withType(StringType::SINGLE_QUOTED)
                ->withContinuationIndent(2)
                ->withLineBreakColumn(20),
            'data' => 'aaaaaaa bb#b',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "'aaaaaaa\n    bb#b'",
        ];

        yield 'a document marker does not start a line' => [
            'format' => new StringFormat()->withContinuationIndent(2)->withLineBreakColumn(20),
            'data' => 'aaaaaaaa --- bbbbbbbbbbbbbbbb',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => "aaaaaaaa ---\n    bbbbbbbbbbbbbbbb",
        ];

        yield 'a document end marker does not start a line' => [
            'format' => new StringFormat()
                ->withType(StringType::DOUBLE_QUOTED)
                ->withContinuationIndent(2)
                ->withLineBreakColumn(20),
            'data' => 'aaaaaaaa ...b',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => '"aaaaaaaa ...b"',
        ];

        yield 'the line behind a line break starts with the room of a continuation line' => [
            'format' => new StringFormat()->withContinuationIndent(2)->withLineBreakColumn(20),
            'data' => "aaaa bbbbb\ncccc dddddddd eeee",
            'column' => 10,
            'lineBreak' => LineBreak::CRLF,
            'expectedYaml' => "aaaa bbbbb\r\n\r\n    cccc dddddddd\r\n    eeee",
        ];

        yield 'a scalar without a line break column stays on its line' => [
            'format' => new StringFormat()->withContinuationIndent(2),
            'data' => 'aaaa bbbbb cccc ddddd eeee fffff',
            'column' => 10,
            'lineBreak' => LineBreak::LF,
            'expectedYaml' => 'aaaa bbbbb cccc ddddd eeee fffff',
        ];
    }
}
