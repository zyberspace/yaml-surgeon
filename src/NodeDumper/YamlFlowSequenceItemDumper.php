<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlFlowSequenceItem>
 */
class YamlFlowSequenceItemDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;
    use WriteNodePropertiesTrait;

    public function willDump(): string
    {
        return YamlFlowSequenceItem::class;
    }

    /**
     * @param YamlFlowSequenceItem $node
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
            throw new DumperException('YamlFlowSequenceItemDumper requires the node dumper collection to be set.');
        }

        $value = $node->value;
        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);
        $format = $node->format;
        $line = str_repeat(' ', $column);

        [$properties, $whitespace] = $this->writeNodeProperties($value, $shift);

        // The comment lines of the value stand in front of the entry or behind its properties, unless the copy of the
        // value writes them
        $valueLineComment = $value->lineComment;
        if (
            $valueLineComment !== null
            && !$options->forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && $this->isLineCommentInSource($value)
        ) {
            $valueLineComment = null;
        }
        $valueCommentBehindProperties = $format->isValueCommentBehindProperties && $properties !== ''
            ? $valueLineComment
            : null;
        if ($valueCommentBehindProperties !== null) {
            $valueLineComment = null;
        }

        // Comment lines end in a line break, so the whitespace behind them starts a line
        $whitespaceBelowComment = substr($this->moveIndentation("\n".$format->whitespaceBefore, $shift), 1);
        $lineComments = '';
        foreach ([$node->lineComment, $valueLineComment] as $lineComment) {
            if ($lineComment !== null) {
                $lineComments .= $this->writeLineComment(
                    $lineComment,
                    \strlen(array_last(explode("\n", $whitespaceBelowComment))),
                );
            }
        }

        $whitespaceBefore = $this->moveIndentation($format->whitespaceBefore, $shift);
        if ($lineComments !== '') {
            $whitespaceBefore = $format->whitespaceBeforeLineComment.$lineComments.$whitespaceBelowComment;
        }

        yield $whitespaceBefore;

        $line = array_last(explode("\n", $line.$whitespaceBefore));

        // A copied value from the line below its properties stays there. A regenerated one takes the whitespace on
        // record, or moves onto the line of its properties. Comment lines behind the properties continue the line of
        // the properties or start below it, and the value below them takes the step of the sequence when no whitespace
        // is on record. An item outside a sequence gets the default step.
        $startsLine = str_contains($whitespace, "\n")
            && !$options->forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null;
        $whitespaceBeforeValue = $format->whitespaceBeforeValue === ''
            ? str_repeat(' ', $indent + ($node->parent->format->indentation ?? 2))
            : substr($this->moveIndentation("\n".$format->whitespaceBeforeValue, $shift), 1);
        if ($valueCommentBehindProperties !== null) {
            $inFront = match (true) {
                str_contains($whitespace, "\n") => rtrim($whitespace, ' '),
                default => $whitespace === '' ? ' ' : $whitespace,
            };
            $whitespace = $inFront.$this->writeLineComment(
                $valueCommentBehindProperties,
                \strlen(array_last(explode("\n", $whitespaceBeforeValue))),
            ).$whitespaceBeforeValue;
        } elseif (!$startsLine && str_contains($whitespace, "\n")) {
            $whitespace = $format->whitespaceBeforeValue === '' ? ' ' : rtrim($whitespace, ' ').$whitespaceBeforeValue;
        }
        if ($properties !== '') {
            yield $properties.$whitespace;

            $line = array_last(explode("\n", $line.$properties.$whitespace));
        }

        // A value copied from a block collection ends in the line break of its line, which would move the comma or the
        // closer to the next line
        $lastChunk = null;
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        $valueColumn = $startsLine ? 0 : \strlen($line);
        foreach (
            $valueDumper->dump($value, $options, $indent, $valueColumn) as $chunk
        ) {
            if ($lastChunk !== null) {
                yield $lastChunk;

                $line = array_last(explode("\n", $line.$lastChunk));
            }

            $lastChunk = $chunk;
        }

        $lastChunk = rtrim($lastChunk ?? '', "\r\n");

        yield $lastChunk;

        $line = array_last(explode("\n", $line.$lastChunk));

        $endsInComment = $this->endsInComment($node, $options->forceRecreate);
        if ($endsInComment && !$this->isTrailingCommentCopied($value, $options->forceRecreate)) {
            /** @var TrailingComment $trailingComment */
            $trailingComment = $value->trailingComment;

            yield $this->writeTrailingComment($trailingComment, \strlen($line));
        }

        $whitespaceAfter = $this->moveIndentation($format->whitespaceAfter, $shift);

        // The single pair of `[a: b]` can end in a comment too, which its mapping writes
        $endsInComment = $endsInComment || (
            $value instanceof YamlFlowMapping
            && !$value->format->hasBraces
            && array_any($value->data, static fn ($entry): bool => $entry->value->trailingComment !== null)
        );
        if ($endsInComment && !str_contains($whitespaceAfter, "\n")) {
            $whitespaceAfter = "\n".str_repeat(' ', $indent);
        }

        yield $whitespaceAfter;
    }
}
