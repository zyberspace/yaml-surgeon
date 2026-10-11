<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;

/**
 * @template-implements NodeDumperInterface<YamlSequenceItem>
 */
class YamlSequenceItemDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;
    use WriteNodePropertiesTrait;

    public function willDump(): string
    {
        return YamlSequenceItem::class;
    }

    /**
     * @param YamlSequenceItem $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlSequenceItemDumper requires the node dumper collection to be set.');
        }

        $value = $node->value;
        $format = $node->format;
        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);
        $isValueCopied = !$forceRecreate && !$value->wasChanged && $value->yaml !== null;
        $isBlockCollection = ($value instanceof YamlMapping || $value instanceof YamlSequence) && $value->data !== [];

        // The value's comment lines stand in front of the indicator or behind it, unless the copied value writes them
        $valueLineComment = $value->lineComment;
        if ($valueLineComment !== null && $isValueCopied && $this->isLineCommentInSource($value)) {
            $valueLineComment = null;
        }
        $valueCommentBehindIndicator = $format->isValueCommentBehindIndicator && !$isBlockCollection
            ? $valueLineComment
            : null;
        if ($valueCommentBehindIndicator !== null) {
            $valueLineComment = null;
        }

        // Behind another "-", the blank lines and the comment lines move the item to the line below that indicator
        if (
            $column !== 0
            && ($format->blankLinesBefore !== '' || $node->lineComment !== null || $valueLineComment !== null)
        ) {
            yield $lineBreak->value;

            $column = 0;
        }

        if ($format->blankLinesBefore !== '') {
            yield $format->blankLinesBefore;
        }

        foreach ([$node->lineComment, $valueLineComment] as $lineComment) {
            if ($lineComment !== null) {
                yield $this->writeLineComment($lineComment, $shift, $lineBreak);
            }
        }

        $line = str_repeat(' ', $indent).'-';

        yield $column !== 0 ? '-' : $line;

        // A collection or any other value from a line below the indicator stays there. A copy writes its own
        // indentation, at the distance it had to its key or "-". A document's root node has no such distance, so a
        // copy of it moves behind the indicator.
        [$properties, $whitespace] = $this->writeNodeProperties($value, $shift);
        $isLineBelowIndicator = str_contains($format->whitespaceAfterIndicator, "\n");
        $isCopiedFromBelow = !$forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && (
                $value->originalParent instanceof YamlMappingKeyValuePair
                || $value->originalParent instanceof YamlSequenceItem
            )
            && $this->isAtLineStart($value->yaml);
        $startsLine = ($isBlockCollection && $value->yaml !== null && $this->isAtLineStart($value->yaml))
            || ($isCopiedFromBelow && ($properties !== '' || $isLineBelowIndicator));
        $whitespaceAfterIndicator = match (true) {
            $isLineBelowIndicator && ($properties !== '' || !$isValueCopied) => $this->moveIndentation(
                $format->whitespaceAfterIndicator,
                $shift,
            ),
            $format->whitespaceAfterIndicator === '', $isLineBelowIndicator => ' ',
            default => $format->whitespaceAfterIndicator,
        };

        // A comment behind the indicator ends the line. A block collection holds the comment behind the indicator, so
        // the item writes it, and the collection starts on the next line. The comment stands behind properties on the
        // indicator's line, and in front of properties on a line below.
        $indicatorLineComments = array_filter([
            $node->trailingComment,
            $isBlockCollection ? $value->trailingComment : null,
        ]);
        $isLineEnded = false;
        if ($indicatorLineComments !== [] && ($properties === '' || $isLineBelowIndicator)) {
            foreach ($indicatorLineComments as $trailingComment) {
                yield $this->writeTrailingComment($trailingComment, \strlen($line), $lineBreak);
            }

            $isLineEnded = true;
            $startsLine = $startsLine || $isBlockCollection;
        }

        if ($properties !== '') {
            $properties = $whitespaceAfterIndicator.$properties;

            yield $properties;

            $line = array_last(explode("\n", $line.$properties));
            $isLineEnded = false;

            if ($indicatorLineComments !== [] && !$isLineBelowIndicator) {
                foreach ($indicatorLineComments as $trailingComment) {
                    yield $this->writeTrailingComment($trailingComment, \strlen($line), $lineBreak);
                }

                $isLineEnded = true;
                $startsLine = $startsLine || $isBlockCollection;
            }
        }

        // A scalar below a comment takes the step of the sequence around the item. A sequence in the column of its
        // key has no step, but the scalar has to stand right of the "-". An item outside a sequence gets the default.
        $parentStep = max(1, $node->parent->format->indentation ?? 2);
        $lineBreakAndIndent = $lineBreak->value.str_repeat(' ', $indent + $parentStep);

        // The comment lines of the value continue the line of its properties, or start below the indicator or below
        // the properties
        if ($valueCommentBehindIndicator !== null) {
            $inFront = match (true) {
                $properties === '' => str_contains($format->whitespaceAfterIndicator, "\n")
                    ? rtrim($format->whitespaceAfterIndicator, ' ')
                    : $lineBreak->value,
                str_contains($whitespace, "\n") => rtrim($whitespace, ' '),
                default => $whitespace === '' ? ' ' : $whitespace,
            };
            $written = $inFront.$this->writeLineComment($valueCommentBehindIndicator, $shift, $lineBreak);

            yield $written;

            $line = '';
        }

        // A line break behind the properties stays where the value starts on the next line, or where the format records
        // the whitespace in front of the value
        $isBelowProperties = $properties !== '' && str_contains($whitespace, "\n");
        $valueIndent = $indent;
        $separator = match (true) {
            $valueCommentBehindIndicator !== null => $format->whitespaceBeforeValue === ''
                ? substr($lineBreakAndIndent, \strlen($lineBreak->value))
                : substr($this->moveIndentation("\n".$format->whitespaceBeforeValue, $shift), 1),
            $isLineEnded && !$startsLine => $isLineBelowIndicator
                ? $whitespaceAfterIndicator
                : $lineBreakAndIndent,
            $isLineEnded => $lineBreak->value,
            $properties === '' => $startsLine ? $lineBreak->value : $whitespaceAfterIndicator,
            $startsLine => $isBelowProperties ? $whitespace : $lineBreak->value,
            $isBelowProperties && $format->whitespaceBeforeValue !== '' => rtrim($whitespace, ' ')
                .substr($this->moveIndentation("\n".$format->whitespaceBeforeValue, $shift), 1),
            default => $isBelowProperties ? ' ' : $whitespace,
        };
        if ($isBlockCollection) {
            $step = $value->format->indentation;

            // A sequence below a key may sit at the key's own column, which is no step below a "-". On the
            // indicator's line, a collection starts at its step or one space behind its properties, whichever is
            // further right.
            $valueIndent = $indent + ($startsLine ? max(1, $step) : max($step, \strlen($properties) + 2));
            if (!$startsLine) {
                $separator = str_repeat(' ', $valueIndent - $indent - 1 - \strlen($properties));
            }
        }

        $valueColumn = $startsLine ? 0 : \strlen(array_last(explode("\n", $line.$separator)));

        // An empty value writes nothing, so it gets no separator either
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        foreach ($valueDumper->dump($value, $forceRecreate, $lineBreak, $valueIndent, $valueColumn) as $chunk) {
            if ($chunk !== '') {
                // A value that moves to the line below leaves no space behind the indicator
                $written = (str_starts_with($chunk, $lineBreak->value) ? rtrim($separator, ' ') : $separator).$chunk;

                yield $written;

                $line = array_last(explode("\n", $line.$written));
                $separator = '';
            }
        }

        // A copied value writes its own trailing comment, and a block scalar writes it behind its header
        if (
            $value->trailingComment !== null
            && !$isBlockCollection
            && !(
                $value instanceof YamlString
                && ($value->format->type === StringType::LITERAL || $value->format->type === StringType::FOLDED)
            )
            && !($isValueCopied && $this->isTrailingCommentInSource($value))
        ) {
            yield $this->writeTrailingComment($value->trailingComment, \strlen($line), $lineBreak);
        }
    }
}
