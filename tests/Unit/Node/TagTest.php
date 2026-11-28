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
    #[DataProvider('provideValidNameCases')]
    public function testValidName(string $name): void
    {
        $tag = new Tag($name);

        $this->assertSame($name, $tag->name, 'The tag should keep the name it was given.');
    }

    /**
     * @return iterable<string, array{name: string}>
     */
    public static function provideValidNameCases(): iterable
    {
        yield 'the tag of `a: !!str 1`' => [
            'name' => '!!str',
        ];

        yield 'a custom tag' => [
            'name' => '!Foo',
        ];

        yield 'a named handle' => [
            'name' => '!e!Foo',
        ];

        yield 'the non-specific tag' => [
            'name' => '!',
        ];

        yield 'a verbatim tag' => [
            'name' => '!<tag:yaml.org,2002:str>',
        ];

        yield 'a verbatim tag holding a single character' => [
            'name' => '!<x>',
        ];

        yield 'a Symfony PHP tag' => [
            'name' => '!php/const',
        ];

        yield 'the colon spelling of a Symfony PHP tag, which greedy lexing swallows whole' => [
            'name' => '!php/const:App\Foo::BAR',
        ];
    }

    public function testDefaultValues(): void
    {
        $tag = new Tag('!!str');

        $this->assertFalse($tag->isInFrontOfAnchor, 'A new tag should stand behind an anchor.');
    }

    public function testWithNameKeepsEverythingElse(): void
    {
        $tag = new Tag('!!str')->withIsInFrontOfAnchor(true);

        $renamed = $tag->withName('!Foo');

        $this->assertSame('!Foo', $renamed->name, 'The new tag should carry the new name.');
        $this->assertTrue($renamed->isInFrontOfAnchor, 'The place in front of the anchor should survive a rename.');
        $this->assertSame('!!str', $tag->name, 'The tag that was renamed should be left alone.');
    }

    public function testWithIsInFrontOfAnchorKeepsEverythingElse(): void
    {
        $tag = new Tag('!!str');

        $moved = $tag->withIsInFrontOfAnchor(true);

        $this->assertTrue($moved->isInFrontOfAnchor, 'The new tag should stand in front of the anchor.');
        $this->assertSame('!!str', $moved->name, 'The name should survive the move.');
        $this->assertFalse($tag->isInFrontOfAnchor, 'The tag that was moved should be left alone.');
    }

    #[DataProvider('provideInvalidNameCases')]
    public function testInvalidName(string $name, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        new Tag($name);
    }

    /**
     * @return iterable<string, array{name: string, expectedMessage: string}>
     */
    public static function provideInvalidNameCases(): iterable
    {
        yield 'no name at all' => [
            'name' => '',
            'expectedMessage' => 'Tag $name must start with a "!".',
        ];

        yield 'a name written without its indicator' => [
            'name' => 'str',
            'expectedMessage' => 'Tag $name must start with a "!".',
        ];

        yield 'the secondary handle with no suffix behind it' => [
            'name' => '!!',
            'expectedMessage' => 'Tag $name must not end with a "!".',
        ];

        yield 'a named handle with no suffix behind it' => [
            'name' => '!e!',
            'expectedMessage' => 'Tag $name must not end with a "!".',
        ];

        yield 'a name broken by a space' => [
            'name' => '!Foo bar',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a line break' => [
            'name' => "!Foo\nbar",
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a carriage return' => [
            'name' => "!Foo\rbar",
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence opener' => [
            'name' => '!Foo[',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence closer' => [
            'name' => '!Foo]',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping opener' => [
            'name' => '!Foo{',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping closer' => [
            'name' => '!Foo}',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a comma' => [
            'name' => '!Foo,bar',
            'expectedMessage' => 'Tag $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a verbatim tag that is never closed' => [
            'name' => '!<tag:yaml.org,2002:str',
            'expectedMessage' => 'Tag $name of a verbatim tag must be closed with a ">".',
        ];

        yield 'a verbatim tag with no URI in it' => [
            'name' => '!<>',
            'expectedMessage' => 'Tag $name of a verbatim tag must be closed with a ">".',
        ];

        yield 'a verbatim tag opened a second time' => [
            'name' => '!<a<b>',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];

        yield 'a verbatim tag whose URI opens with another "<"' => [
            'name' => '!<<a>',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];

        yield 'a verbatim tag opened again right in front of its closer' => [
            'name' => '!<a<>',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];

        yield 'a verbatim tag closed a second time' => [
            'name' => '!<a>b>',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];

        yield 'a verbatim tag broken by a space' => [
            'name' => '!<a b>',
            'expectedMessage' => 'Tag $name of a verbatim tag must not contain whitespace, "<" or ">".',
        ];
    }

    public function testWithNameGuardsTheNewName(): void
    {
        $tag = new Tag('!!str');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Tag $name must not contain whitespace or any of "[]{},".');

        $tag->withName('!Foo bar');
    }

    #[DataProvider('provideResolvedNameCases')]
    public function testResolvedName(string $name, string $expectedResolvedName): void
    {
        $tag = new Tag($name);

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
