<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\NodeDumper\YamlNullDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlNullDumper::class)]
#[UsesClass(NullFormat::class)]
final class YamlNullDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlNull::class, new YamlNullDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedNullFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["~ # c\n"]);

        $node = $this->createStub(YamlNull::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  ~ # c\n"],
            iterator_to_array(new YamlNullDumper()->dump($node, false, LineBreak::LF, 2), false),
            'An unchanged null should be copied from its source, moved to its indentation.',
        );
    }

    public function testDumpCopiesFromTheStartOfALineByDefault(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["  ~ # c\n"]);

        $node = $this->createStub(YamlNull::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  ~ # c\n"],
            iterator_to_array(new YamlNullDumper()->dump($node, false), false),
            'Without a position, an unchanged null should be copied as it sits at the start of a line.',
        );
    }

    #[DataProvider('provideDumpRegeneratesTheNullCases')]
    public function testDumpRegeneratesTheNull(NullFormat $format, string $expectedYaml): void
    {
        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('format')->setRawValue($node, $format);

        $this->assertSame(
            [$expectedYaml],
            iterator_to_array(new YamlNullDumper()->dump($node, false), false),
            'A null without a source should be written in the spelling of its format.',
        );
    }

    /**
     * @return iterable<string, array{format: NullFormat, expectedYaml: string}>
     */
    public static function provideDumpRegeneratesTheNullCases(): iterable
    {
        yield 'empty' => ['format' => new NullFormat(NullType::EMPTY, null), 'expectedYaml' => ''];

        yield 'tilde' => ['format' => new NullFormat(NullType::TILDE, null), 'expectedYaml' => '~'];

        yield 'lowercase word' => [
            'format' => new NullFormat(NullType::WORD, LetterCase::LOWERCASE),
            'expectedYaml' => 'null',
        ];

        yield 'capitalized word' => [
            'format' => new NullFormat(NullType::WORD, LetterCase::CAPITALIZED),
            'expectedYaml' => 'Null',
        ];

        yield 'uppercase word' => [
            'format' => new NullFormat(NullType::WORD, LetterCase::UPPERCASE),
            'expectedYaml' => 'NULL',
        ];
    }

    public function testDumpRegeneratesAChangedNull(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('wasChanged')->setValue($node, true);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('format')->setRawValue($node, new NullFormat(NullType::TILDE, null));

        $this->assertSame(
            ['~'],
            iterator_to_array(new YamlNullDumper()->dump($node, false), false),
            'A changed null should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedNullWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('format')->setRawValue($node, new NullFormat(NullType::TILDE, null));

        $this->assertSame(
            ['~'],
            iterator_to_array(new YamlNullDumper()->dump($node, true), false),
            'A forced dump should regenerate an unchanged null.',
        );
    }

    #[DataProvider('provideDumpThrowsForANullWithACommentCases')]
    public function testDumpThrowsForANullWithAComment(bool $hasLineComment, bool $hasTrailingComment): void
    {
        $node = $this->createStub(YamlNull::class);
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
        $reflection->getProperty('format')->setRawValue($node, new NullFormat(NullType::TILDE, null));

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(new YamlNullDumper()->dump($node, false), false);
    }

    /**
     * @return iterable<string, array{hasLineComment: bool, hasTrailingComment: bool}>
     */
    public static function provideDumpThrowsForANullWithACommentCases(): iterable
    {
        yield 'line comment' => ['hasLineComment' => true, 'hasTrailingComment' => false];

        yield 'trailing comment' => ['hasLineComment' => false, 'hasTrailingComment' => true];
    }
}
