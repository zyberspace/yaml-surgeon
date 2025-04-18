<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\BlockParser;

use PHPUnit\Framework\TestCase;
use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\YamlDataHolder;

/**
 * @internal
 */
final class BlockParserTest extends TestCase
{
    public function testParseBlocksCreatesCorrectBlockObjects(): void
    {
        $blocksContent = array_map(static fn (string $block) => $block."\n", explode(
            "\n",
            <<<'YAML'
                foo: bar
                fuz: baz
                deep:
                  dup: 1
                nothing: 2
                YAML,
        ));

        // Mock YamlDataHolder
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->never())->method('seekAndRead');
        $yaml->expects($this->once())->method('seek')->with(0);
        $yaml->expects($this->never())->method('read');
        $yaml->expects($this->exactly(\count($blocksContent) + 1))->method('readLine')
            // Last call has to return false to represent the end of stream
            ->willReturnOnConsecutiveCalls(...[...$blocksContent, false])
        ;

        // Start parsing
        $parser = new BlockParser();
        $blocks = $parser->parseBlocks($yaml);

        $this->assertCount(4, $blocks, 'Block parser shoudl return exactly 4 blocks');

        $blockContent = 'foo: bar\n';
        $this->assertSame(0, $blocks[0]->start, $this->createMessage(1, $blockContent, 'Start', 0));
        $this->assertSame(9, $blocks[0]->length, $this->createMessage(1, $blockContent, 'Length', 9));
        $this->assertSame(0, $blocks[0]->indention, $this->createMessage(1, $blockContent, 'Indention', 0));

        $blockContent = 'fuz: baz\n';
        $this->assertSame(9, $blocks[1]->start, $this->createMessage(2, $blockContent, 'Start', 9));
        $this->assertSame(9, $blocks[1]->length, $this->createMessage(2, $blockContent, 'Length', 9));
        $this->assertSame(0, $blocks[1]->indention, $this->createMessage(2, $blockContent, 'Indention', 0));

        $blockContent = 'deep:\n  dup: 1\n';
        $this->assertSame(18, $blocks[2]->start, $this->createMessage(3, $blockContent, 'Start', 18));
        $this->assertSame(15, $blocks[2]->length, $this->createMessage(3, $blockContent, 'Length', 15));
        $this->assertSame(0, $blocks[2]->indention, $this->createMessage(3, $blockContent, 'Indention', 0));

        $blockContent = 'nothing: 2\n';
        $this->assertSame(33, $blocks[3]->start, $this->createMessage(4, $blockContent, 'Start', 33));
        $this->assertSame(11, $blocks[3]->length, $this->createMessage(4, $blockContent, 'Length', 11));
        $this->assertSame(0, $blocks[3]->indention, $this->createMessage(4, $blockContent, 'Indention', 0));
    }

    private function createMessage(int $blockNumber, string $blockContent, string $type, int $expected): string
    {
        return \sprintf(
            'Block %s (%s): %s should be %s',
            $blockNumber,
            $blockContent,
            $type,
            $expected
        );
    }
}
