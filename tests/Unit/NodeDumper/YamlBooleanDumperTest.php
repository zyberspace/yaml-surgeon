<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\YamlBooleanDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlBooleanDumper::class)]
#[UsesClass(BooleanFormat::class)]
final class YamlBooleanDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlBoolean::class, new YamlBooleanDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedBooleanFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["True # c\n"]);

        $node = $this->createStub(YamlBoolean::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  True # c\n"],
            iterator_to_array(new YamlBooleanDumper()->dump($node, false, LineBreak::LF, 2), false),
            'An unchanged boolean should be copied from its source, moved to its indentation.',
        );
    }

    public function testDumpCopiesFromTheStartOfALineByDefault(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["  True # c\n"]);

        $node = $this->createStub(YamlBoolean::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  True # c\n"],
            iterator_to_array(new YamlBooleanDumper()->dump($node, false), false),
            'Without a position, an unchanged boolean should be copied as it sits at the start of a line.',
        );
    }

    #[DataProvider('provideDumpRegeneratesTheBooleanCases')]
    public function testDumpRegeneratesTheBoolean(bool $data, LetterCase $letterCase, string $expectedYaml): void
    {
        $node = $this->createStub(YamlBoolean::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, $data);
        $reflection->getProperty('format')->setRawValue($node, new BooleanFormat($letterCase));

        $this->assertSame(
            [$expectedYaml],
            iterator_to_array(new YamlBooleanDumper()->dump($node, false), false),
            'A boolean without a source should be written in the casing of its format.',
        );
    }

    /**
     * @return iterable<string, array{data: bool, letterCase: LetterCase, expectedYaml: string}>
     */
    public static function provideDumpRegeneratesTheBooleanCases(): iterable
    {
        yield 'lowercase true' => ['data' => true, 'letterCase' => LetterCase::LOWERCASE, 'expectedYaml' => 'true'];

        yield 'capitalized true' => ['data' => true, 'letterCase' => LetterCase::CAPITALIZED, 'expectedYaml' => 'True'];

        yield 'uppercase true' => ['data' => true, 'letterCase' => LetterCase::UPPERCASE, 'expectedYaml' => 'TRUE'];

        yield 'lowercase false' => ['data' => false, 'letterCase' => LetterCase::LOWERCASE, 'expectedYaml' => 'false'];

        yield 'capitalized false' => [
            'data' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'expectedYaml' => 'False',
        ];

        yield 'uppercase false' => ['data' => false, 'letterCase' => LetterCase::UPPERCASE, 'expectedYaml' => 'FALSE'];
    }

    public function testDumpRegeneratesAChangedBoolean(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlBoolean::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('wasChanged')->setValue($node, true);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, true);
        $reflection->getProperty('format')->setRawValue($node, new BooleanFormat(LetterCase::LOWERCASE));

        $this->assertSame(
            ['true'],
            iterator_to_array(new YamlBooleanDumper()->dump($node, false), false),
            'A changed boolean should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedBooleanWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlBoolean::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, true);
        $reflection->getProperty('format')->setRawValue($node, new BooleanFormat(LetterCase::LOWERCASE));

        $this->assertSame(
            ['true'],
            iterator_to_array(new YamlBooleanDumper()->dump($node, true), false),
            'A forced dump should regenerate an unchanged boolean.',
        );
    }

    #[DataProvider('provideDumpThrowsForABooleanWithACommentCases')]
    public function testDumpThrowsForABooleanWithAComment(bool $hasLineComment, bool $hasTrailingComment): void
    {
        $node = $this->createStub(YamlBoolean::class);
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
        $reflection->getProperty('data')->setRawValue($node, true);
        $reflection->getProperty('format')->setRawValue($node, new BooleanFormat(LetterCase::LOWERCASE));

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(new YamlBooleanDumper()->dump($node, false), false);
    }

    /**
     * @return iterable<string, array{hasLineComment: bool, hasTrailingComment: bool}>
     */
    public static function provideDumpThrowsForABooleanWithACommentCases(): iterable
    {
        yield 'line comment' => ['hasLineComment' => true, 'hasTrailingComment' => false];

        yield 'trailing comment' => ['hasLineComment' => false, 'hasTrailingComment' => true];
    }
}
