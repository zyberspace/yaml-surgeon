<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowSequence;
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
     * @param array<int, int> $blankLines
     */
    #[DataProvider('provideWriteLineCommentCases')]
    public function testWriteLineComment(
        string $text,
        bool $isAtLineStart,
        int $indentation,
        int $leadingSpaces,
        int $indentationBelow,
        array $blankLines,
        string $expectedYaml,
    ): void {
        $comment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($comment, $text);
        $reflection->getProperty('isAtLineStart')->setRawValue($comment, $isAtLineStart);
        $reflection->getProperty('indentation')->setRawValue($comment, $indentation);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, $leadingSpaces);
        $reflection->getProperty('blankLines')->setRawValue($comment, $blankLines);

        $writer = new class {
            use WriteCommentsTrait;

            public function write(LineComment $comment, int $indentationBelow): string
            {
                return $this->writeLineComment($comment, $indentationBelow);
            }
        };

        $this->assertSame(
            $expectedYaml,
            $writer->write($comment, $indentationBelow),
            'Each line of the comment should stand on a line of its own, indented from the line below it.',
        );
    }

    /**
     * @return iterable<string, array{
     *     text: string,
     *     isAtLineStart: bool,
     *     indentation: int,
     *     leadingSpaces: int,
     *     indentationBelow: int,
     *     blankLines: array<int, int>,
     *     expectedYaml: string,
     * }>
     */
    public static function provideWriteLineCommentCases(): iterable
    {
        yield 'one line' => [
            'text' => 'c',
            'isAtLineStart' => false,
            'indentation' => 0,
            'leadingSpaces' => 1,
            'indentationBelow' => 2,
            'blankLines' => [],
            'expectedYaml' => "  # c\n",
        ];

        yield 'lines with spaces of their own and without text' => [
            'text' => "a:\n  b\n",
            'isAtLineStart' => false,
            'indentation' => 0,
            'leadingSpaces' => 2,
            'indentationBelow' => 0,
            'blankLines' => [],
            'expectedYaml' => "#  a:\n#    b\n#\n",
        ];

        yield 'indented deeper than the line below' => [
            'text' => 'c',
            'isAtLineStart' => false,
            'indentation' => 2,
            'leadingSpaces' => 0,
            'indentationBelow' => 2,
            'blankLines' => [],
            'expectedYaml' => "    #c\n",
        ];

        yield 'indented less than the line below' => [
            'text' => 'c',
            'isAtLineStart' => false,
            'indentation' => -2,
            'leadingSpaces' => 1,
            'indentationBelow' => 4,
            'blankLines' => [],
            'expectedYaml' => "  # c\n",
        ];

        yield 'indented further left than the start of the line' => [
            'text' => 'c',
            'isAtLineStart' => false,
            'indentation' => -4,
            'leadingSpaces' => 1,
            'indentationBelow' => 2,
            'blankLines' => [],
            'expectedYaml' => "# c\n",
        ];

        yield 'at the start of the line' => [
            'text' => "a\nb",
            'isAtLineStart' => true,
            'indentation' => 0,
            'leadingSpaces' => 1,
            'indentationBelow' => 4,
            'blankLines' => [],
            'expectedYaml' => "# a\n# b\n",
        ];

        yield 'blank lines between the lines and behind the last one' => [
            'text' => "a\nb",
            'isAtLineStart' => false,
            'indentation' => 0,
            'leadingSpaces' => 1,
            'indentationBelow' => 4,
            'blankLines' => [1 => 1, 2 => 2],
            'expectedYaml' => "    # a\n\n    # b\n\n\n",
        ];

        yield 'blank lines in front of the first line' => [
            'text' => 'c',
            'isAtLineStart' => false,
            'indentation' => 0,
            'leadingSpaces' => 1,
            'indentationBelow' => 0,
            'blankLines' => [0 => 1],
            'expectedYaml' => "\n# c\n",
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
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, $text);
        $reflection->getProperty('spacesBefore')->setRawValue($comment, $spacesBefore);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, $leadingSpaces);

        $writer = new class {
            use WriteCommentsTrait;

            public function write(TrailingComment $comment, int $column): string
            {
                return $this->writeTrailingComment($comment, $column);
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
            'expectedYaml' => " #a\n     #  b\n     #",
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
        yield 'comment line first' => [
            'yaml' => "  # c\n  v\n",
            'region' => [0, 10],
            'expectedInSource' => true,
        ];

        yield 'blank line in front of the comment line' => [
            'yaml' => "\n  # c\n  v\n",
            'region' => [0, 11],
            'expectedInSource' => true,
        ];

        yield 'content first' => [
            'yaml' => "  v # c\n",
            'region' => [0, 8],
            'expectedInSource' => false,
        ];

        yield 'nothing but blank lines' => [
            'yaml' => "\n  \n",
            'region' => [0, 4],
            'expectedInSource' => false,
        ];
    }

    #[DataProvider('provideIsTrailingCommentInSourceCases')]
    public function testIsTrailingCommentInSource(
        string $yaml,
        string $text,
        int $leadingSpaces,
        bool $expectedInSource,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, $text);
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

        yield 'no comment at all' => [
            'yaml' => 'v',
            'text' => 'v',
            'leadingSpaces' => 0,
            'expectedInSource' => false,
        ];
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
                return $this->breakLineInFront($yaml, $isLineEnded, $canTakeComment, 2);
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
            'expectedYaml' => "\n  1",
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
            'yaml' => " # c\n 1",
            'isLineEnded' => false,
            'canTakeComment' => false,
            'expectedYaml' => "\n  # c\n 1",
        ];

        yield 'comment where a comment can stand' => [
            'yaml' => " # c\n 1",
            'isLineEnded' => false,
            'canTakeComment' => true,
            'expectedYaml' => " # c\n 1",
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
        int $lineBreaksBeforeComma,
        bool $forceRecreate,
        string $source,
        bool $expectedEndsInComment,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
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
            new FlowSequenceItemFormat()->withLineBreaksBeforeComma($lineBreaksBeforeComma),
        );
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($item, null);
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
     *     lineBreaksBeforeComma: int,
     *     forceRecreate: bool,
     *     source: string,
     *     expectedEndsInComment: bool,
     * }>
     */
    public static function provideEndsInCommentCases(): iterable
    {
        yield 'no comment' => [
            'hasComment' => false,
            'lineBreaksBeforeComma' => 1,
            'forceRecreate' => false,
            'source' => '1 # c',
            'expectedEndsInComment' => false,
        ];

        yield 'line break behind the entry' => [
            'hasComment' => true,
            'lineBreaksBeforeComma' => 1,
            'forceRecreate' => true,
            'source' => '1',
            'expectedEndsInComment' => true,
        ];

        yield 'copied value that ends in the comment' => [
            'hasComment' => true,
            'lineBreaksBeforeComma' => 0,
            'forceRecreate' => false,
            'source' => '1 # c',
            'expectedEndsInComment' => true,
        ];

        yield 'comment behind the comma' => [
            'hasComment' => true,
            'lineBreaksBeforeComma' => 0,
            'forceRecreate' => false,
            'source' => '1',
            'expectedEndsInComment' => false,
        ];
    }

    #[DataProvider('provideEndsInCommentReadsTheGapOfTheCollectionBehindTheLastEntryCases')]
    public function testEndsInCommentReadsTheGapOfTheCollectionBehindTheLastEntry(
        bool $hasClosingComment,
        FlowCollectionFormat $format,
        bool $expectedEndsInComment,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNode::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'format')->setRawValue(
            $item,
            new FlowSequenceItemFormat()->withLineBreaksBeforeComma(1),
        );
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('closingComment')->setRawValue(
            $sequence,
            $hasClosingComment ? $this->createStub(LineComment::class) : null,
        );
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($item, $sequence);

        $writer = new class {
            use WriteCommentsTrait;

            public function check(YamlFlowSequenceItem $item): bool
            {
                return $this->endsInComment($item, true);
            }
        };

        $this->assertSame(
            $expectedEndsInComment,
            $writer->check($item),
            'Behind the last entry without a comma, the gap of the collection should decide whether a line break '
            .'follows the comment.',
        );
    }

    /**
     * @return iterable<string, array{
     *     hasClosingComment: bool,
     *     format: FlowCollectionFormat,
     *     expectedEndsInComment: bool,
     * }>
     */
    public static function provideEndsInCommentReadsTheGapOfTheCollectionBehindTheLastEntryCases(): iterable
    {
        yield 'closer on the same line' => [
            'hasClosingComment' => false,
            'format' => new FlowCollectionFormat(),
            'expectedEndsInComment' => false,
        ];

        yield 'closer on a new line' => [
            'hasClosingComment' => false,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedEndsInComment' => true,
        ];

        yield 'closing comment on the same line' => [
            'hasClosingComment' => true,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedEndsInComment' => false,
        ];

        yield 'closing comment on a new line' => [
            'hasClosingComment' => true,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeClosingComment(1),
            'expectedEndsInComment' => true,
        ];

        yield 'trailing comma, whose gap the entry holds' => [
            'hasClosingComment' => false,
            'format' => new FlowCollectionFormat()->withHasTrailingComma(true),
            'expectedEndsInComment' => true,
        ];
    }

    #[DataProvider('provideIsTrailingCommentCopiedCases')]
    public function testIsTrailingCommentCopied(
        bool $forceRecreate,
        bool $wasChanged,
        ?string $source,
        bool $expectedCopied,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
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
