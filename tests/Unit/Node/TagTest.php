<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Tag;

/**
 * @internal
 */
#[CoversClass(Tag::class)]
final class TagTest extends TestCase
{
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(string $name, string $whitespaceAfter): void
    {
        $tag = new Tag(name: $name, whitespaceAfter: $whitespaceAfter, start: 10);

        $this->assertSame($name, $tag->name, 'The tag should keep the name it was constructed with.');
        $this->assertSame(
            $whitespaceAfter,
            $tag->whitespaceAfter,
            'The tag should keep the whitespace behind it that it was constructed with.',
        );
        $this->assertSame(10, $tag->start, 'The tag should keep the offset it was constructed with.');
    }

    /**
     * @return iterable<string, array{name: string, whitespaceAfter: string}>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the tag of `a: !!str 1`' => [
            'name' => '!!str',
            'whitespaceAfter' => ' ',
        ];

        yield 'a custom tag' => [
            'name' => '!Foo',
            'whitespaceAfter' => ' ',
        ];

        yield 'a named handle' => [
            'name' => '!e!Foo',
            'whitespaceAfter' => ' ',
        ];

        yield 'the non-specific tag' => [
            'name' => '!',
            'whitespaceAfter' => ' ',
        ];

        yield 'a verbatim tag' => [
            'name' => '!<tag:yaml.org,2002:str>',
            'whitespaceAfter' => ' ',
        ];

        yield 'a verbatim tag holding a single character' => [
            'name' => '!<x>',
            'whitespaceAfter' => ' ',
        ];

        yield 'a Symfony PHP tag' => [
            'name' => '!php/const',
            'whitespaceAfter' => ' ',
        ];

        yield 'the colon spelling of a Symfony PHP tag, which greedy lexing swallows whole' => [
            'name' => '!php/const:App\Foo::BAR',
            'whitespaceAfter' => '',
        ];

        yield 'the tag of `a: !Foo` with a mapping below it' => [
            'name' => '!Foo',
            'whitespaceAfter' => "\n  ",
        ];

        yield 'the tag of `a: !Foo` with nothing behind it' => [
            'name' => '!Foo',
            'whitespaceAfter' => '',
        ];
    }

    public function testDefaultValues(): void
    {
        $tag = new Tag(name: '!!str');

        $this->assertSame(' ', $tag->whitespaceAfter, 'A new tag should have one space behind it.');
        $this->assertSame(0, $tag->start, 'A tag that was not read out of a document starts at zero.');
    }

    public function testWithNameKeepsEverythingElse(): void
    {
        $tag = new Tag(name: '!!str', start: 10);

        $renamed = $tag->withName('!Foo');

        $this->assertSame('!Foo', $renamed->name, 'The new tag should carry the new name.');
        $this->assertSame(' ', $renamed->whitespaceAfter, 'The whitespace behind the tag should survive a rename.');
        $this->assertSame(10, $renamed->start, 'The offset should survive a rename.');
        $this->assertSame('!!str', $tag->name, 'The tag that was renamed should be left alone.');
    }

    public function testWithWhitespaceAfterKeepsEverythingElse(): void
    {
        $tag = new Tag(name: '!!str', start: 10);

        $respaced = $tag->withWhitespaceAfter("\n  ");

        $this->assertSame("\n  ", $respaced->whitespaceAfter, 'The new tag should carry the new whitespace.');
        $this->assertSame('!!str', $respaced->name, 'The name should survive a respacing.');
        $this->assertSame(10, $respaced->start, 'The offset should survive a respacing.');
        $this->assertSame(' ', $tag->whitespaceAfter, 'The tag that was respaced should be left alone.');
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(string $name, string $whitespaceAfter, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new Tag(name: $name, whitespaceAfter: $whitespaceAfter);
    }

    /**
     * @return iterable<string, array{name: string, whitespaceAfter: string, expectedMessage: string}>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'no name at all' => [
            'name' => '',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must start with a "!".',
        ];

        yield 'a name written without its indicator' => [
            'name' => 'str',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must start with a "!".',
        ];

        yield 'the secondary handle with no suffix behind it' => [
            'name' => '!!',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not end with a "!".',
        ];

        yield 'a named handle with no suffix behind it' => [
            'name' => '!e!',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not end with a "!".',
        ];

        yield 'a name broken by a space' => [
            'name' => '!Foo bar',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a line break' => [
            'name' => "!Foo\nbar",
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a carriage return' => [
            'name' => "!Foo\rbar",
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence opener' => [
            'name' => '!Foo[',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence closer' => [
            'name' => '!Foo]',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping opener' => [
            'name' => '!Foo{',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping closer' => [
            'name' => '!Foo}',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a comma' => [
            'name' => '!Foo,bar',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a verbatim tag that is never closed' => [
            'name' => '!<tag:yaml.org,2002:str',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name of a verbatim tag must be closed with a ">".',
        ];

        yield 'a verbatim tag with no URI in it' => [
            'name' => '!<>',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name of a verbatim tag must be closed with a ">".',
        ];

        yield 'a verbatim tag opened a second time' => [
            'name' => '!<a<b>',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];

        yield 'a verbatim tag whose URI opens with another "<"' => [
            'name' => '!<<a>',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];

        yield 'a verbatim tag opened again right in front of its closer' => [
            'name' => '!<a<>',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];

        yield 'a verbatim tag closed a second time' => [
            'name' => '!<a>b>',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];

        yield 'a verbatim tag broken by a space' => [
            'name' => '!<a b>',
            'whitespaceAfter' => ' ',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];

        yield 'the node behind the tag' => [
            'name' => '!!str',
            'whitespaceAfter' => ' 1',
            'expectedMessage' => 'Tag $whitespaceAfter must be whitespace only.',
        ];
    }

    public function testWithNameGuardsTheNewName(): void
    {
        $tag = new Tag(name: '!!str', start: 10);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Tag $name must not contain whitespace or any of "[]{},".');

        $tag->withName('!Foo bar');
    }

    public function testWithWhitespaceAfterGuardsTheNewWhitespace(): void
    {
        $tag = new Tag(name: '!!str', start: 10);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Tag $whitespaceAfter must be whitespace only.');

        $tag->withWhitespaceAfter(' 1');
    }

    #[DataProvider('provideResolvedNameCases')]
    public function testResolvedName(string $name, string $expectedResolvedName): void
    {
        $tag = new Tag(name: $name, start: 10);

        $this->assertSame(
            $expectedResolvedName,
            $tag->resolvedName(),
            'A tag is looked up under the shorthand it names.',
        );
        $this->assertSame($name, $tag->name, 'Resolving a name must not change the one that was written.');
    }

    /**
     * @return iterable<string, array{name: string, expectedResolvedName: string}>
     */
    public static function provideResolvedNameCases(): iterable
    {
        yield 'a shorthand is its own name' => [
            'name' => '!!str',
            'expectedResolvedName' => '!!str',
        ];

        yield 'so is a custom tag' => [
            'name' => '!Foo',
            'expectedResolvedName' => '!Foo',
        ];

        yield 'and a named handle' => [
            'name' => '!e!Foo',
            'expectedResolvedName' => '!e!Foo',
        ];

        yield 'and the non-specific tag' => [
            'name' => '!',
            'expectedResolvedName' => '!',
        ];

        yield 'the secondary handle spelled out' => [
            'name' => '!<tag:yaml.org,2002:str>',
            'expectedResolvedName' => '!!str',
        ];

        yield 'the secondary handle over a collection' => [
            'name' => '!<tag:yaml.org,2002:seq>',
            'expectedResolvedName' => '!!seq',
        ];

        yield 'the primary handle spelled out' => [
            'name' => '!<!Foo>',
            'expectedResolvedName' => '!Foo',
        ];

        yield 'a URI outside the two handles names a tag of its own' => [
            'name' => '!<http://example.com/x>',
            'expectedResolvedName' => '!<http://example.com/x>',
        ];

        yield 'and so does a URI that is no URI at all' => [
            'name' => '!<x>',
            'expectedResolvedName' => '!<x>',
        ];
    }
}
