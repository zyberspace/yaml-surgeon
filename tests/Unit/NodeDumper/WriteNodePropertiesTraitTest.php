<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\CopyFromSourceTrait;
use YamlSurgeon\NodeDumper\WriteNodePropertiesTrait;

/**
 * @internal
 */
#[CoversTrait(WriteNodePropertiesTrait::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(Tag::class)]
#[UsesTrait(CopyFromSourceTrait::class)]
final class WriteNodePropertiesTraitTest extends TestCase
{
    /**
     * @param array{0: string, 1: string} $expectedProperties
     */
    #[DataProvider('provideWriteNodePropertiesCases')]
    public function testWriteNodeProperties(?Anchor $anchor, ?Tag $tag, int $shift, array $expectedProperties): void
    {
        $node = $this->createStub(YamlNode::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('anchor')->setRawValue($node, $anchor);
        $reflection->getProperty('tag')->setRawValue($node, $tag);

        $writer = new class {
            use CopyFromSourceTrait;
            use WriteNodePropertiesTrait;

            /**
             * @param YamlNode<mixed> $node
             *
             * @return array{0: string, 1: string}
             */
            public function write(YamlNode $node, int $shift): array
            {
                return $this->writeNodeProperties($node, $shift);
            }
        };

        $this->assertSame(
            $expectedProperties,
            $writer->write($node, $shift),
            'The properties should be written in the order of their offsets, with the last whitespace returned.',
        );
    }

    /**
     * @return iterable<string, array{
     *     anchor: ?Anchor,
     *     tag: ?Tag,
     *     shift: int,
     *     expectedProperties: array{0: string, 1: string},
     * }>
     */
    public static function provideWriteNodePropertiesCases(): iterable
    {
        yield 'no properties' => ['anchor' => null, 'tag' => null, 'shift' => 0, 'expectedProperties' => ['', '']];

        yield 'anchor' => [
            'anchor' => new Anchor('a')->withWhitespaceAfter("\n"),
            'tag' => null,
            'shift' => 0,
            'expectedProperties' => ['&a', "\n"],
        ];

        yield 'tag' => [
            'anchor' => null,
            'tag' => new Tag('!t'),
            'shift' => 0,
            'expectedProperties' => ['!t', ' '],
        ];

        yield 'anchor written first' => [
            'anchor' => new Anchor('a')->withWhitespaceAfter('  '),
            'tag' => new Tag('!t'),
            'shift' => 0,
            'expectedProperties' => ['&a  !t', ' '],
        ];

        yield 'tag written first' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t')->withWhitespaceAfter('  ')->withIsInFrontOfAnchor(true),
            'shift' => 0,
            'expectedProperties' => ['!t  &a', ' '],
        ];

        yield 'tag in front of an anchor that was removed' => [
            'anchor' => null,
            'tag' => new Tag('!t')->withIsInFrontOfAnchor(true),
            'shift' => 0,
            'expectedProperties' => ['!t', ' '],
        ];

        yield 'second property on the line below, moved right' => [
            'anchor' => new Anchor('a')->withWhitespaceAfter("\n  "),
            'tag' => new Tag('!t')->withWhitespaceAfter("\n"),
            'shift' => 2,
            'expectedProperties' => ["&a\n    !t", "\n"],
        ];
    }
}
