<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlFlowSequence>
 */
class YamlFlowSequenceDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;
    use WriteGapTrait;

    public function willDump(): string
    {
        return YamlFlowSequence::class;
    }

    /**
     * @param YamlFlowSequence $node
     */
    public function dump(
        YamlNode $node,
        DumpOptions $options,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$options->forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlFlowSequenceDumper requires the node dumper collection to be set.');
        }

        $format = $node->format;
        $lineIndent = $indent + $format->indentation;
        $line = str_repeat(' ', $column);

        yield '[';

        $line .= '[';

        // A comment ends its line. A comment line behind a comma or a value would be read as the comment of the entry
        // in front, so it starts on a new line unless that entry already ends in a comment.
        $isLineEnded = false;
        $canTakeComment = true;
        $lastIndex = array_key_last($node->data);
        foreach ($node->data as $index => $item) {
            // Behind a comment, the item starts the next line at the indentation, unless it starts with a line break
            $isFirstChunk = true;
            $itemColumn = $isLineEnded ? $lineIndent : \strlen($line);
            $itemDumper = $this->nodeDumpers->getDumper($item::class);
            foreach (
                $itemDumper->dump($item, $options, $indent, $itemColumn) as $chunk
            ) {
                if ($isFirstChunk && $chunk !== '') {
                    $chunk = $this->breakLineInFront($chunk, $isLineEnded, $canTakeComment, $lineIndent);
                    $isFirstChunk = false;
                }

                yield $chunk;

                $line = array_last(explode("\n", $line.$chunk));
            }

            // An empty item writes nothing, so the comma behind it starts the next line
            if ($isFirstChunk && $isLineEnded) {
                $line = str_repeat(' ', $lineIndent);

                yield "\n".$line;
            }

            $endsInComment = $this->endsInComment($item, $options->forceRecreate);
            if ($index !== $lastIndex || $format->hasTrailingComma) {
                yield ',';

                $line .= ',';
            }

            // The comment behind the comma describes the item in front of it
            $isLineEnded = $item->value->trailingComment !== null && !$endsInComment;
            if ($isLineEnded) {
                /** @var TrailingComment $trailingComment */
                $trailingComment = $item->value->trailingComment;

                yield $this->writeTrailingComment($trailingComment, \strlen($line));
            }

            $canTakeComment = $endsInComment;
        }

        // The gap in front of the closer counts from the holder of the sequence. A closing comment ends in a line
        // break, which counts toward the gap behind it, so the closer starts a line below it.
        $lastItem = array_last($node->data);
        $isLastLineEnded = $isLineEnded || (
            $lastItem !== null
            && !$format->hasTrailingComma
            && (
                $this->endsInComment($lastItem, $options->forceRecreate)
                || (
                    $lastItem->value instanceof YamlFlowMapping
                    && !$lastItem->value->format->hasBraces
                    && array_first($lastItem->value->data)?->value->trailingComment !== null
                )
            )
        );
        $closerIndentation = str_repeat(' ', max(0, $indent + ($format->spacesBeforeCloser ?? 0)));
        // The line break that ends the comment of an empty entry counts toward the gap in front of a closing comment.
        // A closing comment stands behind the opener or the last comma only where it can't be read as the comment of
        // an entry.
        if ($node->closingComment !== null) {
            yield str_repeat("\n", match (true) {
                $line === '' => max(0, $format->lineBreaksBeforeClosingComment - 1),
                $isLineEnded || !$canTakeComment => max(1, $format->lineBreaksBeforeClosingComment),
                default => $format->lineBreaksBeforeClosingComment,
            }).$this->writeLineComment($node->closingComment, \strlen($closerIndentation));

            yield str_repeat("\n", max(0, $format->lineBreaksBeforeCloser - 1)).$closerIndentation.']';

            return;
        }

        yield match (true) {
            $line === '' => str_repeat("\n", max(0, $format->lineBreaksBeforeCloser - 1)).$closerIndentation,
            $isLastLineEnded && $format->lineBreaksBeforeCloser === 0 => "\n".str_repeat(' ', $indent),
            default => $this->writeGap(
                lineBreaks: $format->lineBreaksBeforeCloser,
                spaces: $format->spacesBeforeCloser,
                sameLineSpaces: 0,
                minimumSpaces: 0,
                baseColumn: $indent,
                newLineSpaces: 0,
            ),
        }.']';
    }
}
