<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Anchor;

/**
 * @internal
 */
#[CoversClass(Anchor::class)]
final class AnchorTest extends TestCase
{
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(string $name, string $whitespaceAfter): void
    {
        $anchor = new Anchor(name: $name, whitespaceAfter: $whitespaceAfter, start: 10);

        $this->assertSame($name, $anchor->name, 'The anchor should keep the name it was constructed with.');
        $this->assertSame(
            $whitespaceAfter,
            $anchor->whitespaceAfter,
            'The anchor should keep the whitespace behind it that it was constructed with.',
        );
        $this->assertSame(10, $anchor->start, 'The anchor should keep the offset it was constructed with.');
    }

    /**
     * @return iterable<string, array{name: string, whitespaceAfter: string}>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the anchor of `a: &base 1`' => [
            'name' => 'base',
            'whitespaceAfter' => ' ',
        ];

        yield 'a name spelled with everything but the flow indicators' => [
            'name' => 'base-1.2_x:*&!',
            'whitespaceAfter' => ' ',
        ];

        yield 'the anchor of `a: &base` with a mapping below it' => [
            'name' => 'base',
            'whitespaceAfter' => "\n  ",
        ];

        yield 'the anchor of `a: &base` with nothing behind it' => [
            'name' => 'base',
            'whitespaceAfter' => '',
        ];
    }

    public function testDefaultValues(): void
    {
        $anchor = new Anchor(name: 'base');

        $this->assertSame(' ', $anchor->whitespaceAfter, 'A new anchor should have one space behind it.');
        $this->assertSame(0, $anchor->start, 'An anchor that was not read out of a document starts at zero.');
    }

    public function testWithNameKeepsEverythingElse(): void
    {
        $anchor = new Anchor(name: 'base', start: 10);

        $renamed = $anchor->withName('other');

        $this->assertSame('other', $renamed->name, 'The new anchor should carry the new name.');
        $this->assertSame(' ', $renamed->whitespaceAfter, 'The whitespace behind the anchor should survive a rename.');
        $this->assertSame(10, $renamed->start, 'The offset should survive a rename.');
        $this->assertSame('base', $anchor->name, 'The anchor that was renamed should be left alone.');
    }

    public function testWithWhitespaceAfterKeepsEverythingElse(): void
    {
        $anchor = new Anchor(name: 'base', start: 10);

        $respaced = $anchor->withWhitespaceAfter("\n  ");

        $this->assertSame("\n  ", $respaced->whitespaceAfter, 'The new anchor should carry the new whitespace.');
        $this->assertSame('base', $respaced->name, 'The name should survive a respacing.');
        $this->assertSame(10, $respaced->start, 'The offset should survive a respacing.');
        $this->assertSame(' ', $anchor->whitespaceAfter, 'The anchor that was respaced should be left alone.');
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(string $name, string $whitespaceAfter, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new Anchor(name: $name, whitespaceAfter: $whitespaceAfter);
    }

    /**
     * @return iterable<string, array{name: string, whitespaceAfter: string, expectedMessage: string}>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'no name at all' => [
            'name' => '',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Anchor $name must not be empty.',
        ];

        yield 'a name broken by a space' => [
            'name' => 'base other',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a line break' => [
            'name' => "base\nother",
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a carriage return' => [
            'name' => "base\rother",
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence opener' => [
            'name' => 'base[',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence closer' => [
            'name' => 'base]',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping opener' => [
            'name' => 'base{',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping closer' => [
            'name' => 'base}',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a comma' => [
            'name' => 'base,other',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'the node behind the anchor' => [
            'name' => 'base',
            'whitespaceAfter' => ' 1',
            'expectedMessage' => 'Anchor $whitespaceAfter must be whitespace only.',
        ];
    }

    public function testWithNameGuardsTheNewName(): void
    {
        $anchor = new Anchor(name: 'base', start: 10);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Anchor $name must not contain whitespace or any of "[]{},".');

        $anchor->withName('base other');
    }

    public function testWithWhitespaceAfterGuardsTheNewWhitespace(): void
    {
        $anchor = new Anchor(name: 'base', start: 10);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Anchor $whitespaceAfter must be whitespace only.');

        $anchor->withWhitespaceAfter(' 1');
    }
}
