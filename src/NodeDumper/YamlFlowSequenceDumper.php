<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlFlowSequence>
 */
class YamlFlowSequenceDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;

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

        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);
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

        // Comment lines end in a line break, so the padding behind them starts a line
        $padding = $node->closingComment === null
            ? $this->moveIndentation($format->paddingBeforeCloser, $shift)
            : substr($this->moveIndentation("\n".$format->paddingBeforeCloser, $shift), 1);

        if ($node->closingComment !== null) {
            $comment = $format->paddingBeforeClosingComment
                .$this->writeLineComment($node->closingComment, \strlen(array_last(explode("\n", $padding))));

            yield $this->breakLineInFront($comment, $isLineEnded, $canTakeComment, $lineIndent);

            $isLineEnded = false;
        }
        if ($isLineEnded && !str_contains($padding, "\n")) {
            $padding = "\n".str_repeat(' ', $indent);
        }

        yield $padding.']';
    }
}
