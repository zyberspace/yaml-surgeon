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
        $format = new DocumentFormat()->withBlankLinesBehindRootNode($blankLinesBehindRootNode);

        $this->assertSame(
            $blankLinesBehindRootNode,
            $format->blankLinesBehindRootNode,
            'The format should keep the blank lines it was given.',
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
        $this->assertSame(
            '',
            $format->blankLinesBehindRootNode,
            'A new document should have no blank lines behind its root node.',
        );
        $this->assertSame(
            '',
            $format->blankLinesBeforeStartMarker,
            'A new document should have no blank lines above its "---" line.',
        );
        $this->assertSame(
            '',
            $format->whitespaceBehindStartMarker,
            'The root node of a new document should not start on the "---" line.',
        );
        $this->assertSame(
            '',
            $format->blankLinesBehindEndMarker,
            'A new document should have no blank lines below its "..." line.',
        );
    }

    public function testTheWhitespaceAroundTheHeaderIsKept(): void
    {
        $format = new DocumentFormat()->withWhitespaceAfterHeader("\n  ")->withWhitespaceBeforeRootNode("\n");

        $this->assertSame(
            "\n  ",
            $format->whitespaceAfterHeader,
            'The format should keep the whitespace behind the header it was given.',
        );
        $this->assertSame(
            "\n",
            $format->whitespaceBeforeRootNode,
            'The format should keep the whitespace in front of the root node it was given.',
        );
    }

    #[DataProvider('provideInvalidValueCases')]
    public function testInvalidValue(string $blankLinesBehindRootNode, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new DocumentFormat()->withBlankLinesBehindRootNode($blankLinesBehindRootNode);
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
        $format = new DocumentFormat()->withBlankLinesBehindRootNode("\n");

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

    #[DataProvider('provideEveryBlankLinesSetterKeepsItsValueCases')]
    public function testEveryBlankLinesSetterKeepsItsValue(string $setter, string $property): void
    {
        $format = new DocumentFormat();

        $newFormat = $format->{$setter}("\r\n  \n");

        $this->assertNotSame($format, $newFormat, 'The setter should return a new format.');
        $this->assertSame("\r\n  \n", $newFormat->{$property}, 'The new format should carry the blank lines.');
        $this->assertSame('', $format->{$property}, 'The original format should not change.');
        $this->assertSame('', $format->{$setter}('')->{$property}, 'No blank lines at all should be valid too.');
    }

    #[DataProvider('provideEveryBlankLinesSetterKeepsItsValueCases')]
    public function testEveryBlankLinesSetterGuardsAgainstSpacesAtTheEnd(string $setter, string $property): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf(
            'DocumentFormat $%s must end in a line break when it is not empty.',
            $property,
        ));

        new DocumentFormat()->{$setter}("\n  ");
    }

    /**
     * @return iterable<string, array{setter: string, property: string}>
     */
    public static function provideEveryBlankLinesSetterKeepsItsValueCases(): iterable
    {
        yield 'behind the root node' => [
            'setter' => 'withBlankLinesBehindRootNode',
            'property' => 'blankLinesBehindRootNode',
        ];

        yield 'above the start marker' => [
            'setter' => 'withBlankLinesBeforeStartMarker',
            'property' => 'blankLinesBeforeStartMarker',
        ];

        yield 'behind the end marker' => [
            'setter' => 'withBlankLinesBehindEndMarker',
            'property' => 'blankLinesBehindEndMarker',
        ];
    }

    public function testWithWhitespaceBehindStartMarker(): void
    {
        $format = new DocumentFormat();

        $newFormat = $format->withWhitespaceBehindStartMarker('   ');

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBehindStartMarker() should return a new format.');
        $this->assertSame(
            '   ',
            $newFormat->whitespaceBehindStartMarker,
            'The new format should carry the spaces it was given.',
        );
        $this->assertSame('', $format->whitespaceBehindStartMarker, 'The original format should not change.');
    }

    public function testWithWhitespaceBehindStartMarkerGuardsAgainstALineBreak(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('DocumentFormat $whitespaceBehindStartMarker must be spaces only.');

        new DocumentFormat()->withWhitespaceBehindStartMarker(" \n");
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

        yield 'above the start marker' => [
            'setter' => 'withBlankLinesBeforeStartMarker',
            'expectedMessage' => 'DocumentFormat $blankLinesBeforeStartMarker must be whitespace only.',
        ];

        yield 'behind the start marker' => [
            'setter' => 'withWhitespaceBehindStartMarker',
            'expectedMessage' => 'DocumentFormat $whitespaceBehindStartMarker must be spaces only.',
        ];

        yield 'behind the end marker' => [
            'setter' => 'withBlankLinesBehindEndMarker',
            'expectedMessage' => 'DocumentFormat $blankLinesBehindEndMarker must be whitespace only.',
        ];
    }
}
