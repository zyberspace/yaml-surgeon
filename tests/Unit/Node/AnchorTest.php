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
    #[DataProvider('provideValidNameCases')]
    public function testValidName(string $name): void
    {
        $anchor = new Anchor($name);

        $this->assertSame($name, $anchor->name, 'The anchor should keep the name it was given.');
    }

    /**
     * @return iterable<string, array{name: string}>
     */
    public static function provideValidNameCases(): iterable
    {
        yield 'the anchor of `a: &base 1`' => [
            'name' => 'base',
        ];

        yield 'a name spelled with everything but the flow indicators' => [
            'name' => 'base-1.2_x:*&!',
        ];
    }

    public function testWithNameReturnsARenamedCopy(): void
    {
        $anchor = new Anchor('base');

        $renamed = $anchor->withName('other');

        $this->assertSame('other', $renamed->name, 'The new anchor should carry the new name.');
        $this->assertSame('base', $anchor->name, 'The anchor that was renamed should be left alone.');
    }

    #[DataProvider('provideInvalidNameCases')]
    public function testInvalidName(string $name, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        new Anchor($name);
    }

    /**
     * @return iterable<string, array{name: string, expectedMessage: string}>
     */
    public static function provideInvalidNameCases(): iterable
    {
        yield 'no name at all' => [
            'name' => '',
            'expectedMessage' => 'Anchor $name must not be empty.',
        ];

        yield 'a name broken by a space' => [
            'name' => 'base other',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a line break' => [
            'name' => "base\nother",
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a carriage return' => [
            'name' => "base\rother",
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence opener' => [
            'name' => 'base[',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence closer' => [
            'name' => 'base]',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping opener' => [
            'name' => 'base{',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping closer' => [
            'name' => 'base}',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a comma' => [
            'name' => 'base,other',
            'expectedMessage' => 'Anchor $name must not contain whitespace or any of "[]{},".',
        ];
    }

    public function testWithNameGuardsTheNewName(): void
    {
        $anchor = new Anchor('base');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Anchor $name must not contain whitespace or any of "[]{},".');

        $anchor->withName('base other');
    }
}
