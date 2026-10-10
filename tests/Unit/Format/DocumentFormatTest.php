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
        $this->assertSame(
            '',
            new DocumentFormat()->blankLinesBehindRootNode,
            'A new document should have no blank lines behind its root node.',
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
}
