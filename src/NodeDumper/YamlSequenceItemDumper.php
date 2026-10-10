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

        // The comment lines of the value stand in front of the indicator, unless the copy of the value writes them
        $valueLineComment = $value->lineComment;
        if ($valueLineComment !== null && $isValueCopied && $this->isLineCommentInSource($value)) {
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
        $isBlockCollection = ($value instanceof YamlMapping || $value instanceof YamlSequence) && $value->data !== [];
        [$properties, $whitespace] = $this->writeNodeProperties($value, $shift);
        $isLineBelowIndicator = !$isBlockCollection && str_contains($format->whitespaceAfterIndicator, "\n");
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
            $format->whitespaceAfterIndicator === '', str_contains($format->whitespaceAfterIndicator, "\n") => ' ',
            default => $format->whitespaceAfterIndicator,
        };

        if ($properties !== '') {
            $properties = $whitespaceAfterIndicator.$properties;

            yield $properties;

            $line = array_last(explode("\n", $line.$properties));
        }

        // A comment behind the indicator ends the line. A block collection holds the comment behind the indicator, so
        // the item writes it, and the collection starts on the next line.
        $isLineEnded = false;
        foreach ([$node->trailingComment, $isBlockCollection ? $value->trailingComment : null] as $trailingComment) {
            if ($trailingComment !== null) {
                yield $this->writeTrailingComment($trailingComment, \strlen($line), $lineBreak);

                $isLineEnded = true;
                $startsLine = $startsLine || $isBlockCollection;
            }
        }

        // A line break behind the properties stays only where the value starts on the next line
        $valueIndent = $indent;
        $separator = match (true) {
            $isLineEnded && !$startsLine => $lineBreak->value.str_repeat(' ', $indent + 2),
            $isLineEnded => $lineBreak->value,
            $properties === '' => $startsLine ? $lineBreak->value : $whitespaceAfterIndicator,
            $startsLine => str_contains($whitespace, "\n") ? $whitespace : $lineBreak->value,
            default => str_contains($whitespace, "\n") ? ' ' : $whitespace,
        };
        if ($isBlockCollection) {
            // A collection keeps the step it had under its parent, so a file indented by four spaces stays that way
            $step = 2;
            if (
                $value->yaml !== null
                && (
                    $value->originalParent instanceof YamlMappingKeyValuePair
                    || $value->originalParent instanceof YamlSequenceItem
                )
            ) {
                $step = $this->readSourceIndent($value) - $this->readSourceIndent($value->originalParent);
            }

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
