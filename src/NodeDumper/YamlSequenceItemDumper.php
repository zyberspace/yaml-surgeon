<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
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
        DumpOptions $options,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$options->forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlSequenceItemDumper requires the node dumper collection to be set.');
        }

        $value = $node->value;
        $format = $node->format;
        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);
        $isValueCopied = !$options->forceRecreate && !$value->wasChanged && $value->yaml !== null;
        $isBlockCollection = ($value instanceof YamlMapping || $value instanceof YamlSequence) && $value->data !== [];
        [$properties, $whitespace] = $this->writeNodeProperties($value, $shift);
        $isCommentInFrontOfProperties = $format->isValueCommentInFrontOfProperties && $properties !== '';

        // The value's comment lines stand in front of the indicator or behind it, unless the copied value writes them
        $valueLineComment = $value->lineComment;
        if (
            $valueLineComment !== null
            && $isValueCopied
            && !$isCommentInFrontOfProperties
            && $this->isLineCommentInSource($value)
        ) {
            $valueLineComment = null;
        }
        $valueCommentBehindIndicator = ($format->isValueCommentBehindIndicator && !$isBlockCollection)
            || $isCommentInFrontOfProperties
            ? $valueLineComment
            : null;
        if ($valueCommentBehindIndicator !== null) {
            $valueLineComment = null;
        }

        // Behind another "-", the blank lines and the comment lines move the item to the line below that indicator
        if (
            $column !== 0
            && ($format->blankLinesBefore !== 0 || $node->lineComment !== null || $valueLineComment !== null)
        ) {
            yield "\n";

            $column = 0;
        }

        if ($format->blankLinesBefore !== 0) {
            yield str_repeat("\n", $format->blankLinesBefore);
        }

        foreach ([$node->lineComment, $valueLineComment] as $lineComment) {
            if ($lineComment !== null) {
                yield $this->writeLineComment($lineComment, $indent);
            }
        }

        $line = str_repeat(' ', $indent).'-';

        yield $column !== 0 ? '-' : $line;

        // A collection or any other value from a line below the indicator stays there. A copy writes its own
        // indentation, at the distance it had to its key or "-". A document's root node has no such distance, so a
        // copy of it moves behind the indicator.
        $isLineBelowIndicator = str_contains($format->whitespaceAfterIndicator, "\n");
        $isCopiedFromBelow = !$options->forceRecreate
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

        // A comment behind the indicator ends the line. A block collection or an empty value holds the comment behind
        // the indicator, so the item writes it, and a collection starts on the next line. The comment stands behind
        // properties on the indicator's line. When the properties sit on a line below the "-", the format records
        // whether the comment stands behind the "-" or behind the properties.
        $valueTrailingComment = $value->trailingComment !== null
            && ($isBlockCollection || ($value instanceof YamlNull && $value->format->type === NullType::EMPTY))
            ? $value->trailingComment
            : null;
        $isValueCommentBehindProperties = $properties !== ''
            && (!$isLineBelowIndicator || !$format->isValueTrailingCommentBehindIndicator);
        $indicatorLineComments = array_filter([
            $properties === '' || $isLineBelowIndicator ? $node->trailingComment : null,
            $isValueCommentBehindProperties ? null : $valueTrailingComment,
        ]);
        $propertiesLineComments = array_filter([
            $isLineBelowIndicator ? null : $node->trailingComment,
            $isValueCommentBehindProperties ? $valueTrailingComment : null,
        ]);
        $isLineEnded = false;
        if ($indicatorLineComments !== []) {
            foreach ($indicatorLineComments as $trailingComment) {
                yield $this->writeTrailingComment($trailingComment, \strlen($line));
            }

            $isLineEnded = true;
            $startsLine = $startsLine || $isBlockCollection;
        }

        // A scalar below a comment takes the step of the sequence around the item. A sequence in the column of its
        // key has no step, but the scalar has to stand right of the "-". An item outside a sequence gets the default.
        $parentStep = max(1, $node->parent->format->indentation ?? 2);
        $lineBreakAndIndent = "\n".str_repeat(' ', $indent + $parentStep);

        if ($properties !== '') {
            if ($isCommentInFrontOfProperties && $valueCommentBehindIndicator !== null) {
                $lastLineBreak = strrpos($whitespaceAfterIndicator, "\n");
                [$inFront, $whitespaceAfterIndicator] = $lastLineBreak === false
                    ? ["\n", substr($lineBreakAndIndent, 1)]
                    : [
                        substr($whitespaceAfterIndicator, 0, $lastLineBreak + 1),
                        substr($whitespaceAfterIndicator, $lastLineBreak + 1),
                    ];

                yield $inFront.$this->writeLineComment(
                    $valueCommentBehindIndicator,
                    \strlen($whitespaceAfterIndicator),
                );

                $line = '';
                $valueCommentBehindIndicator = null;
            }

            $properties = $whitespaceAfterIndicator.$properties;

            yield $properties;

            $line = array_last(explode("\n", $line.$properties));
            $isLineEnded = false;

            if ($propertiesLineComments !== []) {
                foreach ($propertiesLineComments as $trailingComment) {
                    yield $this->writeTrailingComment($trailingComment, \strlen($line));
                }

                $isLineEnded = true;
                $startsLine = $startsLine || $isBlockCollection;
            }
        }

        // The comment lines of the value continue the line of its properties, or start below the indicator or below
        // the properties
        $whitespaceBelowComment = $format->whitespaceBeforeValue === ''
            ? substr($lineBreakAndIndent, 1)
            : substr($this->moveIndentation("\n".$format->whitespaceBeforeValue, $shift), 1);
        if ($valueCommentBehindIndicator !== null) {
            $inFront = match (true) {
                $properties === '' => str_contains($format->whitespaceAfterIndicator, "\n")
                    ? rtrim($format->whitespaceAfterIndicator, ' ')
                    : "\n",
                str_contains($whitespace, "\n") => rtrim($whitespace, ' '),
                default => $whitespace === '' ? ' ' : $whitespace,
            };
            $written = $inFront.$this->writeLineComment(
                $valueCommentBehindIndicator,
                \strlen(array_last(explode("\n", $whitespaceBelowComment))),
            );

            yield $written;

            $line = '';
        }

        // A line break behind the properties stays where the value starts on the next line, or where the format records
        // the whitespace in front of the value
        $isBelowProperties = $properties !== '' && str_contains($whitespace, "\n");
        $valueIndent = $indent;
        $separator = match (true) {
            $valueCommentBehindIndicator !== null => $whitespaceBelowComment,
            $isLineEnded && !$startsLine => $isLineBelowIndicator
                ? $whitespaceAfterIndicator
                : $lineBreakAndIndent,
            $isLineEnded => "\n",
            $properties === '' => $startsLine ? "\n" : $whitespaceAfterIndicator,
            $startsLine => $isBelowProperties ? $whitespace : "\n",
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
        $valueChunks = $valueDumper->dump(
            $value,
            $options,
            $valueIndent,
            $valueColumn,
        );
        foreach ($valueChunks as $chunk) {
            if ($chunk !== '') {
                // A value that moves to the line below leaves no space behind the indicator
                $written = (str_starts_with($chunk, "\n") ? rtrim($separator, ' ') : $separator).$chunk;

                yield $written;

                $line = array_last(explode("\n", $line.$written));
                $separator = '';
            }
        }

        // A copied value writes its own trailing comment, and a block scalar writes it behind its header
        if (
            $value->trailingComment !== null
            && $valueTrailingComment === null
            && !(
                $value instanceof YamlString
                && ($value->format->type === StringType::LITERAL || $value->format->type === StringType::FOLDED)
            )
            && !($isValueCopied && $this->isTrailingCommentInSource($value))
        ) {
            yield $this->writeTrailingComment($value->trailingComment, \strlen($line));
        }
    }
}
