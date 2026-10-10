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
use YamlSurgeon\Exception\DumperException;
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
        $reflection->getProperty('format')->setRawValue($node, new StringFormat($type, null, null, null, null, null));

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
            new StringFormat(StringType::PLAIN, null, null, null, null, null),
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
            new StringFormat(StringType::PLAIN, null, null, null, null, null),
        );

        $this->assertSame(
            ['foo'],
            iterator_to_array(new YamlStringDumper()->dump($node, true), false),
            'A forced dump should regenerate an unchanged string.',
        );
    }

    #[DataProvider('provideDumpThrowsForAStringWithACommentCases')]
    public function testDumpThrowsForAStringWithAComment(bool $hasLineComment, bool $hasTrailingComment): void
    {
        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue(
            $node,
            $hasLineComment ? $this->createStub(Comment::class) : null,
        );
        $reflection->getProperty('trailingComment')->setRawValue(
            $node,
            $hasTrailingComment ? $this->createStub(Comment::class) : null,
        );
        $reflection->getProperty('data')->setRawValue($node, 'foo');
        $reflection->getProperty('format')->setRawValue(
            $node,
            new StringFormat(StringType::PLAIN, null, null, null, null, null),
        );

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(new YamlStringDumper()->dump($node, false), false);
    }

    /**
     * @return iterable<string, array{hasLineComment: bool, hasTrailingComment: bool}>
     */
    public static function provideDumpThrowsForAStringWithACommentCases(): iterable
    {
        yield 'line comment' => ['hasLineComment' => true, 'hasTrailingComment' => false];

        yield 'trailing comment' => ['hasLineComment' => false, 'hasTrailingComment' => true];
    }

    #[DataProvider('provideDumpThrowsForAStringSpanningLinesCases')]
    public function testDumpThrowsForAStringSpanningLines(StringFormat $format): void
    {
        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, "foo\n");
        $reflection->getProperty('format')->setRawValue($node, $format);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(new YamlStringDumper()->dump($node, false), false);
    }

    /**
     * @return iterable<string, array{format: StringFormat}>
     */
    public static function provideDumpThrowsForAStringSpanningLinesCases(): iterable
    {
        yield 'plain scalar spanning lines' => [
            'format' => new StringFormat(StringType::PLAIN, null, null, null, null, 2),
        ];

        yield 'literal block scalar' => [
            'format' => new StringFormat(StringType::LITERAL, ChompingIndicator::CLIP, null, null, 2, null),
        ];

        yield 'folded block scalar' => [
            'format' => new StringFormat(StringType::FOLDED, ChompingIndicator::CLIP, null, null, 2, null),
        ];
    }
}
