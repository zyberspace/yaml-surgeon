<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\WriteCommentsTrait;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversTrait(WriteCommentsTrait::class)]
#[UsesClass(FlowSequenceItemFormat::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class WriteCommentsTraitTest extends TestCase
{
    /**
     * @param array<int, string> $blankLines
     */
    #[DataProvider('provideWriteLineCommentCases')]
    public function testWriteLineComment(
        string $text,
        int $spacesBefore,
        int $leadingSpaces,
        int $shift,
        array $blankLines,
        string $expectedYaml,
    ): void {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, $text);
        $reflection->getProperty('spacesBefore')->setRawValue($comment, $spacesBefore);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, $leadingSpaces);
        $reflection->getProperty('blankLines')->setRawValue($comment, $blankLines);

        $writer = new class {
            use WriteCommentsTrait;

            public function write(Comment $comment, int $shift): string
            {
                return $this->writeLineComment($comment, $shift, LineBreak::CRLF);
            }
        };

        $this->assertSame(
            $expectedYaml,
            $writer->write($comment, $shift),
            'Each line of the comment should stand on a line of its own, moved with the nearest block collection.',
        );
    }

    /**
     * @return iterable<string, array{
     *     text: string,
     *     spacesBefore: int,
     *     leadingSpaces: int,
     *     shift: int,
     *     blankLines: array<int, string>,
     *     expectedYaml: string,
     * }>
     */
    public static function provideWriteLineCommentCases(): iterable
    {
        yield 'one line' => [
            'text' => 'c',
            'spacesBefore' => 2,
            'leadingSpaces' => 1,
            'shift' => 0,
            'blankLines' => [],
            'expectedYaml' => "  # c\r\n",
        ];

        yield 'lines with spaces of their own and without text' => [
            'text' => "a:\n  b\n",
            'spacesBefore' => 0,
            'leadingSpaces' => 2,
            'shift' => 0,
            'blankLines' => [],
            'expectedYaml' => "#  a:\r\n#    b\r\n#\r\n",
        ];

        yield 'moved right' => [
            'text' => 'c',
            'spacesBefore' => 2,
            'leadingSpaces' => 0,
            'shift' => 2,
            'blankLines' => [],
            'expectedYaml' => "    #c\r\n",
        ];

        yield 'moved further left than its indentation' => [
            'text' => 'c',
            'spacesBefore' => 2,
            'leadingSpaces' => 1,
            'shift' => -4,
            'blankLines' => [],
            'expectedYaml' => "# c\r\n",
        ];

        yield 'blank lines between the lines and behind the last one' => [
            'text' => "a\nb",
            'spacesBefore' => 2,
            'leadingSpaces' => 1,
            'shift' => 2,
            'blankLines' => [1 => "\r\n", 2 => "  \r\n\r\n"],
            'expectedYaml' => "    # a\r\n\r\n    # b\r\n  \r\n\r\n",
        ];

        yield 'blank lines in front of the first line' => [
            'text' => 'c',
            'spacesBefore' => 0,
            'leadingSpaces' => 1,
            'shift' => 0,
            'blankLines' => [0 => "\r\n"],
            'expectedYaml' => "\r\n# c\r\n",
        ];
    }

    #[DataProvider('provideWriteTrailingCommentCases')]
    public function testWriteTrailingComment(
        string $text,
        int $spacesBefore,
        int $leadingSpaces,
        int $column,
        string $expectedYaml,
    ): void {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, $text);
        $reflection->getProperty('spacesBefore')->setRawValue($comment, $spacesBefore);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, $leadingSpaces);

        $writer = new class {
            use WriteCommentsTrait;

            public function write(Comment $comment, int $column): string
            {
                return $this->writeTrailingComment($comment, $column, LineBreak::CRLF);
            }
        };

        $this->assertSame(
            $expectedYaml,
            $writer->write($comment, $column),
            'Each further line of the comment should start with its \'#\' sign below the first one.',
        );
    }

    /**
     * @return iterable<string, array{
     *     text: string,
     *     spacesBefore: int,
     *     leadingSpaces: int,
     *     column: int,
     *     expectedYaml: string,
     * }>
     */
    public static function provideWriteTrailingCommentCases(): iterable
    {
        yield 'one line' => [
            'text' => 'c',
            'spacesBefore' => 2,
            'leadingSpaces' => 1,
            'column' => 4,
            'expectedYaml' => '  # c',
        ];

        yield 'lines with spaces of their own and without text' => [
            'text' => "a\n  b\n",
            'spacesBefore' => 1,
            'leadingSpaces' => 0,
            'column' => 4,
            'expectedYaml' => " #a\r\n     #  b\r\n     #",
        ];

        yield 'no space in front of the \'#\' sign' => [
            'text' => "a\nb",
            'spacesBefore' => 0,
            'leadingSpaces' => 1,
            'column' => 2,
            'expectedYaml' => " # a\r\n   # b",
        ];
    }

    /**
     * @param array{0: int, 1: int} $region
     */
    #[DataProvider('provideIsLineCommentInSourceCases')]
    public function testIsLineCommentInSource(string $yaml, array $region, bool $expectedInSource): void
    {
        $node = $this->createStub(YamlNode::class);
        new \ReflectionObject($node)->getProperty('yaml')->setValue(
            $node,
            new YamlReference(new YamlDataHolder($yaml), ...$region),
        );

        $writer = new class {
            use WriteCommentsTrait;

            /**
             * @param YamlNode<mixed> $node
             */
            public function check(YamlNode $node): bool
            {
                return $this->isLineCommentInSource($node);
            }
        };

        $this->assertSame(
            $expectedInSource,
            $writer->check($node),
            'Only a source whose first line with content is a comment line should hold the line comment.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, region: array{0: int, 1: int}, expectedInSource: bool}>
     */
    public static function provideIsLineCommentInSourceCases(): iterable
    {
        yield 'comment line first' => ['yaml' => "  # c\n  v\n", 'region' => [0, 10], 'expectedInSource' => true];

        yield 'blank line in front of the comment line' => [
            'yaml' => "\n  # c\n  v\n",
            'region' => [0, 11],
            'expectedInSource' => true,
        ];

        yield 'content first' => ['yaml' => "  v # c\n", 'region' => [0, 8], 'expectedInSource' => false];

        yield 'nothing but blank lines' => ['yaml' => "\n  \n", 'region' => [0, 4], 'expectedInSource' => false];
    }

    #[DataProvider('provideIsTrailingCommentInSourceCases')]
    public function testIsTrailingCommentInSource(
        string $yaml,
        string $text,
        int $leadingSpaces,
        bool $expectedInSource,
    ): void {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, $text);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, $leadingSpaces);

        $node = $this->createStub(YamlNode::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue(
            $node,
            new YamlReference(new YamlDataHolder($yaml), 0, \strlen($yaml)),
        );
        $reflection->getProperty('trailingComment')->setRawValue($node, $comment);

        $writer = new class {
            use WriteCommentsTrait;

            /**
             * @param YamlNode<mixed> $node
             */
            public function check(YamlNode $node): bool
            {
                return $this->isTrailingCommentInSource($node);
            }
        };

        $this->assertSame(
            $expectedInSource,
            $writer->check($node),
            'Only a source that ends with the last line of the comment should hold the trailing comment.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, text: string, leadingSpaces: int, expectedInSource: bool}>
     */
    public static function provideIsTrailingCommentInSourceCases(): iterable
    {
        yield 'comment at the end' => [
            'yaml' => "v  # c \r\n",
            'text' => 'c',
            'leadingSpaces' => 1,
            'expectedInSource' => true,
        ];

        yield 'last line of a comment spanning lines' => [
            'yaml' => "v # c\n  # d\n",
            'text' => "c\nd",
            'leadingSpaces' => 1,
            'expectedInSource' => true,
        ];

        yield 'comment without text' => [
            'yaml' => "v #\n",
            'text' => '',
            'leadingSpaces' => 3,
            'expectedInSource' => true,
        ];

        yield 'comment with more than one space behind the \'#\' sign' => [
            'yaml' => 'v #  c',
            'text' => 'c',
            'leadingSpaces' => 2,
            'expectedInSource' => true,
        ];

        yield 'other spaces behind the \'#\' sign' => [
            'yaml' => 'v #  c',
            'text' => 'c',
            'leadingSpaces' => 1,
            'expectedInSource' => false,
        ];

        yield '\'#\' sign without a space in front of it' => [
            'yaml' => 'v#c',
            'text' => 'c',
            'leadingSpaces' => 0,
            'expectedInSource' => false,
        ];

        yield 'no comment at all' => ['yaml' => 'v', 'text' => 'v', 'leadingSpaces' => 0, 'expectedInSource' => false];
    }

    #[DataProvider('provideBreakLineInFrontCases')]
    public function testBreakLineInFront(
        string $yaml,
        bool $isLineEnded,
        bool $canTakeComment,
        string $expectedYaml,
    ): void {
        $writer = new class {
            use WriteCommentsTrait;

            public function break(string $yaml, bool $isLineEnded, bool $canTakeComment): string
            {
                return $this->breakLineInFront($yaml, $isLineEnded, $canTakeComment, LineBreak::CRLF, 2);
            }
        };

        $this->assertSame(
            $expectedYaml,
            $writer->break($yaml, $isLineEnded, $canTakeComment),
            'The YAML should start the next line only where it can not continue the current one.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, isLineEnded: bool, canTakeComment: bool, expectedYaml: string}>
     */
    public static function provideBreakLineInFrontCases(): iterable
    {
        yield 'value behind a comment' => [
            'yaml' => ' 1',
            'isLineEnded' => true,
            'canTakeComment' => true,
            'expectedYaml' => "\r\n  1",
        ];

        yield 'line feed behind a comment' => [
            'yaml' => " \n  1",
            'isLineEnded' => true,
            'canTakeComment' => true,
            'expectedYaml' => " \n  1",
        ];

        yield 'carriage return behind a comment' => [
            'yaml' => "\r\n  1",
            'isLineEnded' => true,
            'canTakeComment' => false,
            'expectedYaml' => "\r\n  1",
        ];

        yield 'comment where a comment can not stand' => [
            'yaml' => " # c\r\n 1",
            'isLineEnded' => false,
            'canTakeComment' => false,
            'expectedYaml' => "\r\n  # c\r\n 1",
        ];

        yield 'comment where a comment can stand' => [
            'yaml' => " # c\r\n 1",
            'isLineEnded' => false,
            'canTakeComment' => true,
            'expectedYaml' => " # c\r\n 1",
        ];

        yield 'value where a comment can not stand' => [
            'yaml' => ' 1',
            'isLineEnded' => false,
            'canTakeComment' => false,
            'expectedYaml' => ' 1',
        ];
    }

    #[DataProvider('provideEndsInCommentCases')]
    public function testEndsInComment(
        bool $hasComment,
        string $whitespaceAfter,
        bool $forceRecreate,
        string $source,
        bool $expectedEndsInComment,
    ): void {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'c');
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNode::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder($source), 0, \strlen($source)),
        );
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('trailingComment')->setRawValue($value, $hasComment ? $comment : null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'format')->setRawValue(
            $item,
            new FlowSequenceItemFormat()->withWhitespaceAfter($whitespaceAfter),
        );
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $writer = new class {
            use WriteCommentsTrait;

            public function check(YamlFlowSequenceItem $item, bool $forceRecreate): bool
            {
                return $this->endsInComment($item, $forceRecreate);
            }
        };

        $this->assertSame(
            $expectedEndsInComment,
            $writer->check($item, $forceRecreate),
            'An entry should end in the comment of its value where a line break follows, or where a copy of the value '
            .'writes it.',
        );
    }

    /**
     * @return iterable<string, array{
     *     hasComment: bool,
     *     whitespaceAfter: string,
     *     forceRecreate: bool,
     *     source: string,
     *     expectedEndsInComment: bool,
     * }>
     */
    public static function provideEndsInCommentCases(): iterable
    {
        yield 'no comment' => [
            'hasComment' => false,
            'whitespaceAfter' => "\n",
            'forceRecreate' => false,
            'source' => '1 # c',
            'expectedEndsInComment' => false,
        ];

        yield 'line break behind the entry' => [
            'hasComment' => true,
            'whitespaceAfter' => "\n",
            'forceRecreate' => true,
            'source' => '1',
            'expectedEndsInComment' => true,
        ];

        yield 'copied value that ends in the comment' => [
            'hasComment' => true,
            'whitespaceAfter' => '',
            'forceRecreate' => false,
            'source' => '1 # c',
            'expectedEndsInComment' => true,
        ];

        yield 'comment behind the comma' => [
            'hasComment' => true,
            'whitespaceAfter' => ' ',
            'forceRecreate' => false,
            'source' => '1',
            'expectedEndsInComment' => false,
        ];
    }

    #[DataProvider('provideIsTrailingCommentCopiedCases')]
    public function testIsTrailingCommentCopied(
        bool $forceRecreate,
        bool $wasChanged,
        ?string $source,
        bool $expectedCopied,
    ): void {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'c');
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $node = $this->createStub(YamlNode::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue(
            $node,
            $source === null ? null : new YamlReference(new YamlDataHolder($source), 0, \strlen($source)),
        );
        $reflection->getProperty('wasChanged')->setValue($node, $wasChanged);
        $reflection->getProperty('trailingComment')->setRawValue($node, $comment);

        $writer = new class {
            use WriteCommentsTrait;

            /**
             * @param YamlNode<mixed> $node
             */
            public function check(YamlNode $node, bool $forceRecreate): bool
            {
                return $this->isTrailingCommentCopied($node, $forceRecreate);
            }
        };

        $this->assertSame(
            $expectedCopied,
            $writer->check($node, $forceRecreate),
            'Only an unchanged node whose source ends with its comment should leave the comment to its copy.',
        );
    }

    /**
     * @return iterable<string, array{forceRecreate: bool, wasChanged: bool, source: null|string, expectedCopied: bool}>
     */
    public static function provideIsTrailingCommentCopiedCases(): iterable
    {
        yield 'copied' => [
            'forceRecreate' => false,
            'wasChanged' => false,
            'source' => '1 # c',
            'expectedCopied' => true,
        ];

        yield 'forced' => [
            'forceRecreate' => true,
            'wasChanged' => false,
            'source' => '1 # c',
            'expectedCopied' => false,
        ];

        yield 'changed' => [
            'forceRecreate' => false,
            'wasChanged' => true,
            'source' => '1 # c',
            'expectedCopied' => false,
        ];

        yield 'without a source' => [
            'forceRecreate' => false,
            'wasChanged' => false,
            'source' => null,
            'expectedCopied' => false,
        ];

        yield 'source without the comment' => [
            'forceRecreate' => false,
            'wasChanged' => false,
            'source' => '1',
            'expectedCopied' => false,
        ];
    }
}
