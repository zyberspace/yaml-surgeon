<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\NodeDumper\WriteNodePropertiesTrait;

/**
 * @internal
 */
#[CoversTrait(WriteNodePropertiesTrait::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(Tag::class)]
final class WriteNodePropertiesTraitTest extends TestCase
{
    #[DataProvider('provideWriteNodePropertiesCases')]
    public function testWriteNodeProperties(
        ?Anchor $anchor,
        ?Tag $tag,
        string $gapBetween,
        string $expectedProperties,
    ): void {
        $writer = new class {
            use WriteNodePropertiesTrait;

            public function write(?Anchor $anchor, ?Tag $tag, string $gapBetween): string
            {
                return $this->writeNodeProperties($anchor, $tag, $gapBetween);
            }
        };

        $this->assertSame(
            $expectedProperties,
            $writer->write($anchor, $tag, $gapBetween),
            'The properties should be written in the order they were written in, with the gap between them.',
        );
    }

    /**
     * @return iterable<string, array{
     *     anchor: ?Anchor,
     *     tag: ?Tag,
     *     gapBetween: string,
     *     expectedProperties: string,
     * }>
     */
    public static function provideWriteNodePropertiesCases(): iterable
    {
        yield 'no properties' => [
            'anchor' => null,
            'tag' => null,
            'gapBetween' => ' ',
            'expectedProperties' => '',
        ];

        yield 'anchor' => [
            'anchor' => new Anchor('a'),
            'tag' => null,
            'gapBetween' => ' ',
            'expectedProperties' => '&a',
        ];

        yield 'tag' => [
            'anchor' => null,
            'tag' => new Tag('!t'),
            'gapBetween' => ' ',
            'expectedProperties' => '!t',
        ];

        yield 'anchor written first' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t'),
            'gapBetween' => '  ',
            'expectedProperties' => '&a  !t',
        ];

        yield 'tag written first' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t')->withIsInFrontOfAnchor(true),
            'gapBetween' => "\n  ",
            'expectedProperties' => "!t\n  &a",
        ];

        yield 'tag in front of an anchor that was removed' => [
            'anchor' => null,
            'tag' => new Tag('!t')->withIsInFrontOfAnchor(true),
            'gapBetween' => ' ',
            'expectedProperties' => '!t',
        ];
    }
}
