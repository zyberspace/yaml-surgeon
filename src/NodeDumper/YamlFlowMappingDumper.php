<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlFlowMapping>
 */
class YamlFlowMappingDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;

    public function willDump(): string
    {
        return YamlFlowMapping::class;
    }

    /**
     * @param YamlFlowMapping $node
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
            throw new DumperException('YamlFlowMappingDumper requires the node dumper collection to be set.');
        }

        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);
        $line = str_repeat(' ', $column);

        // The single pair of `[a: b]` has no braces of its own, and so no comma or padding either
        $format = $node->format;
        $lineIndent = $indent + $format->indentation;
        if ($format->hasBraces) {
            yield '{';

            $line .= '{';
        }

        // A comment ends its line. A comment line behind a comma or a value would be read as the comment of the entry
        // in front, so it starts on a new line unless that entry already ends in a comment.
        $isLineEnded = false;
        $canTakeComment = true;
        $lastIndex = array_key_last($node->data);
        foreach ($node->data as $index => $entry) {
            // Behind a comment, the pair starts the next line at the indentation, unless it starts with a line break
            $isFirstChunk = true;
            $entryColumn = $isLineEnded ? $lineIndent : \strlen($line);
            $entryDumper = $this->nodeDumpers->getDumper($entry::class);
            $entryChunks = $entryDumper->dump(
                $entry,
                $options,
                $indent,
                $entryColumn,
            );
            foreach ($entryChunks as $chunk) {
                if ($isFirstChunk && $chunk !== '') {
                    $chunk = $this->breakLineInFront($chunk, $isLineEnded, $canTakeComment, $lineIndent);
                    $isFirstChunk = false;
                }

                yield $chunk;

                $line = array_last(explode("\n", $line.$chunk));
            }

            $endsInComment = $this->endsInComment($entry, $options->forceRecreate);
            if ($index !== $lastIndex || $format->hasTrailingComma) {
                yield ',';

                $line .= ',';
            }

            // The comment behind the comma describes the pair in front of it
            $isLineEnded = $entry->value->trailingComment !== null && !$endsInComment;
            if ($isLineEnded) {
                /** @var TrailingComment $trailingComment */
                $trailingComment = $entry->value->trailingComment;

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

        if ($format->hasBraces) {
            if ($isLineEnded && !str_contains($padding, "\n")) {
                $padding = "\n".str_repeat(' ', $indent);
            }

            yield $padding.'}';
        }
    }
}
