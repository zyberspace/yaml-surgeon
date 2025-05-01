<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

class BlockParser
{
    /**
     * Splits the provided YAML into separate blocks based on their indentation.
     *
     *     foo: bar
     *     fuz: baz
     *     deep:
     *       dup: 1
     *     nothing: 2
     *
     * would result in
     *
     *     [
     *       new Block(start: 0, length: 9, indent: 0),   // "foo: bar\n"
     *       new Block(start: 9, length: 9, indent: 0),   // "fuz: baz\n"
     *       new Block(start: 18, length: 15, indent: 0), // "deep:\n  dup: 1\n"
     *       new Block(start: 33, length: 11, indent: 0), // "nothing: 2\n"
     *     ]
     *
     * Note that empty lines, lines with only whitespace and comment lines are ignored when checking the indentation,
     * but are still included as part of the next block.
     */
    public function parseBlocks(YamlReference $yamlReference): BlockCollection
    {
        // Get private values of YamlReference so we can parse the yaml data. The values are private because the user
        // should use the provided API to access the data instead.
        $yamlReferenceReflection = new \ReflectionClass($yamlReference);

        /** @var YamlDataHolder $yaml */
        $yaml = $yamlReferenceReflection->getProperty('yaml')->getValue($yamlReference);

        /** @var int $start */
        $start = $yamlReferenceReflection->getProperty('start')->getValue($yamlReference);

        /** @var null|int $length */
        $length = $yamlReferenceReflection->getProperty('length')->getValue($yamlReference);

        $blocks = new BlockCollection();
        $currentBlock = null;
        $position = $start;
        $end = $length !== null ? $start + $length - 1 : null;
        $emptyLinesForNextBlockStart = null;
        $emptyLinesForNextBlockLength = 0;
        $yaml->seek($position);
        while (($end === null || $position <= $end) && ($line = $yaml->readLine()) !== false) {
            $lineStart = $position;
            $lineLength = \strlen($line);
            $position += $lineLength;

            // Find line indentation
            $lineIndent = 0;
            for ($i = 0; $i < $lineLength; $i++) {
                if ($line[$i] === ' ') {
                    $lineIndent++;
                } else {
                    break;
                }
            }

            // Empty lines, lines with only whitespace and comment lines are allowed to have a different indentation.
            // Save them so they can be assigned to the next block.
            $isEmptyLine = trim($line) === '';
            $isCommentOnlyLine = true;
            if (!$isEmptyLine) {
                for ($i = $lineIndent; $i < $lineLength; $i++) {
                    if ($line[$i] !== ' ' && $line[$i] !== '#') {
                        $isCommentOnlyLine = false;

                        break;
                    }

                    if ($line[$i] === '#') {
                        break;
                    }
                }
            }
            if ($isEmptyLine || $isCommentOnlyLine) {
                $emptyLinesForNextBlockStart ??= $lineStart;
                $emptyLinesForNextBlockLength += $lineLength;

                continue;
            }

            // Add to current block if current line is still in the same block (bigger indent means same block in
            // yaml).
            // If previous lines were empty, also add them to the block as we are still in the same block.
            // TODO: Allow same indent if in JSON block until end of block (`{` or `[`)
            if ($currentBlock !== null && $lineIndent > $currentBlock->indent) {
                $currentBlock->length += $emptyLinesForNextBlockLength + $lineLength;
                $emptyLinesForNextBlockStart = null;
                $emptyLinesForNextBlockLength = 0;

                continue;
            }

            // Else start a new block
            $currentBlock?->lock();
            $currentBlock = new Block(
                $yaml,
                start: $emptyLinesForNextBlockStart ?? $lineStart,
                length: $emptyLinesForNextBlockLength + $lineLength,
                indent: $lineIndent,
            );
            $emptyLinesForNextBlockStart = null;
            $emptyLinesForNextBlockLength = 0;
            $blocks->add($currentBlock);
        }

        return $blocks;
    }
}
