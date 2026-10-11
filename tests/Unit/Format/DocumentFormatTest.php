<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\DocumentFormat;

/**
 * @internal
 */
#[CoversClass(DocumentFormat::class)]
final class DocumentFormatTest extends TestCase
{
    #[DataProvider('provideValidValueCases')]
    public function testValidValue(string $blankLinesBehindRootNode): void
    {
        $format = new DocumentFormat(blankLinesBehindRootNode: $blankLinesBehindRootNode);

        $this->assertSame(
            $blankLinesBehindRootNode,
            $format->blankLinesBehindRootNode,
            'The format should keep the blank lines it was constructed with.',
        );
    }

    /**
     * @return iterable<string, array{blankLinesBehindRootNode: string}>
     */
    public static function provideValidValueCases(): iterable
    {
        yield 'nothing behind the root node' => ['blankLinesBehindRootNode' => ''];

        yield 'one blank line' => ['blankLinesBehindRootNode' => "\n"];

        yield 'blank lines with spaces and carriage returns' => ['blankLinesBehindRootNode' => "\r\n  \r\n"];
    }

    public function testDefaultValues(): void
    {
        $format = new DocumentFormat();

        $this->assertSame(
            '',
            $format->whitespaceAfterHeader,
            'A new document should have no whitespace behind its header.',
        );
        $this->assertSame(
            '',
            $format->whitespaceBeforeRootNode,
            'A new document should have no whitespace in front of its root node.',
        );
        $this->assertFalse(
            $format->isRootNodeCommentInFrontOfProperties,
            'The comment lines of a new root node should not stand in front of its properties.',
        );
        $this->assertFalse(
            $format->isRootNodeTrailingCommentBehindMarker,
            'The trailing comment of a new root node should stand behind its properties.',
        );
        $this->assertSame(
            '',
            $format->blankLinesBehindRootNode,
            'A new document should have no blank lines behind its root node.',
        );
    }

    public function testTheWhitespaceAroundTheHeaderIsKept(): void
    {
        $format = new DocumentFormat(whitespaceAfterHeader: "\n  ", whitespaceBeforeRootNode: "\n");

        $this->assertSame(
            "\n  ",
            $format->whitespaceAfterHeader,
            'The format should keep the whitespace behind the header it was constructed with.',
        );
        $this->assertSame(
            "\n",
            $format->whitespaceBeforeRootNode,
            'The format should keep the whitespace in front of the root node it was constructed with.',
        );
    }

    #[DataProvider('provideInvalidValueCases')]
    public function testInvalidValue(string $blankLinesBehindRootNode, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new DocumentFormat(blankLinesBehindRootNode: $blankLinesBehindRootNode);
    }

    /**
     * @return iterable<string, array{blankLinesBehindRootNode: string, expectedMessage: string}>
     */
    public static function provideInvalidValueCases(): iterable
    {
        yield 'a comment in the blank lines' => [
            'blankLinesBehindRootNode' => "# c\n",
            'expectedMessage' => 'DocumentFormat $blankLinesBehindRootNode must be whitespace only.',
        ];

        yield 'spaces behind the last blank line' => [
            'blankLinesBehindRootNode' => "\n  ",
            'expectedMessage' => 'DocumentFormat $blankLinesBehindRootNode must end in a line break when it is not '
                .'empty.',
        ];
    }

    public function testWithBlankLinesBehindRootNode(): void
    {
        $format = new DocumentFormat();

        $newFormat = $format->withBlankLinesBehindRootNode("\n\n");

        $this->assertNotSame($format, $newFormat, 'withBlankLinesBehindRootNode() should return a new format.');
        $this->assertSame(
            "\n\n",
            $newFormat->blankLinesBehindRootNode,
            'The new format should carry the blank lines it was given.',
        );
        $this->assertSame('', $format->blankLinesBehindRootNode, 'The original format should not change.');
    }

    public function testWithBlankLinesBehindRootNodeGuardsAgainstSpacesAtTheEnd(): void
    {
        $format = new DocumentFormat(blankLinesBehindRootNode: "\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'DocumentFormat $blankLinesBehindRootNode must end in a line break when it is not empty.',
        );

        $format->withBlankLinesBehindRootNode(' ');
    }

    public function testWithWhitespaceAfterHeader(): void
    {
        $format = new DocumentFormat();

        $newFormat = $format->withWhitespaceAfterHeader("\n  ");

        $this->assertNotSame($format, $newFormat, 'withWhitespaceAfterHeader() should return a new format.');
        $this->assertSame(
            "\n  ",
            $newFormat->whitespaceAfterHeader,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame('', $format->whitespaceAfterHeader, 'The original format should not change.');
    }

    public function testWithIsRootNodeCommentInFrontOfProperties(): void
    {
        $format = new DocumentFormat();

        $newFormat = $format->withIsRootNodeCommentInFrontOfProperties(true);

        $this->assertNotSame(
            $format,
            $newFormat,
            'withIsRootNodeCommentInFrontOfProperties() should return a new format.',
        );
        $this->assertTrue(
            $newFormat->isRootNodeCommentInFrontOfProperties,
            'The new format should carry the place of the comment lines it was given.',
        );
        $this->assertFalse($format->isRootNodeCommentInFrontOfProperties, 'The original format should not change.');
    }

    public function testWithIsRootNodeTrailingCommentBehindMarker(): void
    {
        $format = new DocumentFormat();

        $newFormat = $format->withIsRootNodeTrailingCommentBehindMarker(true);

        $this->assertNotSame(
            $format,
            $newFormat,
            'withIsRootNodeTrailingCommentBehindMarker() should return a new format.',
        );
        $this->assertTrue(
            $newFormat->isRootNodeTrailingCommentBehindMarker,
            'The new format should carry the place of the trailing comment it was given.',
        );
        $this->assertFalse($format->isRootNodeTrailingCommentBehindMarker, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeRootNode(): void
    {
        $format = new DocumentFormat();

        $newFormat = $format->withWhitespaceBeforeRootNode('  ');

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBeforeRootNode() should return a new format.');
        $this->assertSame(
            '  ',
            $newFormat->whitespaceBeforeRootNode,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame('', $format->whitespaceBeforeRootNode, 'The original format should not change.');
    }

    #[DataProvider('provideEveryWhitespaceSetterValidatesItsValueCases')]
    public function testEveryWhitespaceSetterValidatesItsValue(string $setter, string $expectedMessage): void
    {
        $format = new DocumentFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $format->{$setter}('1');
    }

    /**
     * @return iterable<string, array{setter: string, expectedMessage: string}>
     */
    public static function provideEveryWhitespaceSetterValidatesItsValueCases(): iterable
    {
        yield 'behind the header' => [
            'setter' => 'withWhitespaceAfterHeader',
            'expectedMessage' => 'DocumentFormat $whitespaceAfterHeader must be whitespace only.',
        ];

        yield 'in front of the root node' => [
            'setter' => 'withWhitespaceBeforeRootNode',
            'expectedMessage' => 'DocumentFormat $whitespaceBeforeRootNode must be whitespace only.',
        ];

        yield 'behind the root node' => [
            'setter' => 'withBlankLinesBehindRootNode',
            'expectedMessage' => 'DocumentFormat $blankLinesBehindRootNode must be whitespace only.',
        ];
    }
}
