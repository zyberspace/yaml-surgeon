<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Format\DocumentCollectionFormat;

/**
 * @internal
 */
#[CoversClass(DocumentCollectionFormat::class)]
final class DocumentCollectionFormatTest extends TestCase
{
    public function testConstruct(): void
    {
        $format = new DocumentCollectionFormat(lineBreak: LineBreak::CRLF);

        $this->assertSame(
            LineBreak::CRLF,
            $format->lineBreak,
            'The format should keep the line break it was constructed with.',
        );
    }

    public function testDefaultValues(): void
    {
        $format = new DocumentCollectionFormat();

        $this->assertSame(LineBreak::LF, $format->lineBreak, 'A new file should use the "\n" line break.');
    }

    public function testWithLineBreakReturnsANewFormatWithTheLineBreakChanged(): void
    {
        $format = new DocumentCollectionFormat();

        $changed = $format->withLineBreak(LineBreak::CRLF);

        $this->assertNotSame($format, $changed, 'withLineBreak() should return a new format.');
        $this->assertSame(LineBreak::CRLF, $changed->lineBreak, 'withLineBreak() should change the line break.');
        $this->assertSame(
            LineBreak::LF,
            $format->lineBreak,
            'withLineBreak() should leave the original format untouched.',
        );
    }
}
