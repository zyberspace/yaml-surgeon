<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Format\BooleanFormat;

/**
 * @internal
 */
#[CoversClass(BooleanFormat::class)]
final class BooleanFormatTest extends TestCase
{
    public function testConstruct(): void
    {
        $format = new BooleanFormat(letterCase: LetterCase::CAPITALIZED);

        $this->assertSame(
            LetterCase::CAPITALIZED,
            $format->letterCase,
            'The format should keep the letter casing it was constructed with.',
        );
    }

    public function testDefaultValues(): void
    {
        $format = new BooleanFormat();

        $this->assertSame(LetterCase::LOWERCASE, $format->letterCase, 'A new boolean should be written in lowercase.');
    }

    public function testWithLetterCaseReturnsANewFormatWithTheLetterCaseChanged(): void
    {
        $format = new BooleanFormat();

        $changed = $format->withLetterCase(LetterCase::UPPERCASE);

        $this->assertNotSame($format, $changed, 'withLetterCase() should return a new format.');
        $this->assertSame(LetterCase::UPPERCASE, $changed->letterCase, 'withLetterCase() should change the casing.');
        $this->assertSame(
            LetterCase::LOWERCASE,
            $format->letterCase,
            'withLetterCase() should leave the original format untouched.',
        );
    }
}
