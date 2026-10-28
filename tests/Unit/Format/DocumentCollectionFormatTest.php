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
        $format = new DocumentCollectionFormat()->withLineBreak(LineBreak::CRLF);

        $this->assertSame(
            LineBreak::CRLF,
            $format->lineBreak,
            'The format should keep the line break it was given.',
        );
    }

    public function testDefaultValues(): void
    {
        $format = new DocumentCollectionFormat();

        $this->assertSame(LineBreak::LF, $format->lineBreak, 'A new file should use the "\n" line break.');
        $this->assertFalse($format->hasByteOrderMark, 'A new file should start without a byte order mark.');
    }

    public function testWithHasByteOrderMarkReturnsANewFormatWithTheMarkChanged(): void
    {
        $format = new DocumentCollectionFormat()->withLineBreak(LineBreak::CRLF);

        $changed = $format->withHasByteOrderMark(true);

        $this->assertNotSame($format, $changed, 'withHasByteOrderMark() should return a new format.');
        $this->assertTrue($changed->hasByteOrderMark, 'withHasByteOrderMark() should change the byte order mark.');
        $this->assertSame(LineBreak::CRLF, $changed->lineBreak, 'withHasByteOrderMark() should keep the line break.');
        $this->assertFalse($format->hasByteOrderMark, 'withHasByteOrderMark() should leave the original untouched.');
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
